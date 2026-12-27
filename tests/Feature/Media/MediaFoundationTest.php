<?php

use App\Models\AdminAuditEvent;
use App\Services\Admin\AdminAuditLogger;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Enums\MediaFormat;
use Modules\Media\Enums\MediaProfile;
use Modules\Media\Enums\MediaSourceKey;
use Modules\Media\Exceptions\MediaOperationException;
use Modules\Media\Models\Media;
use Modules\Media\Models\MediaFile;
use Modules\Media\Models\MediaSource;
use Modules\Media\Models\MediaTranslation;
use Modules\Media\Services\MediaManager;
use Modules\Media\Services\MediaStorage;
use Nwidart\Modules\Facades\Module;
use Tests\Support\MediaDatabase;
use Tests\Support\MediaFixtures;

beforeEach(function () {
    MediaDatabase::reset();
    Storage::fake('media');
});

test('the Media module is discovered and its migrations create the foundation tables', function () {
    expect(Module::has('Media'))->toBeTrue()
        ->and(Schema::hasTable('media'))->toBeTrue()
        ->and(Schema::hasColumns('media', ['id', 'public_id', 'is_decorative', 'created_at', 'updated_at']))->toBeTrue()
        ->and(Schema::hasColumns('media_translations', ['id', 'media_id', 'language_id', 'alt', 'title', 'created_at', 'updated_at']))->toBeTrue()
        ->and(Schema::hasColumns('media_sources', ['id', 'media_id', 'profile', 'key', 'priority', 'created_at', 'updated_at']))->toBeTrue()
        ->and(Schema::hasColumns('media_files', ['id', 'source_id', 'format', 'mime_type', 'width', 'height', 'size', 'storage_disk', 'storage_key', 'checksum', 'version', 'original_name', 'is_original', 'created_at', 'updated_at']))->toBeTrue();

    expect(config('media.disk'))->toBe('media')
        ->and(config('filesystems.disks.media.root'))->toBe(storage_path('app/public/media'))
        ->and(config('filesystems.disks.media.url'))->toBe(rtrim((string) config('app.url'), '/').'/storage/media')
        ->and(config('filesystems.disks.media.visibility'))->toBe('public')
        ->and(config('media.limits.file_bytes'))->toBe(3 * 1024 * 1024)
        ->and(config('media.limits.total_bytes'))->toBe(10 * 1024 * 1024)
        ->and(config('media.limits.files'))->toBe(10)
        ->and(config('media.limits.max_width'))->toBe(5000)
        ->and(config('media.limits.max_pixels'))->toBe(25_000_000)
        ->and(MediaProfile::Content->value)->toBe('content')
        ->and(MediaSourceKey::Default->value)->toBe('default')
        ->and(array_map(fn (MediaFormat $format) => $format->value, MediaFormat::cases()))->toBe(['jpg', 'png', 'webp', 'gif']);
});

test('media tables enforce foreign keys, slot uniqueness and a media lookup index', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
    $source = $media->sources()->sole();
    $file = $media->files()->sole();
    $translation = $media->translations()->sole();

    expect(fn () => MediaFile::query()->create([
        'source_id' => $source->id,
        'format' => $file->format,
        'mime_type' => 'image/png',
        'width' => 1,
        'height' => 1,
        'size' => 1,
        'storage_disk' => 'media',
        'storage_key' => 'duplicate.png',
        'checksum' => str_repeat('b', 64),
        'version' => 1,
    ]))->toThrow(QueryException::class);

    expect(fn () => MediaSource::query()->create([
        'media_id' => $media->id,
        'profile' => 'content',
        'key' => 'sm',
        'priority' => 10,
    ]))->not->toThrow(QueryException::class);

    expect(fn () => MediaTranslation::query()->create([
        'media_id' => $media->id,
        'language_id' => $translation->language_id,
        'alt' => 'Duplicate',
    ]))->toThrow(QueryException::class);

    expect(fn () => DB::table('media')->where('id', $media->id)->delete())->toThrow(QueryException::class);

    $spanish = MediaFixtures::installLanguage('es_ES');
    $manager->updateMetadata($media->id, false, ['es_ES' => ['alt' => 'Alt español']]);

    expect(fn () => DB::table('languages')->where('id', $spanish->id)->delete())->toThrow(QueryException::class);

    $indexes = Schema::getIndexes('media_files');
    expect(collect($indexes)->contains(fn (array $index) => in_array('source_id', $index['columns'], true)))->toBeTrue();

    DB::table('media_translations')->where('media_id', $media->id)->delete();
    DB::table('media')->where('id', $media->id)->delete();

    expect(MediaFile::query()->count())->toBe(0)
        ->and(MediaSource::query()->where('media_id', $media->id)->count())->toBe(0);
});

test('a valid upload stores the media, its translation, file metadata and audit event', function () {
    $media = app(MediaManager::class)->create(
        MediaFixtures::pngUpload('cat.png'),
        false,
        ['en' => ['alt' => 'A cat', 'title' => 'Cat photo']],
    );

    $source = $media->sources()->sole();
    $file = $media->files()->sole();
    $translation = $media->translations()->sole();
    $event = AdminAuditEvent::query()->where('operation', 'media.create')->sole();

    expect($media->public_id)->toMatch('/^[0-9a-hjkmnp-tv-z]{26}$/')
        ->and($media->public_id)->toBe(strtolower($media->public_id))
        ->and($media->is_decorative)->toBeFalse()
        ->and($translation->alt)->toBe('A cat')
        ->and($translation->title)->toBe('Cat photo')
        ->and($source->profile)->toBe('content')
        ->and($source->key)->toBe('default')
        ->and($source->priority)->toBeNull()
        ->and($source->isDefault())->toBeTrue()
        ->and($file->source_id)->toBe($source->id)
        ->and($file->is_original)->toBeTrue()
        ->and($file->format)->toBe('png')
        ->and($file->mime_type)->toBe('image/png')
        ->and($file->width)->toBe(1)
        ->and($file->height)->toBe(1)
        ->and($file->size)->toBe(strlen(MediaFixtures::png()))
        ->and($file->checksum)->toBe(hash('sha256', MediaFixtures::png()))
        ->and($file->version)->toBe(1)
        ->and($file->original_name)->toBe('cat.png')
        ->and($file->storage_disk)->toBe('media')
        ->and($file->storage_key)->toBe($media->public_id.'/content/default.png')
        ->and(Storage::disk('media')->exists($file->storage_key))->toBeTrue()
        ->and(Storage::disk('media')->get($file->storage_key))->toBe(MediaFixtures::png())
        ->and($event->entity_type)->toBe('media')
        ->and($event->entity_id)->toBe($media->id)
        ->and($event->after_state)->toMatchArray([
            'media_id' => $media->id,
            'public_id' => $media->public_id,
            'is_decorative' => false,
            'translations' => ['en' => ['alt' => 'A cat', 'title' => 'Cat photo']],
        ])
        ->and($event->after_state['files'][0])->toMatchArray([
            'profile' => 'content',
            'source_key' => 'default',
            'priority' => null,
            'format' => 'png',
            'is_original' => true,
        ])
        ->and(json_encode($event->after_state))->not->toContain('media/')
        ->and(json_encode($event->after_state))->not->toContain('storage_key');
});

test('the original name is sanitized without becoming a storage path', function () {
    $media = app(MediaManager::class)->create(
        MediaFixtures::upload('..\\..\\unsafe\\cat'."\x07".'.png', MediaFixtures::png()),
        false,
        ['en' => ['alt' => 'A cat']],
    );
    $file = $media->files()->sole();

    expect($file->original_name)->toBe('cat.png')
        ->and($file->storage_key)->not->toContain('..')
        ->and($file->storage_key)->not->toContain('unsafe')
        ->and($file->storage_key)->toStartWith($media->public_id.'/content/');
});

test('unsafe Unicode controls are removed from the stored original name', function () {
    $media = app(MediaManager::class)->create(
        MediaFixtures::upload("\u{202E}evil\u{200B}.png", MediaFixtures::png()),
        false,
        ['en' => ['alt' => 'A cat']],
    );
    $name = $media->files()->sole()->original_name;

    expect($name)->toBe('evil.png')
        ->and(str_contains($name, "\u{202E}"))->toBeFalse()
        ->and(str_contains($name, "\u{200B}"))->toBeFalse();
});

test('invalid files are rejected without rows or partial files', function () {
    $manager = app(MediaManager::class);
    $cases = [
        'svg' => [MediaFixtures::upload('icon.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'), 'invalid-file'],
        'html' => [MediaFixtures::upload('page.png', '<html><body>Hello</body></html>'), 'invalid-file'],
        'executable' => [MediaFixtures::upload('program.exe', "MZ\x90\x00\x03\x00\x00\x00"), 'invalid-file'],
        'mismatched extension' => [MediaFixtures::upload('photo.png', MediaFixtures::jpeg()), 'invalid-file'],
        'too large' => [MediaFixtures::upload('huge.png', MediaFixtures::png().str_repeat("\0", 3 * 1024 * 1024)), 'too-large'],
        'dimension limit' => [MediaFixtures::upload('wide.png', MediaFixtures::pngWithHeader(5001, 1)), 'dimensions'],
        'zero dimension' => [MediaFixtures::upload('zero.png', MediaFixtures::pngWithHeader(0, 1)), 'dimensions'],
    ];

    foreach ($cases as $case => [$upload, $errorKey]) {
        try {
            $manager->create($upload, false, ['en' => ['alt' => 'Safe alt']]);
            $this->fail("The [$case] upload should have been rejected.");
        } catch (MediaOperationException $exception) {
            expect($exception->errorKey())->toBe($errorKey, "Unexpected error key for [$case].");
        }
    }

    expect(Media::query()->count())->toBe(0)
        ->and(MediaTranslation::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBe([])
        ->and(AdminAuditEvent::query()->count())->toBe(0);
});

test('non-decorative media requires alternative text in the frontend default language', function () {
    expect(fn () => app(MediaManager::class)->create(MediaFixtures::pngUpload(), false, ['en' => ['title' => 'Only a title']]))
        ->toThrow(MediaOperationException::class);

    try {
        app(MediaManager::class)->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => '   ']]);
        $this->fail('Blank alternative text should have been rejected.');
    } catch (MediaOperationException $exception) {
        expect($exception->errorKey())->toBe('alt-required');
    }

    expect(Media::query()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBe([]);
});

test('alternative text made only of invisible characters is treated as empty', function () {
    $manager = app(MediaManager::class);
    $cases = [
        "\u{00A0}",
        "\u{3000}",
        "\u{200D}",
        "\u{FE0F}",
    ];

    foreach ($cases as $index => $alt) {
        try {
            $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => $alt]]);
            $this->fail("Invisible alt case [$index] should have required alternative text.");
        } catch (MediaOperationException $exception) {
            expect($exception->errorKey())->toBe('alt-required', "Unexpected error key for invisible alt case [$index].");
        }
    }

    expect(Media::query()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBe([]);
});

test('updating alternative text to an invisible-only value is rejected and preserves the stored value', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'Visible alt']]);

    foreach (["\u{00A0}", "\u{3000}", "\u{200D}", "\u{FE0F}"] as $index => $alt) {
        try {
            $manager->updateMetadata($media->id, false, ['en' => ['alt' => $alt]]);
            $this->fail("Invisible alt update case [$index] should have been rejected.");
        } catch (MediaOperationException $exception) {
            expect($exception->errorKey())->toBe('alt-required');
        }
    }

    expect($media->fresh()->localized('en')['alt'])->toBe('Visible alt');
});

test('alternative text made only of default-ignorable fillers is treated as empty', function (string $alt) {
    try {
        app(MediaManager::class)->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => $alt]]);
        $this->fail('Default-ignorable filler alternative text should have been rejected.');
    } catch (MediaOperationException $exception) {
        expect($exception->errorKey())->toBe('alt-required');
    }
})->with([
    'hangul filler' => "\u{3164}",
    'braille blank' => "\u{2800}",
    'hangul choseong filler' => "\u{115F}",
    'hangul jungseong filler' => "\u{1160}",
    'halfwidth hangul filler' => "\u{FFA0}",
]);

test('decorative media rejects alternative text and represents it as an explicit empty alt', function () {
    try {
        app(MediaManager::class)->create(MediaFixtures::pngUpload(), true, ['en' => ['alt' => 'Not allowed']]);
        $this->fail('Decorating media with alternative text should have been rejected.');
    } catch (MediaOperationException $exception) {
        expect($exception->errorKey())->toBe('alt-must-be-empty');
    }

    $media = app(MediaManager::class)->create(MediaFixtures::pngUpload(), true, ['en' => ['alt' => '', 'title' => 'Separator']]);

    expect($media->localized('en'))->toBe(['alt' => '', 'title' => 'Separator']);
});

test('localized metadata falls back per field to the frontend default language', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, [
        'en' => ['alt' => 'English alt', 'title' => 'English title'],
    ]);
    MediaFixtures::installLanguage('es_ES');
    $manager->updateMetadata($media->id, false, [
        'es_ES' => ['alt' => 'Texto alternativo', 'title' => null],
    ]);

    $media = $media->fresh();

    expect($media->localized('es_ES'))->toBe(['alt' => 'Texto alternativo', 'title' => 'English title'])
        ->and($media->localized('en'))->toBe(['alt' => 'English alt', 'title' => 'English title'])
        ->and($media->localized('fr'))->toBe(['alt' => 'English alt', 'title' => 'English title']);

    $manager->updateMetadata($media->id, false, ['es_ES' => ['alt' => '', 'title' => '']]);

    expect($media->fresh()->localized('es_ES'))->toBe(['alt' => 'English alt', 'title' => 'English title']);
});

test('updating metadata writes one audit event and keeps translations per language', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'Old alt']]);
    MediaFixtures::installLanguage('es_ES');

    $manager->updateMetadata($media->id, false, [
        'en' => ['alt' => 'New alt', 'title' => 'New title'],
        'es_ES' => ['alt' => 'Alt español', 'title' => 'Título español'],
    ]);

    $event = AdminAuditEvent::query()->where('operation', 'media.update')->sole();

    expect($media->fresh()->translations)->toHaveCount(2)
        ->and($media->fresh()->localized('es_ES'))->toBe(['alt' => 'Alt español', 'title' => 'Título español'])
        ->and($event->before_state)->toMatchArray(['is_decorative' => false])
        ->and($event->after_state['translations']['es_ES'])->toBe(['alt' => 'Alt español', 'title' => 'Título español']);
});

test('replacing a file rewrites the same deterministic key and increments its version', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
    $original = $media->files()->sole();

    $replacement = $manager->replace($media->id, MediaFixtures::pngUpload('second.png', 2, 3));

    expect($replacement->version)->toBe(2)
        ->and($replacement->checksum)->toBe(hash('sha256', MediaFixtures::png(2, 3)))
        ->and($replacement->width)->toBe(2)
        ->and($replacement->height)->toBe(3)
        ->and($replacement->storage_key)->toBe($original->storage_key)
        ->and($replacement->source->profile)->toBe('content')
        ->and($replacement->source->key)->toBe('default')
        ->and($replacement->is_original)->toBeTrue()
        ->and($replacement->format)->toBe('png')
        ->and(Storage::disk('media')->exists($original->storage_key))->toBeTrue()
        ->and(Storage::disk('media')->get($original->storage_key))->toBe(MediaFixtures::png(2, 3))
        ->and(AdminAuditEvent::query()->where('operation', 'media.replace')->sole()->after_state['files'][0]['version'])->toBe(2);
});

test('replacing with another allowed format changes the key and removes the old file', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
    $original = $media->files()->sole();

    $replacement = $manager->replace($media->id, MediaFixtures::jpegUpload());

    expect($replacement->format)->toBe('jpg')
        ->and($replacement->mime_type)->toBe('image/jpeg')
        ->and($replacement->storage_key)->not->toBe($original->storage_key)
        ->and(str_ends_with($replacement->storage_key, '.jpg'))->toBeTrue()
        ->and($replacement->version)->toBe(2)
        ->and(Storage::disk('media')->exists($original->storage_key))->toBeFalse()
        ->and(Storage::disk('media')->exists($replacement->storage_key))->toBeTrue()
        ->and($media->fresh()->files()->sole()->format)->toBe('jpg');
});

test('a failed format change keeps the previous file and metadata', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
    $original = $media->files()->sole();
    $originalContents = Storage::disk('media')->get($original->storage_key);

    $audit = Mockery::mock(AdminAuditLogger::class);
    $audit->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit destination unavailable'));
    $this->app->instance(AdminAuditLogger::class, $audit);
    $this->app->forgetInstance(MediaManager::class);

    expect(fn () => app(MediaManager::class)->replace($media->id, MediaFixtures::jpegUpload()))
        ->toThrow(RuntimeException::class);

    $file = $media->fresh()->files()->sole();

    expect($file->format)->toBe('png')
        ->and($file->storage_key)->toBe($original->storage_key)
        ->and($file->version)->toBe(1)
        ->and(Storage::disk('media')->get($original->storage_key))->toBe($originalContents)
        ->and(Storage::disk('media')->allFiles())->toBe([$original->storage_key]);
});

test('a replacement waits for the per-media lock and fails without touching the file', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
    $original = $media->files()->sole();
    $lock = Cache::lock('media:mutate:'.$media->id, 10);
    expect($lock->get())->toBeTrue();

    try {
        expect(fn () => $manager->replace($media->id, MediaFixtures::pngUpload('new.png', 2, 2)))
            ->toThrow(LockTimeoutException::class);
    } finally {
        $lock->release();
    }

    $file = $media->fresh()->files()->sole();

    expect($file->version)->toBe(1)
        ->and($file->storage_key)->toBe($original->storage_key)
        ->and($file->checksum)->toBe($original->checksum);
});

test('deletion waits for the replacement lock and leaves no orphan or replacement event', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
    $file = $media->files()->sole();
    $lock = Cache::lock('media:mutate:'.$media->id, 10);
    expect($lock->get())->toBeTrue();

    try {
        expect(fn () => $manager->delete($media->id))->toThrow(LockTimeoutException::class);
    } finally {
        $lock->release();
    }

    expect($manager->delete($media->id))->toBeTrue()
        ->and(Media::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(Storage::disk('media')->exists($file->storage_key))->toBeFalse()
        ->and(AdminAuditEvent::query()->where('operation', 'media.replace')->count())->toBe(0)
        ->and(AdminAuditEvent::query()->where('operation', 'media.delete')->count())->toBe(1);
});

test('the total media size limit rejects a replacement when other slots fill the quota', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
    $original = $media->files()->sole();
    $originalContents = Storage::disk('media')->get($original->storage_key);

    foreach (range(1, 4) as $index) {
        $extra = MediaSource::query()->create([
            'media_id' => $media->id,
            'profile' => 'content',
            'key' => 'extra-'.$index,
            'priority' => $index,
        ]);
        MediaFile::query()->create([
            'source_id' => $extra->id,
            'format' => 'png',
            'mime_type' => 'image/png',
            'width' => 1,
            'height' => 1,
            'size' => 3 * 1024 * 1024,
            'storage_disk' => 'media',
            'storage_key' => 'extra-'.$index.'.png',
            'checksum' => hash('sha256', (string) $index),
            'version' => 1,
        ]);
    }

    try {
        $manager->replace($media->id, MediaFixtures::pngUpload('new.png', 2, 2));
        $this->fail('The total size limit should reject the replacement.');
    } catch (MediaOperationException $exception) {
        expect($exception->errorKey())->toBe('limit-exceeded');
    }

    expect(Storage::disk('media')->allFiles())->toHaveCount(1)
        ->and(Storage::disk('media')->get($original->storage_key))->toBe($originalContents)
        ->and($original->fresh()->version)->toBe(1);
});

test('the media file count limit rejects a replacement when other slots fill the quota', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
    $original = $media->files()->sole();
    $originalContents = Storage::disk('media')->get($original->storage_key);

    foreach (range(1, 10) as $index) {
        $extra = MediaSource::query()->create([
            'media_id' => $media->id,
            'profile' => 'content',
            'key' => 'extra-'.$index,
            'priority' => $index,
        ]);
        MediaFile::query()->create([
            'source_id' => $extra->id,
            'format' => 'png',
            'mime_type' => 'image/png',
            'width' => 1,
            'height' => 1,
            'size' => 1,
            'storage_disk' => 'media',
            'storage_key' => 'extra-'.$index.'.png',
            'checksum' => hash('sha256', 'count-'.$index),
            'version' => 1,
        ]);
    }

    try {
        $manager->replace($media->id, MediaFixtures::pngUpload('new.png', 2, 2));
        $this->fail('The file count limit should reject the replacement.');
    } catch (MediaOperationException $exception) {
        expect($exception->errorKey())->toBe('limit-exceeded');
    }

    expect(Storage::disk('media')->allFiles())->toHaveCount(1)
        ->and(Storage::disk('media')->get($original->storage_key))->toBe($originalContents)
        ->and($original->fresh()->version)->toBe(1);
});

test('deleting a media removes rows and files but keeps the audit event', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
    $key = $media->files()->sole()->storage_key;

    $manager->delete($media->id);

    $event = AdminAuditEvent::query()->where('operation', 'media.delete')->sole();

    expect(Media::query()->count())->toBe(0)
        ->and(MediaTranslation::query()->count())->toBe(0)
        ->and(MediaSource::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(Storage::disk('media')->exists($key))->toBeFalse()
        ->and($event->before_state)->toMatchArray(['media_id' => $media->id, 'public_id' => $media->public_id])
        ->and($event->after_state)->toBeNull();
});

test('a failed audit write rolls back the media mutation and removes the stored file', function () {
    $audit = Mockery::mock(AdminAuditLogger::class);
    $audit->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit destination unavailable'));
    $this->app->instance(AdminAuditLogger::class, $audit);
    $this->app->forgetInstance(MediaManager::class);

    expect(fn () => app(MediaManager::class)->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]))
        ->toThrow(RuntimeException::class);

    expect(Media::query()->count())->toBe(0)
        ->and(MediaTranslation::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBe([]);
});

test('a disk write failure during creation leaves no rows or files', function (string $mode) {
    $disk = Mockery::mock(FilesystemAdapter::class);
    $expectation = $disk->shouldReceive('put')->once();
    $mode === 'throw' ? $expectation->andThrow(new RuntimeException('write failed')) : $expectation->andReturnFalse();
    $disk->shouldReceive('delete')->once()->andReturnTrue();
    Storage::set('media', $disk);

    expect(fn () => app(MediaManager::class)->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]))
        ->toThrow(RuntimeException::class);

    expect(Media::query()->count())->toBe(0)
        ->and(MediaTranslation::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0);
})->with(['throw', 'false']);

test('a disk write failure during replacement keeps the previous file and metadata', function (string $mode) {
    $realDisk = Storage::disk('media');
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
    $original = $media->files()->sole();
    $originalContents = $realDisk->get($original->storage_key);

    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('exists')->once()->andReturnTrue();
    $disk->shouldReceive('get')->once()->andReturn($originalContents);
    $disk->shouldReceive('put')->twice()->andReturnUsing($realDisk->put(...));
    $disk->shouldReceive('delete')->once()->andReturnUsing($realDisk->delete(...));
    $disk->shouldReceive('move')->once()->andReturnUsing(function ($from, $to) use ($realDisk, $mode): bool {
        $realDisk->put($to, substr($realDisk->get($from), 0, 7));
        if ($mode === 'throw') {
            throw new RuntimeException('write failed');
        }

        return false;
    });
    Storage::set('media', $disk);

    expect(fn () => $manager->replace($media->id, MediaFixtures::pngUpload('new.png', 2, 2)))
        ->toThrow(RuntimeException::class);

    Storage::set('media', $realDisk);
    $file = $media->fresh()->files()->sole();

    expect($file->version)->toBe(1)
        ->and($file->storage_key)->toBe($original->storage_key)
        ->and($file->checksum)->toBe($original->checksum)
        ->and($file->size)->toBe($original->size)
        ->and($file->width)->toBe($original->width)
        ->and($file->height)->toBe($original->height)
        ->and($realDisk->get($original->storage_key))->toBe($originalContents);
})->with(['throw', 'false']);

test('media public identifiers are unique', function () {
    $media = app(MediaManager::class)->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);

    expect(fn () => Media::query()->create([
        'public_id' => $media->public_id,
        'is_decorative' => false,
    ]))->toThrow(QueryException::class);
});

test('a storage deletion failure returns false and logs the failure without the storage key', function () {
    $media = app(MediaManager::class)->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
    $file = $media->files()->sole();
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('delete')->once()->andReturnFalse();
    Storage::set('media', $disk);
    Log::spy();

    expect(app(MediaManager::class)->delete($media->id))->toBeFalse();

    Log::shouldHaveReceived('warning')
        ->with('Media storage deletion failed.', Mockery::on(fn ($context) => is_array($context) && ! array_key_exists('key', $context)))
        ->once();
    Log::shouldHaveReceived('warning')
        ->with('Media deletion compensation failed.', Mockery::on(fn ($context) => is_array($context) && ! array_key_exists('key', $context)))
        ->once();

    expect(Media::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and($file->storage_key)->not->toBe('');
});

test('a failed replacement compensation logs without exposing the key', function () {
    $realDisk = Storage::disk('media');
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
    $original = $media->files()->sole();
    $originalContents = $realDisk->get($original->storage_key);

    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('exists')->once()->andReturnTrue();
    $disk->shouldReceive('get')->once()->andReturn($originalContents);
    $disk->shouldReceive('put')->twice()->andReturn(true, false);
    $disk->shouldReceive('move')->once()->andReturnTrue();
    $disk->shouldReceive('delete')->once()->andReturnTrue();
    Storage::set('media', $disk);

    $audit = Mockery::mock(AdminAuditLogger::class);
    $audit->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit destination unavailable'));
    $this->app->instance(AdminAuditLogger::class, $audit);
    $this->app->forgetInstance(MediaManager::class);
    Log::spy();

    expect(fn () => app(MediaManager::class)->replace($media->id, MediaFixtures::pngUpload('new.png', 2, 2)))
        ->toThrow(RuntimeException::class);

    Log::shouldHaveReceived('warning')
        ->with('Media replacement compensation failed.', Mockery::on(fn ($context) => is_array($context) && ! array_key_exists('key', $context)))
        ->once();

    expect($original->fresh()->version)->toBe(1);
});

test('a failed restore logs without exposing the storage key', function () {
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('put')->once()->andReturnFalse();
    Storage::set('media', $disk);
    Log::spy();

    expect(app(MediaStorage::class)->restore('media', 'abc/content/default.png', 'old-bytes'))->toBeFalse();

    Log::shouldHaveReceived('warning')
        ->with('Media storage restore failed.', Mockery::on(fn ($context) => is_array($context) && ! array_key_exists('key', $context)))
        ->once();
});

test('metadata rejects HTML, ASCII controls, overlong values and invalid UTF-8 without remnants', function () {
    $manager = app(MediaManager::class);
    $cases = [
        ['alt' => '<b>Alt</b>', 'title' => null],
        ['alt' => 'Valid alt', 'title' => '<i>Title</i>'],
        ['alt' => "Bad\x07alt", 'title' => null],
        ['alt' => 'Valid alt', 'title' => "Bad\x7Ftitle"],
        ['alt' => str_repeat('a', 256), 'title' => null],
        ['alt' => 'Valid alt', 'title' => str_repeat('t', 256)],
        ['alt' => "\xC3\x28", 'title' => null],
        ['alt' => 'Valid alt', 'title' => "\xC3\x28"],
    ];

    foreach ($cases as $index => $metadata) {
        try {
            $manager->create(MediaFixtures::pngUpload(), false, ['en' => $metadata]);
            $this->fail("Metadata case [$index] should have been rejected.");
        } catch (MediaOperationException $exception) {
            expect($exception->errorKey())->toBe('generic', "Unexpected error key for metadata case [$index].");
        }
    }

    expect(Media::query()->count())->toBe(0)
        ->and(MediaTranslation::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBe([]);
});

test('metadata rejects bidi and Unicode format controls without remnants', function () {
    $manager = app(MediaManager::class);
    $cases = [
        ['alt' => "\u{202E}reversed", 'title' => null],
        ['alt' => 'Valid alt', 'title' => "left \u{2066}isolate"],
        ['alt' => "line\u{2028}separator", 'title' => null],
        ['alt' => "\u{FEFF}bom", 'title' => null],
        ['alt' => "soft\u{00AD}hyphen", 'title' => null],
        ['alt' => "mongolian\u{180E}vowel", 'title' => null],
        ['alt' => "invisible\u{206A}operator", 'title' => null],
    ];

    foreach ($cases as $index => $metadata) {
        try {
            $manager->create(MediaFixtures::pngUpload(), false, ['en' => $metadata]);
            $this->fail("Unicode metadata case [$index] should have been rejected.");
        } catch (MediaOperationException $exception) {
            expect($exception->errorKey())->toBe('generic', "Unexpected error key for Unicode metadata case [$index].");
        }
    }

    expect(Media::query()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBe([]);
});

test('metadata keeps the emoji ZWJ allowlist', function () {
    $media = app(MediaManager::class)->create(
        MediaFixtures::pngUpload(),
        false,
        ['en' => ['alt' => "Family \u{200D} emoji"]],
    );

    expect($media->translations()->sole()->alt)->toBe("Family \u{200D} emoji");
});

test('the create path enforces the configured media capacity limits before writing', function () {
    config(['media.limits.files' => 0]);
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldNotReceive('put');
    Storage::set('media', $disk);

    try {
        app(MediaManager::class)->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
        $this->fail('The create path should enforce the media capacity limit.');
    } catch (MediaOperationException $exception) {
        expect($exception->errorKey())->toBe('limit-exceeded');
    }

    expect(Media::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0);
});

test('valid uploads and replacements work for JPEG, PNG, WebP and GIF', function () {
    $manager = app(MediaManager::class);
    $cases = [
        'jpg' => [MediaFixtures::jpegUpload('photo.jpg'), MediaFixtures::jpegUpload('second.jpg'), 'image/jpeg'],
        'png' => [MediaFixtures::pngUpload('photo.png', 2, 3), MediaFixtures::pngUpload('second.png', 4, 5), 'image/png'],
        'webp' => [MediaFixtures::webpUpload('photo.webp'), MediaFixtures::webpUpload('second.webp'), 'image/webp'],
        'gif' => [MediaFixtures::gifUpload('photo.gif'), MediaFixtures::gifUpload('second.gif'), 'image/gif'],
    ];

    foreach ($cases as $format => [$upload, $replacementUpload, $mimeType]) {
        $media = $manager->create($upload, false, ['en' => ['alt' => 'A '.$format]]);
        $file = $media->files()->sole();

        expect($file->format)->toBe($format)
            ->and($file->mime_type)->toBe($mimeType)
            ->and(str_ends_with($file->storage_key, '.'.$format))->toBeTrue()
            ->and($file->width)->toBeGreaterThan(0)
            ->and($file->height)->toBeGreaterThan(0);

        $replacement = $manager->replace($media->id, $replacementUpload);

        expect($replacement->format)->toBe($format)
            ->and($replacement->mime_type)->toBe($mimeType)
            ->and(str_ends_with($replacement->storage_key, '.'.$format))->toBeTrue()
            ->and($replacement->version)->toBe(2)
            ->and($replacement->width)->toBeGreaterThan(0)
            ->and($replacement->height)->toBeGreaterThan(0);
    }
});

test('a valid image without a file extension is accepted and stored with the derived format', function () {
    $media = app(MediaManager::class)->create(
        MediaFixtures::upload('photo', MediaFixtures::png()),
        false,
        ['en' => ['alt' => 'A cat']],
    );
    $file = $media->files()->sole();

    expect($file->format)->toBe('png')
        ->and($file->mime_type)->toBe('image/png')
        ->and($file->original_name)->toBe('photo')
        ->and(str_ends_with($file->storage_key, '.png'))->toBeTrue();
});

test('an audit failure during metadata update rolls back without changing files', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'Old alt']]);

    $audit = Mockery::mock(AdminAuditLogger::class);
    $audit->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit destination unavailable'));
    $this->app->instance(AdminAuditLogger::class, $audit);
    $this->app->forgetInstance(MediaManager::class);

    expect(fn () => app(MediaManager::class)->updateMetadata($media->id, true, ['en' => ['alt' => '']]))
        ->toThrow(RuntimeException::class);

    expect($media->fresh()->is_decorative)->toBeFalse()
        ->and($media->fresh()->localized('en'))->toBe(['alt' => 'Old alt', 'title' => null])
        ->and(AdminAuditEvent::query()->where('operation', 'media.update')->count())->toBe(0);
});

test('an audit failure during replacement restores the previous file and metadata', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
    $original = $media->files()->sole();
    $originalContents = Storage::disk('media')->get($original->storage_key);

    $audit = Mockery::mock(AdminAuditLogger::class);
    $audit->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit destination unavailable'));
    $this->app->instance(AdminAuditLogger::class, $audit);
    $this->app->forgetInstance(MediaManager::class);

    expect(fn () => app(MediaManager::class)->replace($media->id, MediaFixtures::pngUpload('new.png', 2, 2)))
        ->toThrow(RuntimeException::class);

    $file = $media->fresh()->files()->sole();

    expect($file->version)->toBe(1)
        ->and($file->storage_key)->toBe($original->storage_key)
        ->and($file->checksum)->toBe($original->checksum)
        ->and($file->size)->toBe($original->size)
        ->and($file->width)->toBe($original->width)
        ->and($file->height)->toBe($original->height)
        ->and(Storage::disk('media')->allFiles())->toBe([$original->storage_key])
        ->and(Storage::disk('media')->get($original->storage_key))->toBe($originalContents)
        ->and(AdminAuditEvent::query()->where('operation', 'media.replace')->count())->toBe(0);
});

test('a failed replacement deletes the new file when no previous file exists', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
    $original = $media->files()->sole();
    Storage::disk('media')->delete($original->storage_key);

    $audit = Mockery::mock(AdminAuditLogger::class);
    $audit->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit destination unavailable'));
    $this->app->instance(AdminAuditLogger::class, $audit);
    $this->app->forgetInstance(MediaManager::class);

    expect(fn () => app(MediaManager::class)->replace($media->id, MediaFixtures::pngUpload('new.png', 2, 2)))
        ->toThrow(RuntimeException::class);

    expect(Storage::disk('media')->allFiles())->toBe([])
        ->and($media->fresh()->files()->sole()->version)->toBe(1);
});

test('an audit failure during deletion rolls back rows and keeps the file', function () {
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
    $file = $media->files()->sole();

    $audit = Mockery::mock(AdminAuditLogger::class);
    $audit->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit destination unavailable'));
    $this->app->instance(AdminAuditLogger::class, $audit);
    $this->app->forgetInstance(MediaManager::class);

    expect(fn () => app(MediaManager::class)->delete($media->id))->toThrow(RuntimeException::class);

    expect(Media::query()->count())->toBe(1)
        ->and(MediaFile::query()->count())->toBe(1)
        ->and(Storage::disk('media')->exists($file->storage_key))->toBeTrue()
        ->and(AdminAuditEvent::query()->where('operation', 'media.delete')->count())->toBe(0);
});
