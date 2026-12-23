<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeValue;
use Webkul\Attribute\Repositories\AttributeValueRepository;
use Webkul\Contact\Models\Person;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

uses(DatabaseTransactions::class);

it('requires both parent view permission and record scope to download a private attribute', function () {
    Storage::fake('attribute-files');
    Storage::fake('public');
    $role = Role::create(['name' => uniqid('reader'), 'permission_type' => 'custom', 'permissions' => ['contacts.persons.view']]);
    $user = User::create(['name' => 'Reader', 'email' => uniqid().'@example.invalid', 'role_id' => $role->id,
        'password' => bcrypt('password'), 'status' => 1, 'view_permission' => 'individual']);
    $person = Person::create(['name' => 'Contact', 'user_id' => getDefaultAdmin()->id]);
    $attribute = Attribute::create(['name' => 'Document', 'code' => uniqid('document'), 'type' => 'file', 'entity_type' => 'persons']);
    app(AttributeValueRepository::class)->save([
        'entity_type' => 'persons', 'entity_id' => $person->id,
        $attribute->code => UploadedFile::fake()->createWithContent('example.txt', 'sample document'),
    ], collect([$attribute]));
    $path = AttributeValue::where('attribute_id', $attribute->id)->value('text_value');
    $url = route('admin.settings.attributes.download', ['path' => $path]);
    Storage::disk('public')->assertMissing($path);

    $this->get($url)->assertRedirect(route('admin.session.create'));
    $this->actingAs($user, 'user')->get($url)->assertNotFound();
    $person->update(['user_id' => $user->id]);
    $response = $this->get($url)->assertDownload()->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->streamedContent())->toBe('sample document');

    $role->update(['permissions' => ['dashboard']]);
    $this->actingAs($user->fresh(), 'user')->get($url)->assertUnauthorized();
});

it('moves legacy attribute files without touching unrelated uploads and can run twice', function () {
    config(['filesystems.default' => 'public']);
    $public = Storage::fake('public');
    $private = Storage::fake('attribute-files');
    $path = 'leads/1/'.str_repeat('a', 40).'.txt';
    $public->put($path, 'legacy');
    $public->put('leads/1/unrelated.txt', 'other');

    $migration = require base_path('packages/Webkul/Attribute/src/Database/Migrations/2026_12_23_000000_move_attribute_files_to_private_disk.php');
    $migration->up();
    $migration->up();

    $public->assertMissing($path);
    $public->assertExists('leads/1/unrelated.txt');
    expect($private->get($path))->toBe('legacy');
});
