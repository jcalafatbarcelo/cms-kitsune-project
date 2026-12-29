<?php

namespace App\Support\Version;

class CmsVersion
{
    public const UNKNOWN = 'unknown';

    private const SEMVER_PATTERN = '/^(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)$/D';

    public function __construct(private readonly ?string $path = null) {}

    public function current(): string
    {
        $path = $this->path ?? base_path('VERSION');

        if (! is_file($path) || ! is_readable($path)) {
            return self::UNKNOWN;
        }

        $contents = @file_get_contents($path);

        if ($contents === false) {
            return self::UNKNOWN;
        }

        $version = trim($contents);

        return preg_match(self::SEMVER_PATTERN, $version) === 1 ? $version : self::UNKNOWN;
    }
}
