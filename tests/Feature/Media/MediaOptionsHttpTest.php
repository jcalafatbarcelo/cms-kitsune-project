<?php

use App\Models\User;
use App\Services\Admin\SuperAdminBootstrap;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Services\MediaManager;
use Tests\Support\MediaDatabase;
use Tests\Support\MediaFixtures;

beforeEach(function () {
    MediaDatabase::reset();
    Storage::fake('media', ['url' => 'https://cdn.example.test/storage/media']);
});

test('the media options route is protected for the superadministrator only', function () {
    $this->get('/admin/media/options')->assertRedirect('/admin/login');

    $editor = User::factory()->create();
    $this->actingAs($editor, 'web')->get('/admin/media/options')->assertForbidden();
});

test('the media options route exposes content options without internal storage keys', function () {
    $admin = app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');
    $media = app(MediaManager::class)->create(MediaFixtures::pngUpload('cat.png'), false, ['en' => ['alt' => 'A cat', 'title' => 'Cat']]);

    $response = $this->actingAs($admin, 'web')->getJson('/admin/media/options');

    $response->assertOk()
        ->assertJsonCount(1, 'media')
        ->assertJsonPath('media.0.public_id', $media->public_id)
        ->assertJsonPath('media.0.name', 'cat.png')
        ->assertJsonPath('media.0.alt', 'A cat')
        ->assertJsonPath('media.0.title', 'Cat');

    $payload = $response->json('media.0');

    expect($payload)->toHaveKeys(['public_id', 'name', 'alt', 'title', 'width', 'height', 'url'])
        ->and(array_keys($payload))->not->toContain('storage_key', 'storage_disk', 'checksum', 'id', 'size');
});

test('the media options route degrades instead of failing when the disk has no public URL', function () {
    Storage::fake('media');
    config(['filesystems.disks.media.url' => null]);

    $admin = app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');
    app(MediaManager::class)->create(MediaFixtures::pngUpload('cat.png'), true, []);

    $this->actingAs($admin, 'web')->getJson('/admin/media/options')
        ->assertOk()
        ->assertJson(['media' => []]);
});
