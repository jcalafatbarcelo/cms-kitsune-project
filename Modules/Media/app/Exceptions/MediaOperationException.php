<?php

namespace Modules\Media\Exceptions;

use RuntimeException;
use Throwable;

class MediaOperationException extends RuntimeException
{
    public const INVALID_FILE = 'invalid-file';

    public const TOO_LARGE = 'too-large';

    public const LIMIT_EXCEEDED = 'limit-exceeded';

    public const DIMENSIONS = 'dimensions';

    public const ALT_REQUIRED = 'alt-required';

    public const ALT_MUST_BE_EMPTY = 'alt-must-be-empty';

    public const GENERIC = 'generic';

    public const INVALID_BREAKPOINT = 'invalid-breakpoint';

    public const SOURCE_OCCUPIED = 'source-occupied';

    public const INVALID_SOURCES = 'invalid-sources';

    public const DEFAULT_REQUIRED = 'default-required';

    public const SLOT_OCCUPIED = 'slot-occupied';

    public const STALE_FILE = 'stale-file';

    private readonly string $detail;

    public function __construct(
        private readonly string $errorKey = self::GENERIC,
        string $message = '',
        ?Throwable $previous = null,
        private readonly ?string $field = null,
    ) {
        $this->detail = $message;
        parent::__construct($message === '' ? $errorKey : $errorKey.': '.$message, 0, $previous);
    }

    public function errorKey(): string
    {
        return $this->errorKey;
    }

    public function field(): ?string
    {
        return $this->field;
    }

    public function forField(string $field): self
    {
        return new self($this->errorKey, $this->detail, $this, $field);
    }

    public function uiKey(): string
    {
        return 'admin.media.errors.'.$this->errorKey;
    }
}
