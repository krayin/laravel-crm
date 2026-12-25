<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Webkul\Email\Models\Email;

uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->actingAs(getDefaultAdmin(), 'user')
        ->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
});

function inboxMessage(int $isRead, string $folder = 'inbox', ?int $parentId = null): Email
{
    return Email::create([
        'subject' => 'Inbox status test',
        'source' => 'email',
        'user_type' => 'person',
        'name' => 'Sender',
        'message_id' => bin2hex(random_bytes(8)).'@example.invalid',
        'is_read' => $isRead,
        'folders' => [$folder],
        'parent_id' => $parentId,
    ]);
}

it('offers a single read status dropdown only in the inbox', function () {
    $inbox = $this->getJson('/admin/mail/inbox')->assertSuccessful();
    $status = collect($inbox->json('columns'))->firstWhere('index', 'is_read');

    expect($status)->not->toBeNull()
        ->and($status['filterable'])->toBeTrue()
        ->and($status['filterable_type'])->toBe('dropdown')
        ->and($status['allow_multiple_values'])->toBeFalse()
        ->and($status['filterable_options'])->toBe([
            ['label' => 'Read', 'value' => '1'],
            ['label' => 'Unread', 'value' => '0'],
        ]);

    $trash = $this->getJson('/admin/mail/trash')->assertSuccessful();

    expect(collect($trash->json('columns'))->pluck('index'))->not->toContain('is_read');
});

it('filters inbox threads by read status alongside search', function (?string $status, array $expected) {
    $unread = inboxMessage(0);
    $read = inboxMessage(1);
    inboxMessage(0, 'trash');
    inboxMessage(1, 'inbox', $unread->id);
    inboxMessage(0)->update(['subject' => 'Other subject']);

    $query = http_build_query(['filters' => ['all' => ['Inbox status test'], 'is_read' => $status]]);

    $records = $this->getJson('/admin/mail/inbox?'.$query)->assertSuccessful()->json('records');

    expect(array_column($records, 'id'))->toEqualCanonicalizing(
        array_map(fn ($value) => $value ? $read->id : $unread->id, $expected)
    );
})->with([
    'all' => [null, [0, 1]],
    'read' => ['1', [1]],
    'unread' => ['0', [0]],
]);

it('trashes only the selected page of unread inbox messages', function () {
    $read = inboxMessage(1);
    $first = inboxMessage(0);
    $second = inboxMessage(0);
    $nextPage = inboxMessage(0);

    $query = http_build_query([
        'filters' => ['all' => ['Inbox status test'], 'is_read' => '0'],
        'sort' => ['column' => 'emails.id', 'order' => 'asc'],
        'pagination' => ['page' => 1, 'per_page' => 2],
    ]);

    $page = $this->getJson('/admin/mail/inbox?'.$query)
        ->assertSuccessful()
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.last_page', 2);

    $this->postJson('/admin/mail/mass-destroy', [
        'type' => 'trash',
        'indices' => array_column($page->json('records'), 'id'),
    ])->assertSuccessful();

    expect($first->refresh()->folders)->toBe(['trash'])
        ->and($second->refresh()->folders)->toBe(['trash'])
        ->and($nextPage->refresh()->folders)->toBe(['inbox'])
        ->and($read->refresh()->folders)->toBe(['inbox']);
});
