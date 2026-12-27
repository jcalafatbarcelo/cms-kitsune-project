<?php

use Modules\Media\Enums\MediaFormat;
use Tests\Support\MediaFixtures;

test('installation and developer guides document web SAPI and mutation prerequisites', function () {
    $docs = __DIR__.'/../../../docs/';
    expect(file_get_contents($docs.'getting-started/installation.md'))->toContain('PHP-FPM', 'SAPI web', 'fileinfo')
        ->and(file_get_contents($docs.'developers/media.md'))->toContain('media.locks.ttl', 'nested-transaction', 'staging');
});

test('png fixtures include RGB pixels for each declared scanline', function () {
    $png = MediaFixtures::png(3, 5);
    $offset = strpos($png, 'IDAT');
    $length = unpack('N', substr($png, $offset - 4, 4))[1];
    expect(strlen(gzuncompress(substr($png, $offset + 4, $length))))->toBe(5 * (1 + 3 * 3));
});

test('MediaFormat maps MIME types and compatible file extensions', function () {
    $expected = [
        'jpg' => ['image/jpeg', ['jpg', 'jpeg']],
        'png' => ['image/png', ['png']],
        'webp' => ['image/webp', ['webp']],
        'gif' => ['image/gif', ['gif']],
    ];

    foreach ($expected as $value => [$mimeType, $extensions]) {
        $format = MediaFormat::from($value);

        expect($format->mimeType())->toBe($mimeType)
            ->and($format->extensions())->toBe($extensions)
            ->and(MediaFormat::fromMimeType($mimeType))->toBe($format);
    }

    expect(MediaFormat::fromMimeType('image/svg+xml'))->toBeNull()
        ->and(MediaFormat::fromMimeType('text/html'))->toBeNull();
});
