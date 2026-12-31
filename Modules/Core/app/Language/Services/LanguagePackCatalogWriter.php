<?php

namespace Modules\Core\Language\Services;

use Modules\Core\Language\Exceptions\LanguageOperationException;
use Throwable;

class LanguagePackCatalogWriter
{
    /** @param list<string>|null $allowedDirectories */
    public function __construct(private readonly ?array $allowedDirectories = null) {}

    /** @param array<string, string> $files path => contents */
    public function write(array $files, ?array $allowedDirectories = null): void
    {
        $allowedDirectories ??= $this->allowedDirectories;
        $this->assertAllowlistIsUsable($allowedDirectories);

        if ($files === []) {
            return;
        }

        $allowed = $this->resolveAllowedDirectories($allowedDirectories, array_keys($files));
        $previous = $this->capture(array_keys($files), $allowed);

        try {
            foreach ($files as $path => $contents) {
                $this->writeFile($path, $contents, $allowed);
            }
        } catch (Throwable $exception) {
            $this->restore($previous, $allowed);

            throw new LanguageOperationException(
                'Could not write language pack catalogs: '.$exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /**
     * @param  list<string>  $paths
     * @param  list<string>|null  $allowedDirectories
     * @return array<string, string|null>
     */
    public function capture(array $paths, ?array $allowedDirectories = null): array
    {
        $allowedDirectories ??= $this->allowedDirectories;
        $this->assertAllowlistIsUsable($allowedDirectories);

        if ($paths === []) {
            return [];
        }

        $allowed = $this->resolveAllowedDirectories($allowedDirectories, $paths);
        $previous = [];

        foreach ($paths as $path) {
            $this->assertSafeDestination($path, $allowed);

            if (! file_exists($path)) {
                $previous[$path] = null;

                continue;
            }

            $contents = @file_get_contents($path);

            if ($contents === false) {
                throw new LanguageOperationException("Catalog destination [$path] could not be read.");
            }

            $previous[$path] = $contents;
        }

        return $previous;
    }

    /**
     * @param  array<string, string|null>  $previous
     * @param  list<string>|null  $allowedDirectories
     */
    public function restore(array $previous, ?array $allowedDirectories = null): void
    {
        $allowedDirectories ??= $this->allowedDirectories;
        $this->assertAllowlistIsUsable($allowedDirectories);

        if ($previous === []) {
            return;
        }

        $allowed = $this->resolveAllowedDirectories($allowedDirectories, array_keys($previous));

        foreach ($previous as $path => $contents) {
            $this->assertSafeDestination($path, $allowed);

            if ($contents === null) {
                if (is_file($path)) {
                    @unlink($path);
                }

                continue;
            }

            $this->writeFile($path, $contents, $allowed);
        }
    }

    /** @param list<string>|null $allowedDirectories */
    protected function writeFile(string $path, string $contents, ?array $allowedDirectories = null): void
    {
        $allowedDirectories ??= $this->allowedDirectories;
        $allowed = $this->resolveAllowedDirectories($allowedDirectories, [$path]);
        $this->assertSafeDestination($path, $allowed);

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

    /** @param list<string>|null $allowedDirectories */
    private function assertAllowlistIsUsable(?array $allowedDirectories): void
    {
        if ($allowedDirectories === []) {
            throw new LanguageOperationException('No allowed catalog directory is configured.');
        }
    }

    /**
     * @param  list<string>|null  $allowedDirectories
     * @param  list<string>  $paths
     * @return list<string>
     */
    private function resolveAllowedDirectories(?array $allowedDirectories, array $paths): array
    {
        if ($allowedDirectories === null) {
            $allowedDirectories = [];

            foreach ($paths as $path) {
                $allowedDirectories[] = dirname($path);
            }
        }

        $resolved = [];

        foreach ($allowedDirectories as $directory) {
            if (! is_string($directory) || $directory === '') {
                throw new LanguageOperationException('An allowed catalog directory is invalid.');
            }

            $canonical = CatalogPathGuard::canonicalDirectory($directory, 'Allowed catalog directory');

            if (! in_array($canonical, $resolved, true)) {
                $resolved[] = $canonical;
            }
        }

        if ($resolved === []) {
            throw new LanguageOperationException('No allowed catalog directory is configured.');
        }

        return $resolved;
    }

    /** @param list<string> $allowedDirectories */
    private function assertSafeDestination(string $path, array $allowedDirectories): void
    {
        $filename = basename($path);

        if ($filename === '' || $filename === '.' || $filename === '..'
            || str_contains($filename, '/') || str_contains($filename, '\\')) {
            throw new LanguageOperationException("Catalog destination [$path] is invalid.");
        }

        $parent = CatalogPathGuard::canonicalDirectory(dirname($path), 'Catalog directory');
        $permitted = false;

        foreach ($allowedDirectories as $allowedDirectory) {
            if (CatalogPathGuard::within($parent, $allowedDirectory)) {
                $permitted = true;

                break;
            }
        }

        if (! $permitted) {
            throw new LanguageOperationException("Catalog destination [$path] is outside its allowed directory.");
        }

        if (is_link($path)) {
            throw new LanguageOperationException("Catalog destination [$path] is a symbolic link.");
        }

        if (! file_exists($path)) {
            return;
        }

        if (! is_file($path)) {
            throw new LanguageOperationException("Catalog destination [$path] is not a regular file.");
        }

        $resolved = realpath($path);

        if ($resolved === false || ! CatalogPathGuard::samePath(dirname($resolved), $parent)) {
            throw new LanguageOperationException("Catalog destination [$path] is outside its allowed directory.");
        }
    }
}
