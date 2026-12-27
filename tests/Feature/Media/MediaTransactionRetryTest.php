<?php

use Illuminate\Support\Facades\Storage;
use Modules\Media\Models\Media;
use Modules\Media\Models\MediaFile;
use Modules\Media\Models\MediaTranslation;
use Modules\Media\Services\MediaManager;
use Tests\Support\MediaDatabase;
use Tests\Support\MediaFixtures;

beforeEach(function () {
    MediaDatabase::reset();
    Storage::fake('media');
});

test('a transaction retry does not duplicate or orphan the stored file', function () {
    $attempts = 0;
    MediaFile::created(function () use (&$attempts) {
        $attempts++;
        if ($attempts === 1) {
            throw new PDOException('simulated deadlock', 40001);
        }
    });

    $media = app(MediaManager::class)->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);

    expect($attempts)->toBe(2)
        ->and(Media::query()->count())->toBe(1)
        ->and(MediaTranslation::query()->count())->toBe(1)
        ->and(MediaFile::query()->count())->toBe(1)
        ->and(Storage::disk('media')->allFiles())->toHaveCount(1)
        ->and($media->files()->sole()->storage_disk)->toBe('media');
});
