<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Models\Stage;

uses(DatabaseTransactions::class);

/**
 * A stage of the test pipeline with the given code, created when it is absent.
 */
function closedDateTestStage(string $code): Stage
{
    $pipeline = securityTestPipeline();

    return Stage::query()->firstOrCreate(
        ['lead_pipeline_id' => $pipeline->id, 'code' => $code],
        [
            'name' => ucfirst(str_replace('-', ' ', $code)),
            'probability' => $code === 'won' ? 100 : 0,
            'sort_order' => 10,
        ]
    );
}

function closedDateTestLead(Stage $stage, ?string $closedAt = null): Lead
{
    return Lead::create([
        'title' => 'Closed Date Lead '.bin2hex(random_bytes(4)),
        'user_id' => getDefaultAdmin()->id,
        'lead_value' => 500,
        'lead_pipeline_id' => $stage->lead_pipeline_id,
        'lead_pipeline_stage_id' => $stage->id,
        'closed_at' => $closedAt,
    ]);
}

it('keeps the closed date of a won lead when it is saved from the edit form', function () {
    $won = closedDateTestStage('won');

    $lead = closedDateTestLead($won, '2026-01-15 10:00:00');

    /**
     * The edit form always posts the lead's current stage as a hidden input.
     */
    test()
        ->actingAs(getDefaultAdmin(), 'user')
        ->withHeader('X-Requested-With', 'XMLHttpRequest')
        ->putJson('/admin/leads/edit/'.$lead->id, [
            'entity_type' => 'leads',
            'title' => $lead->title,
            'lead_value' => 750,
            'lead_pipeline_stage_id' => (string) $won->id,
        ])
        ->assertOk();

    $lead->refresh();

    expect((float) $lead->lead_value)->toBe(750.0)
        ->and($lead->closed_at->format('Y-m-d H:i:s'))->toBe('2026-01-15 10:00:00');
});

it('keeps the closed date when a won lead is posted to its current stage again', function () {
    $won = closedDateTestStage('won');

    $lead = closedDateTestLead($won, '2026-01-15 10:00:00');

    test()
        ->actingAs(getDefaultAdmin(), 'user')
        ->putJson('/admin/leads/stage/edit/'.$lead->id, [
            'lead_pipeline_stage_id' => $won->id,
        ])
        ->assertOk();

    expect($lead->refresh()->closed_at->format('Y-m-d H:i:s'))->toBe('2026-01-15 10:00:00');
});

it('sets the closed date when an open lead is moved to a won stage', function () {
    $lead = closedDateTestLead(closedDateTestStage('new'));

    test()
        ->actingAs(getDefaultAdmin(), 'user')
        ->putJson('/admin/leads/stage/edit/'.$lead->id, [
            'lead_pipeline_stage_id' => closedDateTestStage('won')->id,
        ])
        ->assertOk();

    expect($lead->refresh()->closed_at)->not->toBeNull();
});

it('uses the closed date given when a lead is moved to a won stage', function () {
    $lead = closedDateTestLead(closedDateTestStage('new'));

    test()
        ->actingAs(getDefaultAdmin(), 'user')
        ->putJson('/admin/leads/stage/edit/'.$lead->id, [
            'lead_pipeline_stage_id' => closedDateTestStage('won')->id,
            'closed_at' => '2026-02-01 09:30:00',
        ])
        ->assertOk();

    expect($lead->refresh()->closed_at->format('Y-m-d H:i:s'))->toBe('2026-02-01 09:30:00');
});

it('resets the closed date when a won lead is moved to a lost stage', function () {
    $lead = closedDateTestLead(closedDateTestStage('won'), '2026-01-15 10:00:00');

    test()
        ->actingAs(getDefaultAdmin(), 'user')
        ->putJson('/admin/leads/stage/edit/'.$lead->id, [
            'lead_pipeline_stage_id' => closedDateTestStage('lost')->id,
        ])
        ->assertOk();

    expect($lead->refresh()->closed_at->format('Y-m-d'))->not->toBe('2026-01-15');
});

it('clears the closed date when a won lead is reopened', function () {
    $lead = closedDateTestLead(closedDateTestStage('won'), '2026-01-15 10:00:00');

    test()
        ->actingAs(getDefaultAdmin(), 'user')
        ->putJson('/admin/leads/stage/edit/'.$lead->id, [
            'lead_pipeline_stage_id' => closedDateTestStage('new')->id,
        ])
        ->assertOk();

    expect($lead->refresh()->closed_at)->toBeNull();
});
