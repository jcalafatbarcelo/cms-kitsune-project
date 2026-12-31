<?php

namespace Modules\Core\Language\Services;

use Modules\Core\Language\Exceptions\LanguageOperationException;
use Throwable;

class LanguagePackCatalogWriter
{
    /** @param array<string, string> $files path => contents */
    public function write(array $files): void
    {
        $previous = $this->capture(array_keys($files));

        try {
            foreach ($files as $path => $contents) {
                $this->writeFile($path, $contents);
            }
        } catch (Throwable $exception) {
            $this->restore($previous);

            throw new LanguageOperationException(
                'Could not write language pack catalogs: '.$exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /**
     * @param  list<string>  $paths
     * @return array<string, string|null>
     */
    public function capture(array $paths): array
    {
        $previous = [];

        foreach ($paths as $path) {
            if (is_link($path)) {
                throw new LanguageOperationException("Catalog destination [$path] is a symbolic link.");
            }

            if (! file_exists($path)) {
                $previous[$path] = null;

                continue;
            }

            if (! is_file($path)) {
                throw new LanguageOperationException("Catalog destination [$path] is not a regular file.");
            }

            $contents = @file_get_contents($path);

            if ($contents === false) {
                throw new LanguageOperationException("Catalog destination [$path] could not be read.");
            }

            $previous[$path] = $contents;
        }

        return $previous;
    }

    /** @param array<string, string|null> $previous */
    public function restore(array $previous): void
    {
        foreach ($previous as $path => $contents) {
            if ($contents === null) {
                if (is_file($path) || is_link($path)) {
                    @unlink($path);
                }

                continue;
            }

            $this->writeFile($path, $contents);
        }
    }

    protected function writeFile(string $path, string $contents): void
    {
        $directory = dirname($path);

        if (is_link($directory) || ! is_dir($directory)) {
            throw new LanguageOperationException("Catalog directory [$directory] is unavailable.");
        }

        if (is_link($path) || (file_exists($path) && ! is_file($path))) {
            throw new LanguageOperationException("Catalog destination [$path] is not a safe regular file.");
        }

        $temporary = $path.'.tmp.'.bin2hex(random_bytes(8));
        $backup = $path.'.bak.'.bin2hex(random_bytes(8));

        if (@file_put_contents($temporary, $contents, LOCK_EX) !== strlen($contents)) {
            @unlink($temporary);
            throw new LanguageOperationException("Catalog destination [$path] could not be staged.");
        }

        try {
            if (file_exists($path)) {
                if (! @rename($path, $backup)) {
                    throw new LanguageOperationException("Catalog destination [$path] could not be backed up.");
                }

                if (! @rename($temporary, $path)) {
                    @rename($backup, $path);
                    throw new LanguageOperationException("Catalog destination [$path] could not be replaced.");
                }

                @unlink($backup);

                return;
            }

            if (! @rename($temporary, $path)) {
                throw new LanguageOperationException("Catalog destination [$path] could not be written.");
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }
}
