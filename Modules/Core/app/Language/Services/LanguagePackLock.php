<?php

namespace Modules\Core\Language\Services;

use Modules\Core\Language\Exceptions\LanguageOperationException;

class LanguagePackLock
{
    /** @var resource|null */
    private $handle = null;

    private int $depth = 0;

    private ?int $mode = null;

    public function __construct(private readonly string $path) {}

    public function shared(callable $callback): mixed
    {
        return $this->withLock(LOCK_SH, $callback);
    }

    public function exclusive(callable $callback): mixed
    {
        return $this->withLock(LOCK_EX, $callback);
    }

    public function isHeld(): bool
    {
        return $this->depth > 0;
    }

    private function withLock(int $mode, callable $callback): mixed
    {
        $this->acquire($mode);

        try {
            return $callback();
        } finally {
            $this->release();
        }
    }

    private function acquire(int $mode): void
    {
        if ($this->depth > 0) {
            if ($this->mode === LOCK_SH && $mode === LOCK_EX) {
                if ($this->handle === null || ! @flock($this->handle, LOCK_EX)) {
                    throw new LanguageOperationException('Could not upgrade the language catalog lock.');
                }

                $this->mode = LOCK_EX;
            }

            $this->depth++;

            return;
        }

        $this->ensureLockDirectory();
        $previousUmask = umask(0);

        try {
            $handle = @fopen($this->path, 'c');
        } finally {
            umask($previousUmask);
        }

        if ($handle === false) {
            throw new LanguageOperationException('Could not open the language catalog lock file.');
        }

        @chmod($this->path, 0666);

        if (! @flock($handle, $mode)) {
            fclose($handle);

            throw new LanguageOperationException('Could not acquire the language catalog lock.');
        }

        $this->handle = $handle;
        $this->mode = $mode;
        $this->depth = 1;
    }

    private function release(): void
    {
        if ($this->depth <= 0) {
            return;
        }

        $this->depth--;

        if ($this->depth > 0) {
            return;
        }

        if (is_resource($this->handle)) {
            @flock($this->handle, LOCK_UN);
            @fclose($this->handle);
        }

        $this->handle = null;
        $this->mode = null;
    }

    private function ensureLockDirectory(): void
    {
        $directory = dirname($this->path);

        if (! is_dir($directory) && ! @mkdir($directory, 0777, true) && ! is_dir($directory)) {
            throw new LanguageOperationException('The language catalog lock directory is unavailable.');
        }
    }
}
