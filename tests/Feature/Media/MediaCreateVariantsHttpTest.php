<?php

use App\Models\AdminAuditEvent;
use App\Models\User;
use App\Services\Admin\SuperAdminBootstrap;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Models\Media;
use Modules\Media\Models\MediaFile;
use Modules\Media\Models\MediaSource;
use Modules\Media\Models\MediaTranslation;
use Modules\Media\Services\MediaUrlGenerator;
use Tests\Support\MediaDatabase;
use Tests\Support\MediaFixtures;

beforeEach(function () {
    MediaDatabase::reset();
    Storage::fake('media', ['url' => 'https://cdn.example.test/storage/media']);
});

function mediaCreateVariantsAdmin(): User
{
    return app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');
}

function mediaCreateVariantsPaddedUpload(string $name, int $width, int $targetBytes = 1_048_576): UploadedFile
{
    $png = MediaFixtures::png($width, 1);

    return MediaFixtures::upload($name, $png.str_repeat("\0", max(0, $targetBytes - strlen($png))));
}

test('the creation screen shows original, source blocks and language panels with accessible zones', function () {
    $admin = mediaCreateVariantsAdmin();

    $response = $this->actingAs($admin)->get('/admin/media/new')->assertOk()
        ->assertSee('Content sources')
        ->assertSee('Choose file')
        ->assertSee('Drag an image here or choose a file.')
        ->assertSee('Add variant')
        ->assertSee('Remove variant')
        ->assertSee('name="file"', false)
        ->assertSee('name="sources[0][breakpoint]"', false)
        ->assertDontSee('name="sources[0][priority]"', false)
        ->assertDontSee('Priority')
        ->assertSee('name="sources[0][file]"', false)
        ->assertSee('data-media-add-variant', false)
        ->assertSee('data-media-remove-variant', false)
        ->assertSee('role="tablist"', false)
        ->assertSee('name="translations[en][alt]"', false)
        ->assertSee('name="translations[en][title]"', false)
        ->assertDontSee('admin.media.opengraph');

    foreach (['sm', 'm', 't', 'nm', 'nt', 'd1', 'd2', 'd3', 'xl', 'none'] as $breakpoint) {
        $response->assertSee('value="'.$breakpoint.'"', false);
    }

    $html = $response->getContent();

    expect(substr_count($html, 'data-media-dropzone'))->toBe(2)
        ->and(substr_count($html, 'data-media-source '))->toBe(1)
        ->and(substr_count($html, 'data-media-file-input'))->toBe(2)
        ->and(substr_count($html, 'aria-live="polite"'))->toBe(2)
        ->and(substr_count($html, 'role="alert"'))->toBe(2)
        ->and(substr_count($html, '<section class="c-adminpanel'))->toBe(3);
});

test('creation help and limit errors show the active media limits configuration', function () {
    $admin = mediaCreateVariantsAdmin();
    config([
        'media.limits.files' => 7,
        'media.limits.total_bytes' => 5 * 1024 * 1024,
        'media.limits.file_bytes' => 2 * 1024 * 1024,
    ]);

    $this->actingAs($admin)->get('/admin/media/new')->assertOk()
        ->assertSee('JPEG, PNG, WebP or GIF up to 2 MiB each. Up to 7 files and 5 MiB per media.');

    config(['media.limits.files' => 3]);

    $this->actingAs($admin)->from('/admin/media/new')->post('/admin/media', [
        'file' => MediaFixtures::pngUpload('original.png'),
        'sources' => [
            ['breakpoint' => 'sm', 'file' => MediaFixtures::jpegUpload('sm.jpg')],
            ['breakpoint' => 'm', 'file' => MediaFixtures::webpUpload('m.webp')],
            ['breakpoint' => 't', 'file' => MediaFixtures::gifUpload('t.gif')],
        ],
        'translations' => ['en' => ['alt' => 'A cat']],
    ])->assertRedirect('/admin/media/new')
        ->assertSessionHasErrors('sources');

    expect(session('errors')->first('sources'))->toBe('The media exceeds the allowed limit of 3 files and 5 MiB in total.');

    $this->actingAs($admin)->from('/admin/media/new')->post('/admin/media', [
        'file' => MediaFixtures::upload('huge.png', MediaFixtures::png().str_repeat("\0", 2 * 1024 * 1024)),
        'translations' => ['en' => ['alt' => 'A cat']],
    ])->assertRedirect('/admin/media/new')
        ->assertSessionHasErrors('file');

    expect(session('errors')->first('file'))->toBe('This file exceeds the allowed 2 MiB size limit.')
        ->and(Media::query()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBe([]);
});

test('the superadministrator creates media with breakpoint sources grouped and one audit event', function () {
    $admin = mediaCreateVariantsAdmin();
    MediaFixtures::installLanguage('es_ES');

    $this->actingAs($admin)->post('/admin/media', [
        'file' => MediaFixtures::pngUpload('original.png', 1, 1),
        'sources' => [
            [
                'breakpoint' => 'sm',
                'priority' => '999',
                'file' => MediaFixtures::webpUpload('sm.webp'),
                'format' => 'png',
                'profile' => 'opengraph',
            ],
            [
                'breakpoint' => 'sm',
                'priority' => 'not-a-number',
                'file' => MediaFixtures::jpegUpload('sm.jpg'),
            ],
            [
                'breakpoint' => 'none',
                'priority' => '50',
                'file' => MediaFixtures::gifUpload('none.gif'),
            ],
        ],
        'translations' => [
            'en' => ['alt' => 'A cat', 'title' => 'Cat photo'],
            'es_ES' => ['alt' => 'Un gato', 'title' => 'Foto del gato'],
        ],
    ])->assertRedirect('/admin/media')
        ->assertSessionHas('admin_flash.type', 'success')
        ->assertSessionHas('admin_flash.key', 'admin.media.created');

    $media = Media::query()->sole();
    $sources = $media->sources()->orderBy('id')->get();
    $files = $media->files()->orderBy('id')->get();
    $urls = app(MediaUrlGenerator::class);

    expect($sources->map(fn (MediaSource $source) => [$source->profile, $source->key, $source->priority])->all())->toBe([
        ['content', 'default', null],
        ['content', 'sm', 10],
        ['content', 'none', 100],
    ])->and($files->map(fn (MediaFile $file) => [$file->source->key, $file->format])->all())->toBe([
        ['default', 'png'],
        ['sm', 'webp'],
        ['sm', 'jpg'],
        ['none', 'gif'],
    ])->and($files->map(fn (MediaFile $file) => $urls->url($file))->all())->toBe([
        'https://cdn.example.test/storage/media/'.$media->public_id.'/content/default.png?v=1',
        'https://cdn.example.test/storage/media/'.$media->public_id.'/content/sm.webp?v=1',
        'https://cdn.example.test/storage/media/'.$media->public_id.'/content/sm.jpg?v=1',
        'https://cdn.example.test/storage/media/'.$media->public_id.'/content/none.gif?v=1',
    ])->and($media->localized('en'))->toBe(['alt' => 'A cat', 'title' => 'Cat photo'])
        ->and($media->localized('es_ES'))->toBe(['alt' => 'Un gato', 'title' => 'Foto del gato']);

    foreach ($files as $file) {
        expect(Storage::disk('media')->exists($file->storage_key))->toBeTrue();
    }

    $events = AdminAuditEvent::query()->where('operation', 'like', 'media.%')->get();
    $event = $events->sole();

    expect($event->operation)->toBe('media.create')
        ->and($event->after_state['files'])->toHaveCount(4)
        ->and(AdminAuditEvent::query()->where('operation', 'like', 'media.file.%')->count())->toBe(0)
        ->and($events->toJson())->not->toContain('storage_key', 'storage_disk', $media->public_id.'/content/');
});

test('a blank optional source block is ignored on creation', function () {
    $admin = mediaCreateVariantsAdmin();

    $this->actingAs($admin)->post('/admin/media', [
        'file' => MediaFixtures::pngUpload('original.png'),
        'sources' => [
            ['breakpoint' => 'sm'],
        ],
        'translations' => ['en' => ['alt' => 'A cat']],
    ])->assertRedirect('/admin/media')
        ->assertSessionHas('admin_flash.key', 'admin.media.created');

    $media = Media::query()->sole();

    expect($media->sources()->count())->toBe(1)
        ->and($media->files()->count())->toBe(1)
        ->and($media->sources()->sole()->key)->toBe('default');
});

test('creation rejects invalid breakpoints and occupied format slots with localized errors and no remnants', function (string $case, string $errorField, string $message) {
    $admin = mediaCreateVariantsAdmin();
    $sources = match ($case) {
        'breakpoint' => [
            ['breakpoint' => 'w640', 'file' => MediaFixtures::jpegUpload('bad.jpg')],
        ],
        'slot-occupied' => [
            ['breakpoint' => 'sm', 'file' => MediaFixtures::jpegUpload('sm.jpg')],
            ['breakpoint' => 'sm', 'file' => MediaFixtures::jpegUpload('sm.jpg')],
        ],
    };
    $payload = [
        'file' => MediaFixtures::pngUpload('original.png'),
        'sources' => $sources,
        'translations' => ['en' => ['alt' => 'A cat']],
    ];

    $this->actingAs($admin)->from('/admin/media/new')->post('/admin/media', $payload)
        ->assertRedirect('/admin/media/new')
        ->assertSessionHasErrors($errorField);

    expect(Media::query()->count())->toBe(0)
        ->and(MediaTranslation::query()->count())->toBe(0)
        ->and(MediaSource::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBe([])
        ->and(AdminAuditEvent::query()->count())->toBe(0);

    $this->followingRedirects()->from('/admin/media/new')->post('/admin/media', $payload)
        ->assertOk()
        ->assertSee($message);
})->with([
    'invalid breakpoint' => ['breakpoint', 'sources.0.breakpoint', 'Choose a valid breakpoint from the list or none.'],
    'occupied slot' => ['slot-occupied', 'sources.1.file', 'This format is already present in this source. Use Replace file.'],
]);

test('creation errors are associated to file or source blocks and preserve old metadata and intent', function () {
    $admin = mediaCreateVariantsAdmin();
    $invalidSource = [
        'locale' => 'en',
        'decorative' => '1',
        'file' => MediaFixtures::pngUpload('original.png', 1, 1),
        'sources' => [
            [
                'breakpoint' => 't',
                'priority' => '45',
                'file' => MediaFixtures::upload('icon.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
            ],
        ],
        'translations' => ['en' => ['alt' => '', 'title' => 'Old title']],
    ];

    $this->actingAs($admin)->from('/admin/media/new')->post('/admin/media', $invalidSource)
        ->assertRedirect('/admin/media/new')
        ->assertSessionHasErrors('sources.0.file');

    expect(session('errors')->has('file'))->toBeFalse()
        ->and(Media::query()->count())->toBe(0)
        ->and(MediaSource::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBe([])
        ->and(AdminAuditEvent::query()->count())->toBe(0);

    $this->followingRedirects()->from('/admin/media/new')->post('/admin/media', $invalidSource)
        ->assertOk()
        ->assertSee('This file type is not allowed.')
        ->assertSee('value="Old title"', false)
        ->assertSee('id="decorative" name="decorative" type="checkbox" value="1" checked', false)
        ->assertSee('value="t" selected', false)
        ->assertDontSee('name="sources[0][priority]"', false);

    $invalidOriginal = [
        'file' => MediaFixtures::upload('icon.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
        'sources' => [['breakpoint' => 'sm', 'file' => MediaFixtures::jpegUpload('sm.jpg')]],
        'translations' => ['en' => ['alt' => 'A cat']],
    ];

    $this->actingAs($admin)->from('/admin/media/new')->post('/admin/media', $invalidOriginal)
        ->assertRedirect('/admin/media/new')
        ->assertSessionHasErrors('file');

    expect(session('errors')->has('sources.0.file'))->toBeFalse();

    foreach (['not-an-array' => ['sources' => 'not-an-array'], 'not-a-block' => ['sources' => ['not-a-block']]] as $payload) {
        $payload += [
            'file' => MediaFixtures::pngUpload('original.png'),
            'translations' => ['en' => ['alt' => 'A cat']],
        ];

        $this->actingAs($admin)->from('/admin/media/new')->post('/admin/media', $payload)
            ->assertRedirect('/admin/media/new')
            ->assertSessionHasErrors('sources');

        $this->followingRedirects()->from('/admin/media/new')->post('/admin/media', $payload)
            ->assertOk()
            ->assertSee('Select valid source blocks.')
            ->assertDontSee('validation.array');
    }

    expect(Media::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBe([])
        ->and(AdminAuditEvent::query()->count())->toBe(0);
});

test('creation reports invalid source blocks with their original input index after an empty block', function () {
    $admin = mediaCreateVariantsAdmin();
    $payload = [
        'file' => MediaFixtures::pngUpload('original.png'),
        'sources' => [
            0 => ['breakpoint' => 'sm'],
            1 => ['breakpoint' => 'w640', 'file' => MediaFixtures::jpegUpload('bad.jpg')],
        ],
        'translations' => ['en' => ['alt' => 'A cat']],
    ];

    $this->actingAs($admin)->from('/admin/media/new')->post('/admin/media', $payload)
        ->assertRedirect('/admin/media/new')
        ->assertSessionHasErrors('sources.1.breakpoint');

    expect(session('errors')->has('sources.0.breakpoint'))->toBeFalse()
        ->and(session('errors')->has('sources.0.file'))->toBeFalse()
        ->and(session('errors')->first('sources.1.breakpoint'))->toBe('Choose a valid breakpoint from the list or none.')
        ->and(session('_old_input.sources.1.breakpoint'))->toBe('w640')
        ->and(session('_old_input.sources.0.breakpoint'))->toBe('sm')
        ->and(Media::query()->count())->toBe(0)
        ->and(MediaTranslation::query()->count())->toBe(0)
        ->and(MediaSource::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBe([])
        ->and(AdminAuditEvent::query()->count())->toBe(0);
});

test('all source blocks render their remove button hidden in server HTML with old sources', function () {
    $admin = mediaCreateVariantsAdmin();
    $response = $this->actingAs($admin)->followingRedirects()->from('/admin/media/new')->post('/admin/media', [
        'sources' => [
            0 => ['breakpoint' => 'sm'],
            1 => ['breakpoint' => 't'],
        ],
        'translations' => ['en' => ['alt' => 'A cat']],
    ]);

    $response->assertOk()
        ->assertSee('name="sources[0][breakpoint]"', false)
        ->assertSee('name="sources[1][breakpoint]"', false)
        ->assertSee('value="t" selected', false);

    $html = $response->getContent();
    preg_match_all('/<button[^>]*data-media-remove-variant[^>]*>/', $html, $matches);

    expect($matches[0])->toHaveCount(2)
        ->and(substr_count($html, 'data-media-add-variant hidden'))->toBe(1);

    foreach ($matches[0] as $tag) {
        expect($tag)->toContain(' hidden');
    }
});

test('the creation request accepts the maximum of ten files and ten mebibytes', function () {
    $admin = mediaCreateVariantsAdmin();
    $breakpoints = ['sm', 'm', 't', 'nm', 'nt', 'd1', 'd2', 'd3', 'xl'];
    $sources = [];

    foreach ($breakpoints as $index => $breakpoint) {
        $sources[] = [
            'breakpoint' => $breakpoint,
            'file' => mediaCreateVariantsPaddedUpload("source-{$breakpoint}.png", $index + 2),
        ];
    }

    $this->actingAs($admin)->post('/admin/media', [
        'file' => mediaCreateVariantsPaddedUpload('original.png', 1),
        'sources' => $sources,
        'translations' => ['en' => ['alt' => 'A cat']],
    ])->assertRedirect('/admin/media')
        ->assertSessionHas('admin_flash.key', 'admin.media.created');

    $files = Media::query()->sole()->files()->orderBy('id')->get();

    expect($files)->toHaveCount(10)
        ->and($files->sum('size'))->toBe(10 * 1024 * 1024)
        ->and(Storage::disk('media')->allFiles())->toHaveCount(10);
});

test('creation rejects more than ten files before writing', function () {
    $admin = mediaCreateVariantsAdmin();
    $breakpoints = ['sm', 'm', 't', 'nm', 'nt', 'd1', 'd2', 'd3', 'xl', 'none'];
    $sources = [];

    foreach ($breakpoints as $index => $breakpoint) {
        $sources[] = [
            'breakpoint' => $breakpoint,
            'file' => MediaFixtures::pngUpload("source-{$index}.png", $index + 2, 1),
        ];
    }

    $this->actingAs($admin)->from('/admin/media/new')->post('/admin/media', [
        'file' => MediaFixtures::pngUpload('original.png', 1, 1),
        'sources' => $sources,
        'translations' => ['en' => ['alt' => 'A cat']],
    ])->assertRedirect('/admin/media/new')
        ->assertSessionHasErrors('sources');

    expect(session('errors')->first('sources'))->toBe('The media exceeds the allowed limit of 10 files and 10 MiB in total.')
        ->and(Media::query()->count())->toBe(0)
        ->and(MediaSource::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBe([])
        ->and(AdminAuditEvent::query()->count())->toBe(0);
});
