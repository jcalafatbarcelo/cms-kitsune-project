<?php

namespace Modules\Media\Exceptions;

use RuntimeException;
use Throwable;

class MediaOperationException extends RuntimeException
{
    public const INVALID_FILE = 'invalid-file';

    public const TOO_LARGE = 'too-large';

    public const DIMENSIONS = 'dimensions';

    public const ALT_REQUIRED = 'alt-required';

    public const ALT_MUST_BE_EMPTY = 'alt-must-be-empty';

    public const GENERIC = 'generic';

    public function __construct(private readonly string $errorKey = self::GENERIC, string $message = '', ?Throwable $previous = null)
    {
        parent::__construct($message === '' ? $errorKey : $message, 0, $previous);
    }

    public function errorKey(): string
    {
        return $this->errorKey;
    }

    public function uiKey(): string
    {
        return 'admin.media.errors.'.$this->errorKey;
    }
}
