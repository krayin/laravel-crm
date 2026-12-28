<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Webkul\Contact\Repositories\PersonRepository;

uses(DatabaseTransactions::class);

it('creates several persons that have neither an email nor a contact number', function () {
    $repository = app(PersonRepository::class);

    $first = $repository->create([
        'name' => 'Nameonly First',
        'emails' => [],
        'contact_numbers' => [],
        'entity_type' => 'persons',
    ]);

    $second = $repository->create([
        'name' => 'Nameonly Second',
        'emails' => [],
        'contact_numbers' => [],
        'entity_type' => 'persons',
    ]);

    expect($first->refresh()->unique_id)->toBeNull();

    expect($second->refresh()->unique_id)->toBeNull();
});

it('still builds the identity when a person has an email', function () {
    $person = app(PersonRepository::class)->create([
        'name' => 'Has Email',
        'emails' => [['value' => 'has-email@example.invalid', 'label' => 'work']],
        'contact_numbers' => [],
        'entity_type' => 'persons',
    ]);

    expect($person->refresh()->unique_id)->toBe('has-email@example.invalid');
});

it('creates several persons of the same owner that have neither an email nor a contact number', function () {
    $repository = app(PersonRepository::class);

    $userId = getDefaultAdmin()->id;

    foreach (['Owned First', 'Owned Second'] as $name) {
        $person = $repository->create([
            'name' => $name,
            'user_id' => $userId,
            'emails' => [],
            'contact_numbers' => [],
            'entity_type' => 'persons',
        ]);

        expect($person->refresh()->unique_id)->toBeNull();
    }
});
