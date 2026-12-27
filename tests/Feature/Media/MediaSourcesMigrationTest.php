<?php

use App\Models\AdminAuditEvent;
use App\Services\Admin\AdminAuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Models\Media;
use Modules\Media\Models\MediaFile;
use Modules\Media\Models\MediaSource;
use Modules\Media\Services\MediaManager;
use Tests\Support\MediaDatabase;
use Tests\Support\MediaFixtures;

beforeEach(function () {
    MediaDatabase::reset();
    Storage::fake('media');
});

afterEach(function () {
    MediaDatabase::reset();
});

test('the clean Media schema enforces source and file uniqueness and cascades deletes', function () {
    $media = app(MediaManager::class)->create(MediaFixtures::pngUpload(), true, []);
    $source = $media->sources()->sole();
    $file = $media->files()->sole();

    expect(Schema::hasTable('media_sources'))->toBeTrue()
        ->and(Schema::hasColumn('media_files', 'source_id'))->toBeTrue()
        ->and(Schema::hasColumn('media_files', 'is_original'))->toBeTrue()
        ->and(Schema::hasColumn('media_files', 'variant_key'))->toBeFalse();

    expect(fn () => MediaSource::query()->create([
        'media_id' => $media->id,
        'profile' => 'content',
        'key' => 'sm',
        'priority' => 10,
    ]))->not->toThrow(QueryException::class);

    expect(fn () => MediaSource::query()->create([
        'media_id' => $media->id,
        'profile' => 'content',
        'key' => 'sm',
        'priority' => 20,
    ]))->toThrow(QueryException::class)
        ->and(fn () => MediaSource::query()->create([
            'media_id' => $media->id,
            'profile' => 'content',
            'key' => 'm',
            'priority' => 10,
        ]))->toThrow(QueryException::class)
        ->and(fn () => MediaFile::query()->create([
            'source_id' => $source->id,
            'format' => $file->format,
            'mime_type' => 'image/png',
            'width' => 1,
            'height' => 1,
            'size' => 1,
            'storage_disk' => 'media',
            'storage_key' => 'duplicate.png',
            'checksum' => str_repeat('a', 64),
            'version' => 1,
        ]))->toThrow(QueryException::class);

    DB::table('media')->where('id', $media->id)->delete();

    expect(MediaSource::query()->count())->toBe(0)
        ->and(MediaFile::query()->count())->toBe(0);
});

test('the destructive migration resets Media data and preserves the audit history', function () {
    $migration = require base_path('Modules/Media/database/migrations/2026_12_27_000000_reset_media_sources.php');

    try {
        $migration->down();

        expect(Schema::hasColumns('media_files', ['media_id', 'profile', 'variant_key', 'format']))->toBeTrue()
            ->and(Schema::hasTable('media_sources'))->toBeFalse()
            ->and(DB::table('media')->count())->toBe(0)
            ->and(DB::table('media_files')->count())->toBe(0);

        $now = now();
        $languageId = (int) DB::table('languages')->where('locale', 'en')->value('id');
        $mediaId = DB::table('media')->insertGetId([
            'public_id' => '01hzy000000000000000000000',
            'is_decorative' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('media_translations')->insert([
            'media_id' => $mediaId,
            'language_id' => $languageId,
            'alt' => 'Legacy',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('media_files')->insert([
            'media_id' => $mediaId,
            'profile' => 'content',
            'variant_key' => 'w640',
            'format' => 'jpg',
            'mime_type' => 'image/jpeg',
            'width' => 640,
            'height' => 480,
            'size' => 10,
            'storage_disk' => 'media',
            'storage_key' => 'legacy/content/w640.jpg',
            'checksum' => str_repeat('c', 64),
            'version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        app(AdminAuditLogger::class)->record('media.create', 'media', $mediaId, null, ['legacy' => true]);
        $auditBefore = AdminAuditEvent::query()->count();

        $migration->up();

        expect($auditBefore)->toBe(1)
            ->and(AdminAuditEvent::query()->count())->toBe(1)
            ->and(Schema::hasTable('media_sources'))->toBeTrue()
            ->and(Schema::hasColumn('media_files', 'source_id'))->toBeTrue()
            ->and(Schema::hasColumn('media_files', 'is_original'))->toBeTrue()
            ->and(Schema::hasColumn('media_files', 'variant_key'))->toBeFalse()
            ->and(Media::query()->count())->toBe(0)
            ->and(DB::table('media_translations')->count())->toBe(0)
            ->and(MediaSource::query()->count())->toBe(0)
            ->and(MediaFile::query()->count())->toBe(0);
    } finally {
        MediaDatabase::reset();
    }
});
