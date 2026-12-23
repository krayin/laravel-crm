<?php

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Webkul\Admin\DataGrids\Lead\LeadDataGrid;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\User\Models\Group;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

uses(DatabaseTransactions::class);

beforeEach(function () {
    $pipeline = securityTestPipeline();
    request()->merge(['pipeline_id' => $pipeline->id]);
    $role = Role::create(['name' => uniqid('leads-'), 'permission_type' => 'all']);
    $this->leadIds = [];

    foreach (['actor', 'colleague'] as $key) {
        $user = User::create([
            'name' => $key,
            'email' => uniqid().'@example.invalid',
            'password' => bcrypt('password'),
            'role_id' => $role->id,
            'status' => 1,
            'view_permission' => 'individual',
        ]);
        $this->$key = $user;
        $person = Person::create(['name' => $key, 'user_id' => $user->id]);

        for ($i = 0; $i < 5; $i++) {
            $lead = Lead::create([
                'title' => $key.' '.$i,
                'user_id' => $user->id,
                'person_id' => $person->id,
                'lead_pipeline_id' => $pipeline->id,
                'lead_pipeline_stage_id' => $pipeline->stages()->value('id'),
            ]);
            $this->leadIds[] = $lead->id;
        }
    }

    $this->actingAs($this->actor, 'user');
});

it('applies the user scope to leads and their linked people', function ($scope, $shared, $visible) {
    $this->actor->update(['view_permission' => $scope]);
    $group = Group::create(['name' => uniqid('sales-')]);
    $group->users()->attach($this->actor->id);
    $otherGroup = $shared ? $group : Group::create(['name' => uniqid('sales-')]);
    $otherGroup->users()->attach($this->colleague->id);

    $lead = Lead::findOrFail($this->leadIds[0]);
    $contact = Lead::findOrFail($this->leadIds[5])->person_id;
    $lead->update(['person_id' => $contact]);

    $rows = app(LeadDataGrid::class)->prepareQueryBuilder()
        ->whereIn('leads.id', $this->leadIds)->get();

    expect($rows)->toHaveCount($visible ? 10 : 5)
        ->and($rows->firstWhere('id', $lead->id)->person_id)->toEqual($visible ? $contact : null)
        ->and($lead->fresh()->person?->id)->toEqual($visible ? $contact : null);
})->with([
    ['individual', true, false],
    ['group', false, false],
    ['group', true, true],
    ['global', false, true],
]);

it('enforces person scope before creating or changing a lead', function ($nested) {
    $lead = Lead::findOrFail($this->leadIds[0]);
    $contact = Lead::findOrFail($this->leadIds[5])->person_id;
    $selection = $nested ? ['person' => ['id' => $contact]] : ['person_id' => $contact];
    $repository = app(LeadRepository::class);
    $count = Lead::count();

    expect(fn () => $repository->create($selection))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $repository->update($selection, $lead->id))->toThrow(ModelNotFoundException::class)
        ->and(Lead::count())->toBe($count)
        ->and($lead->fresh()->person_id)->toBe($lead->person_id);
})->with([true, false]);

it('requires lead view permission even for a global user', function () {
    $this->actor->role->update([
        'permission_type' => 'custom',
        'permissions' => ['dashboard'],
    ]);
    $this->actor->update(['view_permission' => 'global']);

    $this->getJson(route('admin.leads.view', $this->leadIds[0]))->assertUnauthorized();
});

it('allows linking a visible person through the lead editor', function () {
    $lead = Lead::findOrFail($this->leadIds[0]);
    $person = Person::create(['name' => 'New contact', 'user_id' => $this->actor->id]);

    $this->putJson(route('admin.leads.attributes.update', $lead->id), [
        'entity_type' => 'leads',
        'person_id' => $person->id,
    ])->assertOk();

    expect($lead->fresh()->person_id)->toBe($person->id);
});
