<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Repositories\FileRepository;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

uses(DatabaseTransactions::class);

beforeEach(function () {
    config(['filesystems.default' => 'public']);

    Storage::fake('public');
    Storage::fake(FileRepository::DISK);
});

it('stores activity uploads privately and returns a download URL', function (string $name, string $contents) {
    $this->actingAs(getDefaultAdmin(), 'user');

    $upload = $this->post(route('admin.activities.store'), [
        'type' => 'file',
        'file' => UploadedFile::fake()->createWithContent($name, $contents),
    ], ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();

    $attachment = $upload->json('data.files.0');
    $downloadUrl = route('admin.activities.file_download', $attachment['id']);

    expect($attachment['url'])->toBe($downloadUrl)
        ->and($attachment['name'])->toBe($name);

    Storage::disk('public')->assertMissing($attachment['path']);

    $download = $this->get($downloadUrl)
        ->assertOk()
        ->assertDownload()
        ->assertHeader('Content-Type', 'application/octet-stream')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($download->streamedContent())->toBe($contents);
})->with([
    'SVG' => ['diagram.svg', '<svg xmlns="http://www.w3.org/2000/svg"><title>Diagram</title></svg>'],
    'plain text' => ['notes.txt', 'Project notes'],
]);

it('requires authentication and activity scope to download an attachment', function () {
    $activity = Activity::create(['type' => 'file', 'user_id' => getDefaultAdmin()->id]);
    $file = $activity->files()->create(['path' => 'activities/'.$activity->id.'/sample.txt', 'name' => 'sample.txt']);
    Storage::disk(FileRepository::DISK)->put($file->path, 'Activity attachment');

    $this->get($file->url)->assertRedirect(route('admin.session.create'));

    $role = Role::create([
        'name' => 'Activity attachment viewer',
        'description' => 'Activity attachment viewer',
        'permission_type' => 'custom',
        'permissions' => ['activities'],
    ]);
    $user = User::create([
        'name' => 'Activity attachment viewer',
        'email' => 'activity-attachment-viewer@example.com',
        'password' => bcrypt('password'),
        'status' => 1,
        'view_permission' => 'individual',
        'role_id' => $role->id,
    ]);

    $this->actingAs($user, 'user')->get($file->url)->assertUnauthorized();

    $activity->participants()->create(['user_id' => $user->id]);

    $this->get($file->url)->assertDownload();
});

it('moves legacy attachments off public and configured storage and preserves their downloads', function () {
    config(['filesystems.default' => 'legacy-attachments']);
    $legacy = Storage::fake('legacy-attachments');
    $public = Storage::disk('public');
    $private = Storage::disk(FileRepository::DISK);

    $owner = getDefaultAdmin();
    $activity = Activity::create(['type' => 'file', 'user_id' => $owner->id]);
    $file = $activity->files()->create(['path' => 'activities/'.$activity->id.'/legacy.svg', 'name' => 'legacy.svg']);

    $public->put($file->path, 'Legacy attachment');
    $public->put('activities/orphan.txt', 'Former activity');
    $private->put('activities/orphan.txt', 'Former activity');
    $public->put('products/sample.txt', 'Other upload');
    $legacy->put('activities/previous.txt', 'Custom disk attachment');

    $migration = require base_path('packages/Webkul/Activity/src/Database/Migrations/2026_11_27_000000_move_activity_files_to_private_disk.php');
    $migration->up();
    $migration->up();

    $public->assertMissing([$file->path, 'activities/orphan.txt']);
    $public->assertExists('products/sample.txt');
    $legacy->assertMissing('activities/previous.txt');
    $private->assertExists('activities/orphan.txt');
    expect($private->get('activities/previous.txt'))->toBe('Custom disk attachment');

    $download = $this->actingAs($owner, 'user')->get($file->url)->assertDownload();

    expect($download->streamedContent())->toBe('Legacy attachment');
});
