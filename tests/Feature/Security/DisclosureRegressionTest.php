<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Webkul\Contact\Models\Person;
use Webkul\DataTransfer\Helpers\Importers\Persons\Importer;
use Webkul\DataTransfer\Models\Import;
use Webkul\DataTransfer\Models\ImportBatch;
use Webkul\GoogleContact\Models\ContactExportBatch;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

uses(DatabaseTransactions::class);

it('uses the configured installation URL for password reset emails', function () {
    config(['app.url' => 'https://crm.example.invalid/subdirectory']);
    URL::forceRootUrl('https://request.example.invalid');
    $html = view('admin::emails.users.forget-password', ['token' => 'test-token', 'user_name' => 'Test user'])->render();

    expect($html)->toContain('href="https://crm.example.invalid/subdirectory'.route('admin.reset_password.create', 'test-token', false).'"');
});

it('issues Google connection state and consumes it on a mismatched callback', function () {
    config(['services.google.client_id' => 'test-id', 'services.google.client_secret' => 'test-secret',
        'services.google.redirect' => 'https://crm.example.invalid/callback']);
    $user = getDefaultAdmin();
    $response = $this->actingAs($user, 'user')->get(route('admin.settings.google_contacts.connect'))->assertRedirect();
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $parameters);
    $key = 'google_contacts.state.'.$user->id;
    $response->assertSessionHas($key, $parameters['state']);

    $this->get(route('admin.settings.google_contacts.callback', ['code' => 'unused', 'state' => 'unmatched']))
        ->assertRedirect(route('admin.settings.google_contacts.index'))->assertSessionMissing($key)->assertSessionHas('error');
});

it('rechecks contact export visibility after reassignment', function () {
    $role = Role::create(['name' => uniqid('export-'), 'permission_type' => 'custom',
        'permissions' => ['contacts.persons.export_google']]);
    $user = User::create(['name' => 'Exporter', 'email' => uniqid().'@example.invalid',
        'password' => bcrypt('password'), 'role_id' => $role->id, 'view_permission' => 'individual', 'status' => 1]);
    $person = Person::create(['name' => 'Export contact', 'user_id' => $user->id]);
    $batch = new ContactExportBatch(['user_id' => $user->id]);
    expect($batch->visiblePersons([$person->id])->modelKeys())->toBe([$person->id]);
    $person->update(['user_id' => getDefaultAdmin()->id]);
    expect($batch->visiblePersons([$person->id]))->toBeEmpty();
});

it('checks the initiating user scope before importing an existing contact in a queue worker', function () {
    $user = User::create(['name' => 'Importer', 'email' => uniqid().'@example.invalid',
        'password' => bcrypt('password'), 'role_id' => getDefaultAdmin()->role_id, 'view_permission' => 'individual', 'status' => 1]);
    $email = uniqid().'@example.invalid';
    $person = Person::create(['name' => 'Original contact', 'user_id' => getDefaultAdmin()->id,
        'emails' => [['value' => $email, 'label' => 'work']]]);
    $batch = new ImportBatch(['data' => [
        ['emails' => json_encode($person->emails), 'user_id' => $user->id],
    ]]);
    $batch->setRelation('import', new Import([
        'type' => 'persons', 'action' => 'delete', 'actor_id' => $user->id,
    ]));

    $importer = app(Importer::class);
    expect(fn () => $importer->importBatch($batch))->toThrow(HttpException::class)
        ->and($person->fresh()->name)->toBe('Original contact');
});

it('rejects unknown line items before updating a lead', function () {
    $pipeline = securityTestPipeline();
    $lead = Lead::create(['title' => 'Original title', 'user_id' => getDefaultAdmin()->id,
        'lead_pipeline_id' => $pipeline->id, 'lead_pipeline_stage_id' => $pipeline->stages()->value('id')]);
    expect(fn () => app(LeadRepository::class)->update([
        'title' => 'Changed title', 'products' => [999999999 => []],
    ], $lead->id))->toThrow(NotFoundHttpException::class)
        ->and($lead->fresh()->title)->toBe('Original title');
});
