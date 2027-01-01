<?php

namespace Tests\Support;

use RuntimeException;

final class LanguagePackFixture
{
    public static function tempDirectory(string $prefix = 'language-pack'): string
    {
        $directory = storage_path('framework/testing/'.$prefix.'-'.bin2hex(random_bytes(6)));
        mkdir($directory, 0777, true);

        return $directory;
    }

    /** @param array<string, string>|null $lines */
    public static function coreDirectory(?array $lines = null): string
    {
        $directory = self::tempDirectory('language-pack-core');
        $source = base_path('Modules/Core/Resources/lang/en.json');

        if ($lines === null) {
            copy($source, $directory.DIRECTORY_SEPARATOR.'en.json');
        } else {
            self::writeJson($directory.DIRECTORY_SEPARATOR.'en.json', $lines);
        }

        return $directory;
    }

    /** @param array<string, string>|null $lines */
    public static function templatesRoot(?array $lines = null): string
    {
        $root = self::tempDirectory('language-pack-templates');
        $lang = $root.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang';
        mkdir($lang, 0777, true);
        $source = base_path('Templates/Base/Resources/lang/en.json');

        if ($lines === null) {
            copy($source, $lang.DIRECTORY_SEPARATOR.'en.json');
        } else {
            self::writeJson($lang.DIRECTORY_SEPARATOR.'en.json', $lines);
        }

        return $root;
    }

    /** @param array<string, mixed> $overrides */
    public static function manifest(array $overrides = []): array
    {
        return array_replace_recursive([
            'schema_version' => 3,
            'locale' => 'es_ES',
            'url_prefix' => 'es-es',
            'is_url_general' => false,
            'name' => 'Spanish (Spain)',
            'native_name' => 'Español (España)',
            'text_direction' => 'ltr',
            'version' => self::currentSeries().'.0',
            'requires' => ['cms' => self::currentSeries()],
            'catalogs' => ['core' => true, 'base' => true],
        ], $overrides);
    }

    public static function currentSeries(): string
    {
        $version = trim((string) file_get_contents(base_path('VERSION')));

        return implode('.', array_slice(explode('.', $version), 0, 2));
    }

    /** @return array<string, string> */
    public static function coreLines(): array
    {
        $lines = self::readLines(base_path('Modules/Core/Resources/lang/en.json'));
        $lines['core::language.installed'] = 'Idioma :locale instalado.';

        return $lines;
    }

    /** @return array<string, string> */
    public static function baseLines(): array
    {
        $lines = self::readLines(base_path('Templates/Base/Resources/lang/en.json'));
        $translations = [
            'base::admin.login.title' => 'Acceso de administración',
            'base::page.home.under-construction.heading' => 'En construcción',
            'base::page.home.under-construction.message' => 'Este sitio se está preparando.',
            'base::navigation.menu.label' => 'Navegación',
        ];

        foreach ($translations as $key => $value) {
            if (! array_key_exists($key, $lines)) {
                throw new RuntimeException("Base UI key [$key] is missing from the fixture source.");
            }

            $lines[$key] = $value;
        }

        return $lines;
    }

    /** @return array<string, string> */
    public static function readLines(string $path): array
    {
        $lines = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        if (! is_array($lines) || array_is_list($lines)) {
            throw new RuntimeException("Catalog [$path] is not a JSON object.");
        }

        /** @var array<string, string> $lines */
        return $lines;
    }

    /**
     * @param  array<string, mixed>|null  $manifest
     * @param  array<string, string>|null  $coreLines
     * @param  array<string, string>|null  $baseLines
     */
    public static function writePack(
        string $directory,
        ?array $manifest = null,
        ?array $coreLines = null,
        ?array $baseLines = null,
    ): string {
        $manifest ??= self::manifest();
        $locale = is_string($manifest['locale'] ?? null) ? $manifest['locale'] : 'es_ES';
        $coreLines ??= self::coreLines();
        $baseLines ??= self::baseLines();

        mkdir($directory.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'core', 0777, true);
        mkdir($directory.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'base', 0777, true);
        self::writeJson($directory.DIRECTORY_SEPARATOR.'manifest.json', $manifest);
        self::writeJson($directory.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'core'.DIRECTORY_SEPARATOR.$locale.'.json', $coreLines);
        self::writeJson($directory.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'base'.DIRECTORY_SEPARATOR.$locale.'.json', $baseLines);

        return $directory;
    }

    /** @param array<string, mixed> $data */
    public static function writeJson(string $path, array $data): void
    {
        file_put_contents(
            $path,
            json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n",
        );
    }

    public static function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }

        if (! is_dir($path)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $entry) {
            $entry->isLink() || ! $entry->isDir()
                ? @unlink($entry->getPathname())
                : @rmdir($entry->getPathname());
        }

        @rmdir($path);
    }
}
