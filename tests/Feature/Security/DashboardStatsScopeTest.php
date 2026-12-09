<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Models\Pipeline;
use Webkul\Quote\Models\Quote;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

uses(DatabaseTransactions::class);

/**
 * The dashboard's headline figures are held to the reader's data scope.
 *
 * The dashboard is reachable with the dashboard permission alone, while the leads, quotes and
 * organizations listings also require their own permissions and filter by the same scope. The
 * reporting helpers behind `over-all`, `revenue-stats`, `revenue-by-sources`, `revenue-by-types`
 * and `open-leads-by-states` counted every record, so a user restricted to their own deals could
 * read another owner's revenue, lead counts and quotation totals from the dashboard.
 */
function statsScopeUser(string $viewPermission): User
{
    $role = Role::create([
        'name' => 'dashboard-stats-'.bin2hex(random_bytes(4)),
        'description' => 'test',
        'permission_type' => 'all',
    ]);

    return User::create([
        'name' => 'Dashboard Stats User',
        'email' => 'dashboard-stats-'.bin2hex(random_bytes(4)).'@example.invalid',
        'password' => bcrypt('password'),
        'status' => 1,
        'view_permission' => $viewPermission,
        'role_id' => $role->id,
    ]);
}

/**
 * The default pipeline with won and lost stages, so the revenue reports have stages to sum.
 *
 * `securityTestPipeline()` creates only a `new` stage, which leaves `wonStageIds` and
 * `lostStageIds` empty and makes a revenue assertion pass on an empty set rather than on the
 * scope under test.
 */
function statsPipeline(): Pipeline
{
    $pipeline = securityTestPipeline();

    foreach (['won' => 100, 'lost' => 0] as $code => $probability) {
        if (! $pipeline->stages()->where('code', $code)->exists()) {
            $pipeline->stages()->create([
                'name' => ucfirst($code),
                'code' => $code,
                'probability' => $probability,
                'sort_order' => $code === 'won' ? 2 : 3,
            ]);
        }
    }

    return $pipeline->refresh();
}

/**
 * A closed lead worth `$value`, owned by `$owner`, sitting in the pipeline's won stage.
 */
function statsClosedLead(User $owner, int $value, ?string $closedAt = null): Lead
{
    $pipeline = statsPipeline();

    $person = app(PersonRepository::class)->create([
        'name' => 'Stats Person '.bin2hex(random_bytes(4)),
        'entity_type' => 'persons',
        'emails' => [['value' => 'stats-'.bin2hex(random_bytes(4)).'@example.invalid', 'label' => 'work']],
        'user_id' => $owner->id,
    ]);

    return Lead::create([
        'title' => 'Stats Lead '.bin2hex(random_bytes(4)),
        'user_id' => $owner->id,
        'person_id' => $person->id,
        'lead_value' => $value,
        'closed_at' => $closedAt ?? now()->subDay(),
        'lead_pipeline_id' => $pipeline->id,
        'lead_pipeline_stage_id' => $pipeline->stages()->where('code', 'won')->value('id'),
    ]);
}

function statsRequest(User $actor, string $type): array
{
    $content = test()->actingAs($actor, 'user')
        ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->get(route('admin.dashboard.stats').'?type='.$type
            .'&start='.now()->subMonth()->format('Y-m-d')
            .'&end='.now()->addDay()->format('Y-m-d'))
        ->getContent();

    return json_decode($content, true);
}

/**
 * The lead totals are the figures a restricted reader must not see across the whole company.
 */
it('counts only the reader\'s leads in the overall statistics', function () {
    $other = statsScopeUser('global');

    statsClosedLead($other, 900000);

    $reader = statsScopeUser('individual');

    statsClosedLead($reader, 1000);

    $stats = statsRequest($reader, 'over-all')['statistics'];

    expect($stats['total_leads']['current'])->toBe(1)
        ->and((int) $stats['average_lead_value']['current'])->toBe(1000);
});

/**
 * The revenue cards report won and lost lead value, computed from the same leads.
 */
it('reports revenue only from the reader\'s own leads', function () {
    $other = statsScopeUser('global');

    statsClosedLead($other, 777000);

    $reader = statsScopeUser('individual');

    statsClosedLead($reader, 2500);

    $stats = statsRequest($reader, 'revenue-stats')['statistics'];

    expect((int) $stats['total_won_revenue']['current'])->toBe(2500)
        ->and((int) $stats['total_lost_revenue']['current'])->toBe(0);
});

/**
 * A global reader still sees every lead, so the scope is applied rather than the report emptied.
 */
it('keeps reporting every lead to a reader whose scope covers them', function () {
    $other = statsScopeUser('individual');

    statsClosedLead($other, 400000);

    $administrator = statsScopeUser('global');

    $stats = statsRequest($administrator, 'over-all')['statistics'];

    expect($stats['total_leads']['current'])->toBe(1);
});

/**
 * Quotation totals come from the Quote module, whose listing is scoped separately.
 */
it('counts only the reader\'s own quotations', function () {
    $other = statsScopeUser('global');

    $person = app(PersonRepository::class)->create([
        'name' => 'Quote Person '.bin2hex(random_bytes(4)),
        'entity_type' => 'persons',
        'emails' => [['value' => 'quote-'.bin2hex(random_bytes(4)).'@example.invalid', 'label' => 'work']],
        'user_id' => $other->id,
    ]);

    Quote::create([
        'subject' => 'Another owner\'s renewal',
        'user_id' => $other->id,
        'person_id' => $person->id,
        'sub_total' => 48000,
        'grand_total' => 48000,
        'expired_at' => now()->addMonth()->toDateString(),
    ]);

    $reader = statsScopeUser('individual');

    $stats = statsRequest($reader, 'over-all')['statistics'];

    expect($stats['total_quotations']['current'])->toBe(0);
});

/**
 * Organization totals come from the Contact module, whose listing is scoped by organzation owner.
 */
it('counts only the reader\'s own organizations', function () {
    $other = statsScopeUser('global');

    Organization::create([
        'name' => 'Another Owner Org '.bin2hex(random_bytes(4)),
        'user_id' => $other->id,
    ]);

    $reader = statsScopeUser('individual');

    $stats = statsRequest($reader, 'over-all')['statistics'];

    expect($stats['total_organizations']['current'])->toBe(0);
});

/**
 * The revenue breakdown charts group whole-population sums by source and type.
 */
it('groups revenue by source only from the reader\'s own leads', function () {
    $other = statsScopeUser('global');

    $hidden = statsClosedLead($other, 999000);

    $reader = statsScopeUser('individual');

    statsClosedLead($reader, 500);

    $rows = statsRequest($reader, 'revenue-by-sources')['statistics'];

    $totals = collect($rows)->pluck('total')->map(fn ($total) => (int) $total);

    expect($totals->sum())->toBe(500)
        ->and($totals->contains((int) $hidden->lead_value))->toBeFalse();
});

/**
 * Changing the trailing filter must not change which owner's records are counted.
 */
it('never counts another owner\'s leads in the over-time series', function () {
    $other = statsScopeUser('global');

    statsClosedLead($other, 600000, now()->subDays(2)->toDateTimeString());

    $reader = statsScopeUser('individual');

    statsClosedLead($reader, 2000, now()->subDays(2)->toDateTimeString());

    $stats = statsRequest($reader, 'total-leads')['statistics'];

    expect(array_sum(array_column($stats['all']['over_time'], 'count')))->toBe(1);
});

/**
 * A sanity check that the fixture itself is visible to its owner, so the assertions above are not
 * passing on an empty database.
 */
it('reports the reader\'s own lead totals', function () {
    $reader = statsScopeUser('individual');

    statsClosedLead($reader, 1500);

    $stats = statsRequest($reader, 'over-all')['statistics'];

    expect($stats['total_leads']['current'])->toBe(1);
});
