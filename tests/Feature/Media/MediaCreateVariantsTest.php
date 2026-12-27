<?php

use App\Models\AdminAuditEvent;
use App\Services\Admin\AdminAuditLogger;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Logger as IlluminateLogger;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Exceptions\MediaOperationException;
use Modules\Media\Models\Media;
use Modules\Media\Models\MediaFile;
use Modules\Media\Models\MediaSource;
use Modules\Media\Models\MediaTranslation;
use Modules\Media\Services\MediaManager;
use Monolog\Handler\TestHandler;
use Monolog\Logger as MonologLogger;
use Tests\Support\MediaDatabase;
use Tests\Support\MediaFixtures;

beforeEach(function () {
    MediaDatabase::reset();
    Storage::fake('media', ['url' => 'https://cdn.example.test/storage/media']);
});

test('creation stores sources grouped by breakpoint with automatic priorities and one audit event', function () {
    $media = app(MediaManager::class)->create(
        MediaFixtures::pngUpload('original.png', 1, 1),
        false,
        ['en' => ['alt' => 'A cat', 'title' => 'Cat photo']],
        [
            ['breakpoint' => 'sm', 'file' => MediaFixtures::jpegUpload('sm.jpg'), 'format' => 'webp', 'profile' => 'opengraph'],
            ['breakpoint' => 't', 'priority' => '1', 'file' => MediaFixtures::webpUpload('t.webp')],
            ['breakpoint' => 'none', 'priority' => 'not-a-number', 'file' => MediaFixtures::gifUpload('none.gif')],
            ['breakpoint' => 'sm', 'file' => MediaFixtures::webpUpload('sm.webp')],
        ],
    );

    $sources = $media->sources()->orderBy('id')->get();
    $files = $media->files()->orderBy('id')->get();

    expect($sources->map(fn (MediaSource $source) => [$source->profile, $source->key, $source->priority])->all())->toBe([
        ['content', 'default', null],
        ['content', 'sm', 10],
        ['content', 't', 30],
        ['content', 'none', 100],
    ])->and($files->map(fn (MediaFile $file) => [
        $file->source->key,
        $file->format,
        $file->storage_key,
        $file->is_original,
    ])->all())->toBe([
        ['default', 'png', $media->public_id.'/content/default.png', true],
        ['sm', 'jpg', $media->public_id.'/content/sm.jpg', false],
        ['sm', 'webp', $media->public_id.'/content/sm.webp', false],
        ['t', 'webp', $media->public_id.'/content/t.webp', false],
        ['none', 'gif', $media->public_id.'/content/none.gif', false],
    ]);

    foreach ($files as $file) {
        expect(Storage::disk('media')->exists($file->storage_key))->toBeTrue()
            ->and($file->version)->toBe(1);
    }

    $events = AdminAuditEvent::query()->where('operation', 'like', 'media.%')->get();
    $event = $events->sole();

    expect($event->operation)->toBe('media.create')
        ->and($event->after_state['translations']['en'])->toBe(['alt' => 'A cat', 'title' => 'Cat photo'])
        ->and($event->after_state['sources'])->toHaveCount(4)
        ->and($event->after_state['files'])->toHaveCount(5)
        ->and($event->after_state['files'][1])->toMatchArray([
            'source_key' => 'sm', 'priority' => 10, 'format' => 'jpg', 'is_original' => false,
        ])
        ->and(AdminAuditEvent::query()->where('operation', 'like', 'media.file.%')->count())->toBe(0)
        ->and($events->toJson())->not->toContain('storage_key', 'storage_disk', $media->public_id.'/content/');
});

test('creation rejects invalid source breakpoints before writing', function (string $breakpoint) {
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldNotReceive('put');
    Storage::set('media', $disk);

    try {
        app(MediaManager::class)->create(
            MediaFixtures::pngUpload('original.png'),
            true,
            [],
            [['breakpoint' => $breakpoint, 'priority' => 10, 'file' => MediaFixtures::jpegUpload()]],
        );
        $this->fail("The breakpoint [$breakpoint] should have been rejected.");
    } catch (MediaOperationException $exception) {
        expect($exception->errorKey())->toBe('invalid-breakpoint')
            ->and($exception->field())->toBe('sources.0.breakpoint');
    }

    expect(Media::query()->count())->toBe(0)
        ->and(MediaSource::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(AdminAuditEvent::query()->count())->toBe(0);
})->with(['w640', 'default', 'c-custom', 'sm, m', '']);

test('creation rejects occupied format slots before writing', function () {
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldNotReceive('put');
    Storage::set('media', $disk);

    $blocks = [
        ['breakpoint' => 'sm', 'file' => MediaFixtures::jpegUpload('sm-a.jpg')],
        ['breakpoint' => 'sm', 'file' => MediaFixtures::jpegUpload('sm-b.jpg')],
    ];

    try {
        app(MediaManager::class)->create(MediaFixtures::pngUpload('original.png'), true, [], $blocks);
        $this->fail('The occupied slot should have been rejected.');
    } catch (MediaOperationException $exception) {
        expect($exception->errorKey())->toBe('slot-occupied')
            ->and($exception->field())->toBe('sources.1.file');
    }

    expect(Media::query()->count())->toBe(0)
        ->and(MediaTranslation::query()->count())->toBe(0)
        ->and(MediaSource::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(AdminAuditEvent::query()->count())->toBe(0);
});

test('creation rejects invalid source files, dimensions and malformed blocks before writing', function (string $case, string $errorKey, string $field) {
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldNotReceive('put');
    Storage::set('media', $disk);

    $blocks = match ($case) {
        'svg' => [['breakpoint' => 'sm', 'priority' => 10, 'file' => MediaFixtures::upload('icon.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>')]],
        'dimensions' => [['breakpoint' => 'sm', 'priority' => 10, 'file' => MediaFixtures::upload('huge.png', MediaFixtures::pngWithHeader(5001, 1))]],
        'missing-file' => [['breakpoint' => 'sm', 'priority' => 10]],
        'not-array' => ['not-a-block'],
    };

    try {
        app(MediaManager::class)->create(MediaFixtures::pngUpload('original.png'), true, [], $blocks);
        $this->fail("The [$case] case should have been rejected.");
    } catch (MediaOperationException $exception) {
        expect($exception->errorKey())->toBe($errorKey)
            ->and($exception->field())->toBe($field);
    }

    expect(Media::query()->count())->toBe(0)
        ->and(MediaSource::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(AdminAuditEvent::query()->count())->toBe(0);
})->with([
    'invalid type' => ['svg', 'invalid-file', 'sources.0.file'],
    'dimension limit' => ['dimensions', 'dimensions', 'sources.0.file'],
    'missing file' => ['missing-file', 'invalid-file', 'sources.0.file'],
    'not an array' => ['not-array', 'invalid-sources', 'sources'],
]);

test('creation enforces aggregate file count and total size before writing', function (string $limit) {
    config([
        'media.limits.files' => $limit === 'files' ? 1 : 10,
        'media.limits.total_bytes' => $limit === 'total_bytes'
            ? strlen(MediaFixtures::png()) + strlen(MediaFixtures::jpeg()) - 1
            : 10 * 1024 * 1024,
    ]);
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldNotReceive('put');
    Storage::set('media', $disk);

    try {
        app(MediaManager::class)->create(
            MediaFixtures::pngUpload(),
            true,
            [],
            [['breakpoint' => 'sm', 'priority' => 10, 'file' => MediaFixtures::jpegUpload()]],
        );
        $this->fail('The aggregate media limit should have rejected creation.');
    } catch (MediaOperationException $exception) {
        expect($exception->errorKey())->toBe('limit-exceeded')
            ->and($exception->field())->toBe('sources');
    }

    expect(Media::query()->count())->toBe(0)
        ->and(MediaTranslation::query()->count())->toBe(0)
        ->and(MediaSource::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(AdminAuditEvent::query()->count())->toBe(0);
})->with([
    'files' => ['files'],
    'total_bytes' => ['total_bytes'],
]);

test('creation enforces the real aggregate size limit before writing', function () {
    $padded = function (string $name, int $width): UploadedFile {
        $png = MediaFixtures::png($width, 1);

        return MediaFixtures::upload($name, $png.str_repeat("\0", 2_700_000 - strlen($png)));
    };
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldNotReceive('put');
    Storage::set('media', $disk);

    try {
        app(MediaManager::class)->create(
            $padded('original.png', 1),
            true,
            [],
            [
                ['breakpoint' => 'sm', 'priority' => 10, 'file' => $padded('sm.png', 2)],
                ['breakpoint' => 'm', 'priority' => 20, 'file' => $padded('m.png', 3)],
                ['breakpoint' => 't', 'priority' => 30, 'file' => $padded('t.png', 4)],
            ],
        );
        $this->fail('The real aggregate size limit should have rejected creation.');
    } catch (MediaOperationException $exception) {
        expect($exception->errorKey())->toBe('limit-exceeded')
            ->and($exception->field())->toBe('sources');
    }

    expect(Media::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(AdminAuditEvent::query()->count())->toBe(0);
});

test('creation enforces the three mebibyte per-file limit on sources before writing', function () {
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldNotReceive('put');
    Storage::set('media', $disk);

    $oversized = MediaFixtures::upload(
        'huge.png',
        MediaFixtures::png().str_repeat("\0", 3 * 1024 * 1024),
    );

    try {
        app(MediaManager::class)->create(
            MediaFixtures::pngUpload(),
            true,
            [],
            [['breakpoint' => 'sm', 'priority' => 10, 'file' => $oversized]],
        );
        $this->fail('The oversized source file should have been rejected.');
    } catch (MediaOperationException $exception) {
        expect($exception->errorKey())->toBe('too-large')
            ->and($exception->field())->toBe('sources.0.file');
    }

    expect(Media::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(AdminAuditEvent::query()->count())->toBe(0);
});

test('creation with sources removes every written file when metadata validation fails', function () {
    expect(fn () => app(MediaManager::class)->create(
        MediaFixtures::pngUpload(),
        false,
        ['en' => ['title' => 'Only a title']],
        [
            ['breakpoint' => 'sm', 'priority' => 10, 'file' => MediaFixtures::jpegUpload('sm.jpg')],
            ['breakpoint' => 'm', 'priority' => 20, 'file' => MediaFixtures::webpUpload('m.webp')],
        ],
    ))->toThrow(MediaOperationException::class);

    expect(Media::query()->count())->toBe(0)
        ->and(MediaTranslation::query()->count())->toBe(0)
        ->and(MediaSource::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBe([])
        ->and(AdminAuditEvent::query()->count())->toBe(0);
});

test('a failed audit write during creation rolls back rows and removes every written file', function () {
    $audit = Mockery::mock(AdminAuditLogger::class);
    $audit->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit destination unavailable'));
    $this->app->instance(AdminAuditLogger::class, $audit);
    $this->app->forgetInstance(MediaManager::class);

    expect(fn () => app(MediaManager::class)->create(
        MediaFixtures::pngUpload(),
        false,
        ['en' => ['alt' => 'A cat']],
        [
            ['breakpoint' => 'sm', 'priority' => 10, 'file' => MediaFixtures::jpegUpload('sm.jpg')],
            ['breakpoint' => 'm', 'priority' => 20, 'file' => MediaFixtures::webpUpload('m.webp')],
        ],
    ))->toThrow(RuntimeException::class, 'Audit destination unavailable');

    expect(Media::query()->count())->toBe(0)
        ->and(MediaTranslation::query()->count())->toBe(0)
        ->and(MediaSource::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBe([])
        ->and(AdminAuditEvent::query()->count())->toBe(0);
});

test('a failed database write during creation rolls back and removes every written file', function () {
    MediaFile::created(function () {
        throw new RuntimeException('Database insert failed');
    });

    expect(fn () => app(MediaManager::class)->create(
        MediaFixtures::pngUpload(),
        false,
        ['en' => ['alt' => 'A cat']],
        [
            ['breakpoint' => 'sm', 'priority' => 10, 'file' => MediaFixtures::jpegUpload('sm.jpg')],
            ['breakpoint' => 'm', 'priority' => 20, 'file' => MediaFixtures::webpUpload('m.webp')],
        ],
    ))->toThrow(RuntimeException::class, 'Database insert failed');

    expect(Media::query()->count())->toBe(0)
        ->and(MediaTranslation::query()->count())->toBe(0)
        ->and(MediaSource::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBe([])
        ->and(AdminAuditEvent::query()->count())->toBe(0);
});

test('a disk write failure partway through creation removes previously written files', function (string $mode) {
    $realDisk = Storage::disk('media');
    $putCalls = 0;
    $deleted = [];
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('put')->twice()->andReturnUsing(function (string $key, $stream) use ($realDisk, $mode, &$putCalls) {
        $putCalls++;
        if ($putCalls === 2) {
            if ($mode === 'throw') {
                throw new RuntimeException('write failed');
            }

            return false;
        }

        return $realDisk->put($key, $stream);
    });
    $disk->shouldReceive('delete')->zeroOrMoreTimes()->andReturnUsing(function (string $key) use ($realDisk, &$deleted) {
        $deleted[] = $key;

        return $realDisk->delete($key);
    });
    Storage::set('media', $disk);

    expect(fn () => app(MediaManager::class)->create(
        MediaFixtures::pngUpload(),
        false,
        ['en' => ['alt' => 'A cat']],
        [
            ['breakpoint' => 'sm', 'priority' => 10, 'file' => MediaFixtures::jpegUpload('sm.jpg')],
            ['breakpoint' => 'm', 'priority' => 20, 'file' => MediaFixtures::webpUpload('m.webp')],
        ],
    ))->toThrow(RuntimeException::class);

    expect($putCalls)->toBe(2)
        ->and($deleted)->toHaveCount(2)
        ->and($realDisk->allFiles())->toBe([])
        ->and(Media::query()->count())->toBe(0)
        ->and(MediaTranslation::query()->count())->toBe(0)
        ->and(MediaSource::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(AdminAuditEvent::query()->count())->toBe(0);
})->with([
    'throw' => ['throw'],
    'false' => ['false'],
]);

test('a failed creation cleanup logs a warning without keys and keeps rows and audit empty', function () {
    $realDisk = Storage::disk('media');
    $written = [];
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('put')->times(3)->andReturnUsing(function (string $key, $stream) use ($realDisk, &$written) {
        $written[] = $key;

        return $realDisk->put($key, $stream);
    });
    $disk->shouldReceive('delete')->zeroOrMoreTimes()->andReturnFalse();
    Storage::set('media', $disk);

    $audit = Mockery::mock(AdminAuditLogger::class);
    $audit->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit destination unavailable'));
    $this->app->instance(AdminAuditLogger::class, $audit);
    $this->app->forgetInstance(MediaManager::class);

    $handler = new TestHandler;
    Log::swap(new IlluminateLogger(new MonologLogger('testing', [$handler])));

    expect(fn () => app(MediaManager::class)->create(
        MediaFixtures::pngUpload(),
        true,
        [],
        [
            ['breakpoint' => 'sm', 'priority' => 10, 'file' => MediaFixtures::jpegUpload('sm.jpg')],
            ['breakpoint' => 'm', 'priority' => 20, 'file' => MediaFixtures::webpUpload('m.webp')],
        ],
    ))->toThrow(RuntimeException::class, 'Audit destination unavailable');

    expect(Media::query()->count())->toBe(0)
        ->and(MediaTranslation::query()->count())->toBe(0)
        ->and(MediaSource::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0)
        ->and(AdminAuditEvent::query()->count())->toBe(0)
        ->and($realDisk->allFiles())->toHaveCount(3)
        ->and($handler->hasWarningRecords())->toBeTrue();

    foreach ($handler->getRecords() as $record) {
        $logged = $record->message.json_encode($record->context);
        foreach (array_merge($written, [$realDisk->allFiles()[0]]) as $key) {
            expect($logged)->not->toContain($key);
        }
    }
});
