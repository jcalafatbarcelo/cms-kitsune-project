<?php

use Modules\Media\Exceptions\MediaOperationException;

test('forField keeps a single error key prefix in the exception message', function () {
    $exception = new MediaOperationException(MediaOperationException::INVALID_BREAKPOINT, 'The source breakpoint is not supported.');
    $targeted = $exception->forField('sources.1.breakpoint');

    expect($exception->getMessage())->toBe('invalid-breakpoint: The source breakpoint is not supported.')
        ->and($targeted->getMessage())->toBe('invalid-breakpoint: The source breakpoint is not supported.')
        ->and($targeted->errorKey())->toBe('invalid-breakpoint')
        ->and($targeted->field())->toBe('sources.1.breakpoint');

    $plain = new MediaOperationException('stale-file');
    expect($plain->getMessage())->toBe('stale-file')
        ->and($plain->forField('operation')->getMessage())->toBe('stale-file');
});
