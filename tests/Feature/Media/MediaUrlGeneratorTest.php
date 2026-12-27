<?php

use Illuminate\Support\Facades\Storage;
use Modules\Media\Models\MediaFile;
use Modules\Media\Services\MediaManager;
use Modules\Media\Services\MediaUrlGenerator;
use Tests\Support\MediaDatabase;
use Tests\Support\MediaFixtures;

beforeEach(function () {
    MediaDatabase::reset();
    Storage::fake('media', ['url' => 'https://cdn.example.test/storage/media']);
});

test('the URL generator builds a stable public URL from the recorded disk and version', function () {
    $media = app(MediaManager::class)->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
    $file = $media->files()->sole();
    $generator = app(MediaUrlGenerator::class);

    expect($file->storage_key)->toBe($media->public_id.'/content/default.png')
        ->and($generator->url($file))->toBe('https://cdn.example.test/storage/media/'.$file->storage_key.'?v=1');

    $replacement = app(MediaManager::class)->replace($media->id, MediaFixtures::pngUpload('new.png', 2, 2));

    expect($replacement->storage_key)->toBe($file->storage_key)
        ->and($generator->url($replacement))->toBe('https://cdn.example.test/storage/media/'.$file->storage_key.'?v=2');
});

test('replacement writes to the recorded disk even when the configured disk changes', function () {
    config(['filesystems.disks.media-alt' => ['url' => 'https://alt.example.test/storage/media-alt']]);
    Storage::fake('media-alt', ['url' => 'https://alt.example.test/storage/media-alt']);
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
    $original = $media->files()->sole();
    $generator = app(MediaUrlGenerator::class);
    $originalUrl = $generator->url($original);

    config(['media.disk' => 'media-alt']);

    $replacement = $manager->replace($media->id, MediaFixtures::pngUpload('new.png', 2, 2));
    $replacedUrl = $generator->url($replacement);

    expect($replacement->storage_disk)->toBe('media')
        ->and($replacement->storage_key)->toBe($original->storage_key)
        ->and(parse_url($replacedUrl, PHP_URL_HOST))->toBe('cdn.example.test')
        ->and(parse_url($replacedUrl, PHP_URL_PATH))->toBe(parse_url($originalUrl, PHP_URL_PATH))
        ->and(parse_url($replacedUrl, PHP_URL_QUERY))->toBe('v=2')
        ->and(Storage::disk('media-alt')->allFiles())->toBe([]);
});

test('the URL generator fails when the recorded disk is not configured', function () {
    $file = new MediaFile([
        'storage_disk' => 'missing-disk',
        'storage_key' => 'abc/content/default.png',
        'version' => 1,
    ]);

    expect(fn () => app(MediaUrlGenerator::class)->url($file))->toThrow(RuntimeException::class);
});

test('the URL generator fails when the recorded disk does not declare a URL', function () {
    config(['filesystems.disks.media-no-url' => ['driver' => 'local', 'root' => storage_path('framework/testing/disks/media-no-url')]]);
    Storage::fake('media-no-url');

    $file = new MediaFile([
        'storage_disk' => 'media-no-url',
        'storage_key' => 'abc/content/default.png',
        'version' => 1,
    ]);

    expect(fn () => app(MediaUrlGenerator::class)->url($file))->toThrow(RuntimeException::class);
});

test('the URL generator preserves a valid relative disk URL', function () {
    config(['filesystems.disks.media-relative' => ['url' => '/storage/media-relative']]);
    Storage::fake('media-relative', ['url' => '/storage/media-relative']);

    $file = new MediaFile([
        'storage_disk' => 'media-relative',
        'storage_key' => 'abc/content/default.png',
        'version' => 3,
    ]);

    expect(app(MediaUrlGenerator::class)->url($file))
        ->toBe('/storage/media-relative/abc/content/default.png?v=3');
});

test('media is delivered by the public disk and never through a PHP route', function () {
    $media = app(MediaManager::class)->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
    $url = app(MediaUrlGenerator::class)->url($media->files()->sole());
    $uris = collect(app('router')->getRoutes()->getRoutes())->map(fn ($route) => $route->uri());

    expect($url)->toBe('https://cdn.example.test/storage/media/'.$media->public_id.'/content/default.png?v=1')
        ->and($uris->filter(fn (string $uri) => in_array($uri, ['media', 'media/{path}', 'storage/media/{path}'], true)))->toBeEmpty();
});

test('the URL generator follows the disk recorded on each media file', function () {
    config(['filesystems.disks.media-alt' => ['url' => 'https://alt.example.test/storage/media-alt']]);
    Storage::fake('media-alt', ['url' => 'https://alt.example.test/storage/media-alt']);
    $manager = app(MediaManager::class);
    $media = $manager->create(MediaFixtures::pngUpload(), false, ['en' => ['alt' => 'A cat']]);
    $original = $media->files()->sole();

    config(['media.disk' => 'media-alt']);

    $second = $manager->create(MediaFixtures::jpegUpload(), false, ['en' => ['alt' => 'Another cat']]);
    $secondFile = $second->files()->sole();
    $generator = app(MediaUrlGenerator::class);

    expect($generator->url($original))->toBe('https://cdn.example.test/storage/media/'.$original->storage_key.'?v=1')
        ->and($secondFile->storage_disk)->toBe('media-alt')
        ->and($generator->url($secondFile))->toBe('https://alt.example.test/storage/media-alt/'.$secondFile->storage_key.'?v=1');
});
