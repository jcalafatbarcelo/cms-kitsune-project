<?php

use App\Models\User;
use App\Services\Admin\AdminAuditLogger;
use App\Services\Admin\SuperAdminBootstrap;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Enums\MediaProfile;
use Modules\Media\Models\Media;
use Modules\Media\Services\MediaManager;
use Modules\Media\Services\MediaUrlGenerator;
use Tests\Support\MediaDatabase;
use Tests\Support\MediaFixtures;

beforeEach(function () {
    MediaDatabase::reset();
    Storage::fake('media', ['url' => 'https://cdn.example.test/storage/media']);
});

function mediaBackofficeFixtures(): array
{
    $admin = app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');
    $media = app(MediaManager::class)->create(MediaFixtures::pngUpload('cat.png'), false, ['en' => ['alt' => 'A cat']]);

    return [$admin, $media];
}

test('only the superadministrator can reach the Media backoffice', function () {
    [$admin, $media] = mediaBackofficeFixtures();

    $this->get('/admin/media')->assertRedirect('/admin/login');
    $this->get('/admin/media/new')->assertRedirect('/admin/login');
    $this->get('/admin/media/'.$media->id.'/edit')->assertRedirect('/admin/login');
    $this->post('/admin/media', [])->assertRedirect('/admin/login');
    $this->post('/admin/media/'.$media->id, [])->assertRedirect('/admin/login');
    $this->post('/admin/media/'.$media->id.'/replace', [])->assertRedirect('/admin/login');
    $this->post('/admin/media/'.$media->id.'/delete')->assertRedirect('/admin/login');
    $this->post('/admin/media/'.$media->id.'/files', [])->assertRedirect('/admin/login');
    $this->post('/admin/media/'.$media->id.'/files/1/replace', [])->assertRedirect('/admin/login');
    $this->post('/admin/media/'.$media->id.'/files/1/delete')->assertRedirect('/admin/login');

    $editor = User::factory()->create();
    $this->actingAs($editor)->get('/admin/media')->assertForbidden();
    $this->actingAs($editor)->get('/admin/media/new')->assertForbidden();
    $this->actingAs($editor)->get('/admin/media/'.$media->id.'/edit')->assertForbidden();
    $this->actingAs($editor)->post('/admin/media', [])->assertForbidden();
    $this->actingAs($editor)->post('/admin/media/'.$media->id, [])->assertForbidden();
    $this->actingAs($editor)->post('/admin/media/'.$media->id.'/replace', [])->assertForbidden();
    $this->actingAs($editor)->post('/admin/media/'.$media->id.'/delete')->assertForbidden();
    $this->actingAs($editor)->post('/admin/media/'.$media->id.'/files', [])->assertForbidden();
    $this->actingAs($editor)->post('/admin/media/'.$media->id.'/files/1/replace', [])->assertForbidden();
    $this->actingAs($editor)->post('/admin/media/'.$media->id.'/files/1/delete')->assertForbidden();

    $this->actingAs($admin)->get('/admin/media')
        ->assertOk()
        ->assertSee('Media')
        ->assertSee('href="'.route('admin.media.index').'" class="is-active" aria-current="page"', false);
    $this->actingAs($admin)->get('/admin/media/new')->assertOk()
        ->assertSee('data-media-dropzone', false)
        ->assertSee('Drag an image here or choose a file.', false);
    $this->actingAs($admin)->get('/admin/media/'.$media->id.'/edit')->assertOk();
});

test('the Media list generates URLs only for the requested page and preserves its query', function () {
    [$admin, $oldest] = mediaBackofficeFixtures();
    $manager = app(MediaManager::class);
    for ($index = 1; $index <= 25; $index++) {
        $manager->create(MediaFixtures::pngUpload("new-{$index}.png"), true, []);
    }

    $this->mock(MediaUrlGenerator::class)->shouldReceive('url')->once()
        ->withArgs(fn ($file) => $file->media_id === $oldest->id)
        ->andReturn('/oldest.png');

    $this->actingAs($admin)->get('/admin/media?filter=current&page=2')
        ->assertOk()->assertSee('cat.png')->assertSee('/oldest.png')
        ->assertDontSee('new-1.png')->assertSee('filter=current&amp;page=1', false);
});

test('Media mutations reject an invalid CSRF token', function () {
    [$admin, $media] = mediaBackofficeFixtures();
    $this->app->instance('env', 'local');
    $this->actingAs($admin);

    $this->post('/admin/media', ['alt' => 'A cat'])->assertStatus(419);
    $this->post('/admin/media/'.$media->id, [])->assertStatus(419);
    $this->post('/admin/media/'.$media->id.'/replace', [])->assertStatus(419);
    $this->post('/admin/media/'.$media->id.'/delete')->assertStatus(419);
    $base = '/admin/media/'.$media->id.'/files';
    foreach ([$base, $base.'/1/replace', $base.'/1/delete'] as $path) {
        $this->post($path)->assertStatus(419);
    }
});

test('only the administrator manages file slots from the edit table', function () {
    [$admin, $media] = mediaBackofficeFixtures();
    $base = '/admin/media/'.$media->id.'/files';
    $this->actingAs(User::factory()->create());
    foreach ([$base, $base.'/1/replace', $base.'/1/delete'] as $path) {
        $this->post($path)->assertForbidden();
    }
    $this->actingAs($admin)->post($base, ['file' => MediaFixtures::pngUpload('large.png', 8, 2), 'profile' => 'content', 'variant_key' => 'w99'])
        ->assertSessionHas('admin_flash.key', 'admin.media.updated');
    $file = $media->files()->where('variant_key', 'w8')->sole();
    $this->get('/admin/media/'.$media->id.'/edit')->assertOk()
        ->assertSee('class="c-adminfilelist"', false)->assertSee('class="c-adminpanel"', false)
        ->assertSee('data-media-dropzone', false)
        ->assertSee('Drag an image here or choose a file.', false)
        ->assertSee('Choose file')
        ->assertSee('class="c-adminform"', false)->assertSee('class="c-adminbutton"', false)
        ->assertSee('width="56" height="56"', false)
        ->assertSee('aria-label="Replace file: large.png (w8)"', false)
        ->assertSee('aria-label="Remove file: large.png (w8)"', false)
        ->assertSee('class="c-admindisclosure"', false)
        ->assertSee('The variant is taken from the image width.', false)
        ->assertSee('8 px')
        ->assertSee('Add file')->assertSee('large.png')->assertSee('8×2')->assertSee('w8')->assertDontSee('name="variant_key"', false);
    $this->post($base.'/'.$file->id.'/replace', ['file' => MediaFixtures::pngUpload('changed.png', 8, 2)])->assertSessionHasNoErrors();
    $this->post($base.'/'.$file->id.'/delete')->assertSessionHasErrors('confirm_delete');
    $this->post($base.'/'.$file->id.'/delete', ['confirm_delete' => 1])
        ->assertSessionHas('admin_flash.type', 'success')
        ->assertSessionHas('admin_flash.key', 'admin.media.file-deleted');
    expect($file->fresh())->toBeNull();
});

test('file removal reports a pending cleanup when the storage cannot delete the file', function () {
    [$admin, $media] = mediaBackofficeFixtures();
    $file = app(MediaManager::class)->addFile($media->id, MediaProfile::OpenGraph, MediaFixtures::pngUpload('social.png'));
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('delete')->once()->andReturnFalse();
    Storage::set('media', $disk);
    Log::spy();

    $this->actingAs($admin)->post('/admin/media/'.$media->id.'/files/'.$file->id.'/delete', ['confirm_delete' => 1])
        ->assertSessionHas('admin_flash.type', 'warning')
        ->assertSessionHas('admin_flash.key', 'admin.media.file-deleted-with-warning');

    Log::shouldHaveReceived('warning')->with('Media post-commit cleanup pending.')->once();
});

test('file slots reject identifiers from another Media and the audit filter accepts file operations', function () {
    [$admin, $media] = mediaBackofficeFixtures();
    $other = app(MediaManager::class)->create(MediaFixtures::pngUpload('other.png'), true, []);
    $foreign = $other->files()->sole();
    $base = '/admin/media/'.$media->id.'/files/'.$foreign->id;

    $this->actingAs($admin)->post($base.'/replace', ['file' => MediaFixtures::pngUpload('new.png', 2, 2)])->assertNotFound();
    $this->actingAs($admin)->post($base.'/delete', ['confirm_delete' => 1])->assertNotFound();
    $this->actingAs($admin)->get('/admin/audit?operation=media.file.add&entity_type=media')->assertOk();
    expect($foreign->fresh())->not->toBeNull();
});

test('the Media list uses the default content file when variants and OpenGraph exist', function () {
    [$admin, $media] = mediaBackofficeFixtures();
    $manager = app(MediaManager::class);
    $manager->addFile($media->id, MediaProfile::OpenGraph, MediaFixtures::jpegUpload('social.jpg'));
    $manager->addFile($media->id, MediaProfile::Content, MediaFixtures::pngUpload('wide.png', 7, 3));

    $this->actingAs($admin)->get('/admin/media')->assertOk()
        ->assertSee('cat.png')->assertSee('1×1')
        ->assertDontSee('social.jpg')->assertDontSee('wide.png');
});

test('the superadministrator creates media with all installed languages and sees it in the list', function () {
    $admin = app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');
    MediaFixtures::installLanguage('es_ES');

    $this->actingAs($admin)->get('/admin/media/new')
        ->assertOk()
        ->assertSee('name="translations[en][alt]"', false)
        ->assertSee('name="translations[es_ES][alt]"', false);

    $this->actingAs($admin)->post('/admin/media', [
        'file' => MediaFixtures::pngUpload('cat.png'),
        'translations' => [
            'en' => ['alt' => 'A cat', 'title' => 'Cat photo'],
            'es_ES' => ['alt' => 'Un gato', 'title' => 'Foto del gato'],
        ],
    ])->assertRedirect('/admin/media')
        ->assertSessionHas('admin_flash.type', 'success')
        ->assertSessionHas('admin_flash.key', 'admin.media.created');

    $media = Media::query()->sole();
    $file = $media->files()->sole();

    expect($media->translations)->toHaveCount(2)
        ->and($media->localized('en'))->toBe(['alt' => 'A cat', 'title' => 'Cat photo'])
        ->and($media->localized('es_ES'))->toBe(['alt' => 'Un gato', 'title' => 'Foto del gato'])
        ->and($file->original_name)->toBe('cat.png')
        ->and(Storage::disk('media')->exists($file->storage_key))->toBeTrue();

    $this->actingAs($admin)->get('/admin/media')
        ->assertOk()
        ->assertSee('Create media')
        ->assertSee('Media uploaded.')
        ->assertSee('cat.png')
        ->assertSee('PNG')
        ->assertSee('1×1')
        ->assertSee(strlen(MediaFixtures::png()).' B')
        ->assertSee(route('admin.media.edit', $media->id), false)
        ->assertSee('https://cdn.example.test/storage/media/'.$file->storage_key.'?v=1', false)
        ->assertDontSee('type="file"', false);
});

test('the creation screen accepts a decorative media with empty alternative text', function () {
    $admin = app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');
    MediaFixtures::installLanguage('es_ES');

    $this->actingAs($admin)->post('/admin/media', [
        'file' => MediaFixtures::pngUpload('divider.png'),
        'decorative' => '1',
        'translations' => [
            'en' => ['alt' => '', 'title' => 'Divider'],
            'es_ES' => ['alt' => '', 'title' => 'Separador'],
        ],
    ])->assertRedirect('/admin/media')
        ->assertSessionHas('admin_flash.key', 'admin.media.created');

    $media = Media::query()->sole();

    expect($media->is_decorative)->toBeTrue()
        ->and($media->localized('en'))->toBe(['alt' => '', 'title' => 'Divider'])
        ->and($media->localized('es_ES'))->toBe(['alt' => '', 'title' => 'Separador']);
});

test('the creation screen requires alternative text for non-decorative media', function () {
    $admin = app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');

    $this->actingAs($admin)->from('/admin/media/new')->post('/admin/media', [
        'file' => MediaFixtures::pngUpload('cat.png'),
        'translations' => ['en' => ['title' => 'Only title']],
    ])->assertRedirect('/admin/media/new')
        ->assertSessionHasErrors('operation');

    expect(Media::query()->count())->toBe(0);

    $this->followingRedirects()->from('/admin/media/new')->post('/admin/media', [
        'file' => MediaFixtures::pngUpload('cat.png'),
        'translations' => ['en' => ['title' => 'Only title']],
    ])->assertSee('Alternative text is required for the default language.');
});

test('invalid uploads are rejected with a localized error and no remnants', function () {
    $admin = app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');

    $this->actingAs($admin)->from('/admin/media/new')->post('/admin/media', [
        'file' => MediaFixtures::upload('icon.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
        'translations' => ['en' => ['alt' => 'Icon']],
    ])->assertRedirect('/admin/media/new')
        ->assertSessionHasErrors('operation');

    expect(Media::query()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBe([]);

    $this->followingRedirects()->from('/admin/media/new')->post('/admin/media', [
        'file' => MediaFixtures::upload('icon.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
        'translations' => ['en' => ['alt' => 'Icon']],
    ])->assertSee('This file type is not allowed.');
});

test('array input for alternative text does not break the Media screens', function () {
    $admin = app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');

    $this->actingAs($admin)->from('/admin/media/new')->post('/admin/media', [
        'file' => MediaFixtures::pngUpload('cat.png'),
        'translations' => ['en' => ['alt' => ['not-a-string']]],
    ])->assertRedirect('/admin/media/new')->assertSessionHasErrors('translations.en.alt');

    $this->followingRedirects()->from('/admin/media/new')->post('/admin/media', [
        'file' => MediaFixtures::pngUpload('cat.png'),
        'translations' => ['en' => ['alt' => ['not-a-string']]],
    ])->assertOk();

    $media = app(MediaManager::class)->create(MediaFixtures::pngUpload('cat.png'), false, ['en' => ['alt' => 'A cat']]);
    $this->actingAs($admin)->from('/admin/media/'.$media->id.'/edit')
        ->post('/admin/media/'.$media->id, [
            'translations' => ['en' => ['alt' => ['not-a-string']]],
        ])->assertRedirect('/admin/media/'.$media->id.'/edit')
        ->assertSessionHasErrors('translations.en.alt');

    $this->followingRedirects()->from('/admin/media/'.$media->id.'/edit')
        ->post('/admin/media/'.$media->id, [
            'translations' => ['en' => ['alt' => ['not-a-string']]],
        ])->assertOk();
});

test('array file input and null translations are handled as controlled requests', function () {
    $admin = app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');

    $this->actingAs($admin)->from('/admin/media/new')->post('/admin/media', [
        'file' => [MediaFixtures::pngUpload('cat.png')],
        'translations' => ['en' => ['alt' => 'A cat']],
    ])->assertRedirect('/admin/media/new')->assertSessionHasErrors('file');

    $this->followingRedirects()->from('/admin/media/new')->post('/admin/media', [
        'file' => [MediaFixtures::pngUpload('cat.png')],
        'translations' => ['en' => ['alt' => 'A cat']],
    ])->assertOk();

    $media = app(MediaManager::class)->create(MediaFixtures::pngUpload('cat.png'), false, ['en' => ['alt' => 'A cat']]);

    $this->actingAs($admin)->from('/admin/media/'.$media->id.'/edit')
        ->post('/admin/media/'.$media->id.'/replace', [
            'file' => [MediaFixtures::pngUpload('replacement.png')],
        ])->assertRedirect('/admin/media/'.$media->id.'/edit')
        ->assertSessionHasErrors('file');

    $this->actingAs($admin)->post('/admin/media/'.$media->id, [
        'decorative' => '0',
        'translations' => null,
    ])->assertRedirect('/admin/media/'.$media->id.'/edit')
        ->assertSessionHas('admin_flash.key', 'admin.media.updated');
});

test('unknown failures show the generic localized message', function () {
    $admin = app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');
    $manager = Mockery::mock(MediaManager::class);
    $manager->shouldReceive('create')->once()->andThrow(new RuntimeException('Unexpected storage failure'));
    $this->app->instance(MediaManager::class, $manager);

    $this->actingAs($admin)->followingRedirects()->from('/admin/media/new')->post('/admin/media', [
        'file' => MediaFixtures::pngUpload('cat.png'),
        'translations' => ['en' => ['alt' => 'A cat']],
    ])->assertSee('The media could not be saved. Try again.');
});

test('the edit screen updates metadata per installed language', function () {
    [$admin, $media] = mediaBackofficeFixtures();
    MediaFixtures::installLanguage('es_ES');

    $this->actingAs($admin)->get('/admin/media/'.$media->id.'/edit')
        ->assertOk()
        ->assertSee('name="translations[en][alt]"', false)
        ->assertSee('name="translations[es_ES][alt]"', false)
        ->assertSee('cat.png')
        ->assertSee('https://cdn.example.test/storage/media/'.$media->files()->sole()->storage_key.'?v=1', false);

    $this->actingAs($admin)->post('/admin/media/'.$media->id, [
        'decorative' => '0',
        'translations' => [
            'en' => ['alt' => 'New alt', 'title' => 'New title'],
            'es_ES' => ['alt' => 'Alt español', 'title' => 'Título español'],
        ],
    ])->assertRedirect('/admin/media/'.$media->id.'/edit')
        ->assertSessionHas('admin_flash.key', 'admin.media.updated');

    $media = $media->fresh();

    expect($media->localized('en'))->toBe(['alt' => 'New alt', 'title' => 'New title'])
        ->and($media->localized('es_ES'))->toBe(['alt' => 'Alt español', 'title' => 'Título español'])
        ->and(AdminAuditLogger::operations())->toContain('media.update');
});

test('marking media as decorative clears alternative text and rejects new alternative text', function () {
    [$admin, $media] = mediaBackofficeFixtures();
    MediaFixtures::installLanguage('es_ES');
    app(MediaManager::class)->updateMetadata($media->id, false, [
        'es_ES' => ['alt' => 'Alt español'],
    ]);

    $this->actingAs($admin)->post('/admin/media/'.$media->id, [
        'decorative' => '1',
        'translations' => [
            'en' => ['alt' => '', 'title' => 'Divider'],
            'es_ES' => ['alt' => ''],
        ],
    ])->assertRedirect('/admin/media/'.$media->id.'/edit')
        ->assertSessionHas('admin_flash.key', 'admin.media.updated');

    $media = $media->fresh();

    expect($media->is_decorative)->toBeTrue()
        ->and($media->localized('en'))->toBe(['alt' => '', 'title' => 'Divider'])
        ->and($media->localized('es_ES')['alt'])->toBe('');

    $this->actingAs($admin)->from('/admin/media/'.$media->id.'/edit')->post('/admin/media/'.$media->id, [
        'decorative' => '1',
        'translations' => ['en' => ['alt' => 'Not allowed']],
    ])->assertRedirect('/admin/media/'.$media->id.'/edit')
        ->assertSessionHasErrors('operation');

    $this->followingRedirects()->from('/admin/media/'.$media->id.'/edit')->post('/admin/media/'.$media->id, [
        'decorative' => '1',
        'translations' => ['en' => ['alt' => 'Not allowed']],
    ])->assertSee('Decorative images cannot have alternative text.');
});

test('the edit screen replaces a file keeping the path and deletes the media with confirmation', function () {
    [$admin, $media] = mediaBackofficeFixtures();
    $file = $media->files()->sole();
    $url = app(MediaUrlGenerator::class)->url($file);

    $this->actingAs($admin)->post('/admin/media/'.$media->id.'/replace', [
        'file' => MediaFixtures::pngUpload('replacement.png', 2, 2),
    ])->assertRedirect('/admin/media/'.$media->id.'/edit')
        ->assertSessionHas('admin_flash.key', 'admin.media.replaced');

    $file = $media->fresh()->files()->sole();
    $replacedUrl = app(MediaUrlGenerator::class)->url($file);

    expect($file->version)->toBe(2)
        ->and(parse_url($replacedUrl, PHP_URL_PATH))->toBe(parse_url($url, PHP_URL_PATH))
        ->and($replacedUrl)->toContain('?v=2');

    $this->actingAs($admin)->get('/admin/media/'.$media->id.'/edit')
        ->assertOk()
        ->assertSee('Deleting this media removes its file and metadata permanently.')
        ->assertSee('name="confirm_delete"', false);

    $this->actingAs($admin)->post('/admin/media/'.$media->id.'/delete', ['confirm_delete' => '1'])
        ->assertRedirect('/admin/media')
        ->assertSessionHas('admin_flash.key', 'admin.media.deleted');

    expect(Media::query()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBe([]);
});

test('a replacement with a different format changes the URL and deletes the old file', function () {
    [$admin, $media] = mediaBackofficeFixtures();
    $original = $media->files()->sole();
    $originalUrl = app(MediaUrlGenerator::class)->url($original);

    $this->actingAs($admin)->post('/admin/media/'.$media->id.'/replace', [
        'file' => MediaFixtures::jpegUpload('replacement.jpg'),
    ])->assertRedirect('/admin/media/'.$media->id.'/edit')
        ->assertSessionHas('admin_flash.key', 'admin.media.replaced');

    $file = $media->fresh()->files()->sole();
    $newUrl = app(MediaUrlGenerator::class)->url($file);

    expect($file->format)->toBe('jpg')
        ->and($file->mime_type)->toBe('image/jpeg')
        ->and($file->storage_key)->not->toBe($original->storage_key)
        ->and(str_ends_with($file->storage_key, '.jpg'))->toBeTrue()
        ->and($file->version)->toBe(2)
        ->and(Storage::disk('media')->exists($original->storage_key))->toBeFalse()
        ->and(Storage::disk('media')->exists($file->storage_key))->toBeTrue()
        ->and(parse_url($newUrl, PHP_URL_PATH))->not->toBe(parse_url($originalUrl, PHP_URL_PATH));
});

test('the edit preview shows fallback metadata for a language without own values', function () {
    [$admin, $media] = mediaBackofficeFixtures();
    MediaFixtures::installLanguage('es_ES');
    app(MediaManager::class)->updateMetadata($media->id, false, [
        'en' => ['alt' => 'English alt', 'title' => 'English title'],
    ]);

    $response = $this->actingAs($admin)->get('/admin/media/'.$media->id.'/edit')->assertOk();

    $response->assertSee('data-media-preview-locale="es_ES"', false)
        ->assertSee('English alt')
        ->assertSee('English title')
        ->assertDontSee(storage_path());

    expect(substr_count($response->getContent(), 'From the default language'))->toBe(2);
});

test('the edit preview shows own metadata when the language has values', function () {
    [$admin, $media] = mediaBackofficeFixtures();
    MediaFixtures::installLanguage('es_ES');
    app(MediaManager::class)->updateMetadata($media->id, false, [
        'es_ES' => ['alt' => 'Alt propio', 'title' => 'Título propio'],
    ]);

    $response = $this->actingAs($admin)->get('/admin/media/'.$media->id.'/edit')->assertOk();

    $response->assertSee('data-media-preview-locale="es_ES"', false)
        ->assertSee('Alt propio')
        ->assertSee('Título propio')
        ->assertDontSee('From the default language');
});

test('the edit preview shows an explicit empty alt for decorative media', function () {
    $admin = app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');
    $media = app(MediaManager::class)->create(MediaFixtures::pngUpload('divider.png'), true, [
        'en' => ['alt' => '', 'title' => 'Divider'],
    ]);

    $this->actingAs($admin)->get('/admin/media/'.$media->id.'/edit')
        ->assertOk()
        ->assertSee('alt=""', false)
        ->assertSee('Decorative image');
});

test('the Media creation and edit screens use tabs for up to six installed languages', function () {
    [$admin, $media] = mediaBackofficeFixtures();
    MediaFixtures::installLanguage('es_ES');

    $creation = $this->actingAs($admin)->get('/admin/media/new')->assertOk()
        ->assertSee('role="tablist"', false)
        ->assertSee('data-translation-tab="en"', false)
        ->assertSee('data-translation-tab="es_ES"', false)
        ->assertSee('data-active-locale="en"', false)
        ->assertSee('data-active-locale-input', false)
        ->assertSee('name="translations[en][alt]"', false)
        ->assertSee('name="translations[es_ES][alt]"', false)
        ->assertSee('name="translations[en][title]"', false)
        ->assertSee('name="translations[es_ES][title]"', false)
        ->assertDontSee('data-language-search', false);

    $edition = $this->actingAs($admin)->get('/admin/media/'.$media->id.'/edit')->assertOk()
        ->assertSee('role="tablist"', false)
        ->assertSee('data-translation-tab="en"', false)
        ->assertSee('data-translation-tab="es_ES"', false)
        ->assertSee('data-active-locale-input', false)
        ->assertSee('name="translations[en][alt]"', false)
        ->assertSee('name="translations[es_ES][alt]"', false)
        ->assertSee('name="translations[en][title]"', false)
        ->assertSee('name="translations[es_ES][title]"', false)
        ->assertDontSee('data-language-search', false);

    expect(substr_count($creation->getContent(), 'data-translation-panel='))->toBe(2)
        ->and(substr_count($edition->getContent(), 'data-translation-panel='))->toBe(2);
});

test('the Media creation and edit screens use a searchable selector from seven languages', function () {
    [$admin, $media] = mediaBackofficeFixtures();
    $locales = ['en', 'es_ES', 'fr_FR', 'de_DE', 'it_IT', 'pt_PT', 'nl_NL'];

    foreach ([
        ['es_ES', 'es-es'],
        ['fr_FR', 'fr-fr'],
        ['de_DE', 'de-de'],
        ['it_IT', 'it-it'],
        ['pt_PT', 'pt-pt'],
        ['nl_NL', 'nl-nl'],
    ] as [$locale, $prefix]) {
        MediaFixtures::installLanguage($locale, $prefix);
    }

    $creation = $this->actingAs($admin)->get('/admin/media/new')->assertOk()
        ->assertSee('type="search" data-language-search', false)
        ->assertSee('data-language-select', false)
        ->assertDontSee('role="tablist"', false);

    $edition = $this->actingAs($admin)->get('/admin/media/'.$media->id.'/edit')->assertOk()
        ->assertSee('type="search" data-language-search', false)
        ->assertSee('data-language-select', false)
        ->assertDontSee('role="tablist"', false);

    foreach ($locales as $locale) {
        $creation->assertSee('name="translations['.$locale.'][alt]"', false)
            ->assertSee('name="translations['.$locale.'][title]"', false);
        $edition->assertSee('name="translations['.$locale.'][alt]"', false)
            ->assertSee('name="translations['.$locale.'][title]"', false);
    }

    expect(substr_count($creation->getContent(), 'data-translation-panel='))->toBe(7)
        ->and(substr_count($edition->getContent(), 'data-translation-panel='))->toBe(7);
});

test('the active locale is preserved after a validation error', function () {
    $admin = app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');
    MediaFixtures::installLanguage('es_ES');
    $media = app(MediaManager::class)->create(MediaFixtures::pngUpload('cat.png'), false, ['en' => ['alt' => 'A cat']]);

    $this->actingAs($admin)->followingRedirects()->from('/admin/media/new')->post('/admin/media', [
        'locale' => 'es_ES',
        'file' => MediaFixtures::pngUpload('cat.png'),
        'translations' => ['en' => ['alt' => ['not-a-string']]],
    ])->assertOk()->assertSee('data-active-locale="es_ES"', false);

    $this->actingAs($admin)->followingRedirects()->from('/admin/media/'.$media->id.'/edit')->post('/admin/media/'.$media->id, [
        'locale' => 'es_ES',
        'translations' => ['en' => ['alt' => ['not-a-string']]],
    ])->assertOk()->assertSee('data-active-locale="es_ES"', false);
});

test('the media list resolves the fallback locale without N+1 language setting queries', function () {
    $admin = app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');
    $manager = app(MediaManager::class);

    foreach (range(1, 3) as $index) {
        $manager->create(MediaFixtures::pngUpload('image-'.$index.'.png'), false, ['en' => ['alt' => 'Alt '.$index]]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->actingAs($admin)->get('/admin/media')->assertOk();

    $languageSettingQueries = collect(DB::getQueryLog())
        ->filter(fn (array $query) => str_contains($query['query'], 'language_settings'));

    DB::disableQueryLog();

    expect($languageSettingQueries)->toHaveCount(2);
});

test('the backoffice shows a warning instead of failing when a media URL is unavailable', function () {
    [$admin, $media] = mediaBackofficeFixtures();
    DB::table('media_files')->where('media_id', $media->id)->update(['storage_disk' => 'missing-disk']);

    $this->actingAs($admin)->get('/admin/media')
        ->assertOk()
        ->assertSee('The media file cannot be shown because its storage disk or public URL is not configured.');

    $this->actingAs($admin)->get('/admin/media/'.$media->id.'/edit')
        ->assertOk()
        ->assertSee('The media file cannot be shown because its storage disk or public URL is not configured.');
});

test('media audit events are visible and filterable by the media entity type', function () {
    $admin = app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');
    $media = app(MediaManager::class)->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);

    $this->actingAs($admin)->get('/admin/audit?entity_type=media')
        ->assertOk()
        ->assertSee($media->public_id)
        ->assertSee('media.create');

    expect(AdminAuditLogger::entityTypes())->toContain('media');
});

test('deleting media requires the explicit confirmation checkbox', function () {
    [$admin, $media] = mediaBackofficeFixtures();

    $this->actingAs($admin)->from('/admin/media/'.$media->id.'/edit')
        ->post('/admin/media/'.$media->id.'/delete')
        ->assertRedirect('/admin/media/'.$media->id.'/edit')
        ->assertSessionHasErrors('confirm_delete');

    expect(Media::query()->count())->toBe(1);

    $this->followingRedirects()->from('/admin/media/'.$media->id.'/edit')
        ->post('/admin/media/'.$media->id.'/delete')
        ->assertSee('Confirm that you want to delete this media.');
});

test('the backoffice reports when a media file could not be removed from storage', function () {
    [$admin, $media] = mediaBackofficeFixtures();
    $manager = Mockery::mock(MediaManager::class);
    $manager->shouldReceive('delete')->once()->with($media->id)->andReturnFalse();
    $this->app->instance(MediaManager::class, $manager);

    $this->actingAs($admin)->post('/admin/media/'.$media->id.'/delete', ['confirm_delete' => '1'])
        ->assertRedirect('/admin/media')
        ->assertSessionHas('admin_flash.type', 'warning')
        ->assertSessionHas('admin_flash.key', 'admin.media.deleted-with-warning');
});
