<?php

use Modules\Media\Enums\MediaFormat;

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
