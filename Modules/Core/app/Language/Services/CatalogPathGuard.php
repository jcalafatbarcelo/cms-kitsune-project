<?php

namespace Modules\Core\Language\Services;

use Modules\Core\Language\Exceptions\LanguageOperationException;

final class CatalogPathGuard
{
    public static function canonicalDirectory(string $directory, string $label = 'Catalog directory'): string
    {
        $normalized = rtrim($directory, '/\\');

        if ($normalized === '' || preg_match('/^[A-Za-z]:$/D', $normalized) === 1) {
            throw new LanguageOperationException("$label is unavailable or unsafe.");
        }

        $absolute = self::absolutePath($normalized);
        self::walkComponents($absolute, true, $label);
        $resolved = realpath($normalized);

        if ($resolved === false || ! is_dir($resolved) || ! self::samePath($resolved, $absolute)) {
            throw new LanguageOperationException("$label is unavailable or unsafe.");
        }

        return $resolved;
    }

    public static function assertCanonicalPathComponents(string $path, string $label = 'Path'): void
    {
        if (rtrim($path, '/\\') === '') {
            throw new LanguageOperationException("$label is unavailable or unsafe.");
        }

        self::walkComponents(self::absolutePath($path), true, $label);
    }

    public static function assertNoSymlinkComponents(string $path, string $label = 'Path'): void
    {
        if (rtrim($path, '/\\') === '') {
            throw new LanguageOperationException("$label is unavailable or unsafe.");
        }

        self::walkComponents(self::absolutePath($path), false, $label);
    }

    public static function within(string $path, string $root): bool
    {
        $path = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
        $root = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $root), DIRECTORY_SEPARATOR);

        if (self::samePath($path, $root)) {
            return true;
        }

        $prefix = $root.DIRECTORY_SEPARATOR;

        return DIRECTORY_SEPARATOR === '\\'
            ? str_starts_with(strtolower($path), strtolower($prefix))
            : str_starts_with($path, $prefix);
    }

    public static function samePath(string $first, string $second): bool
    {
        $first = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $first), DIRECTORY_SEPARATOR);
        $second = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $second), DIRECTORY_SEPARATOR);

        return DIRECTORY_SEPARATOR === '\\'
            ? strcasecmp($first, $second) === 0
            : $first === $second;
    }

    public static function absolutePath(string $path): string
    {
        $path = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);

        if (preg_match('/^[A-Za-z]:/', $path) === 1 || str_starts_with($path, DIRECTORY_SEPARATOR)) {
            return $path;
        }

        return rtrim((string) getcwd(), '/\\').DIRECTORY_SEPARATOR.$path;
    }

    private static function walkComponents(string $absolute, bool $strict, string $label): void
    {
        $path = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $absolute);
        $prefix = '';

        if (preg_match('/^[A-Za-z]:/', $path) === 1) {
            $prefix = substr($path, 0, 2);
            $path = substr($path, 2);
        } elseif (str_starts_with($path, DIRECTORY_SEPARATOR)) {
            $prefix = DIRECTORY_SEPARATOR;
            $path = ltrim($path, DIRECTORY_SEPARATOR);
        }

        $stack = [];

        foreach (explode(DIRECTORY_SEPARATOR, $path) as $component) {
            if ($component === '') {
                continue;
            }

            if ($component === '.' || $component === '..') {
                if ($strict) {
                    throw new LanguageOperationException("$label contains an unsafe path component.");
                }

                if ($component === '.' || $stack === []) {
                    continue;
                }

                array_pop($stack);

                continue;
            }

            $stack[] = $component;
            $current = self::buildPath($prefix, $stack);

            if (is_link($current)) {
                throw new LanguageOperationException("$label contains a symbolic link in its path.");
            }
        }
    }

    /** @param list<string> $components */
    private static function buildPath(string $prefix, array $components): string
    {
        $path = implode(DIRECTORY_SEPARATOR, $components);

        if ($prefix === '') {
            return $path;
        }

        if (str_ends_with($prefix, DIRECTORY_SEPARATOR)) {
            return $prefix.$path;
        }

        return $prefix.DIRECTORY_SEPARATOR.$path;
    }
}
