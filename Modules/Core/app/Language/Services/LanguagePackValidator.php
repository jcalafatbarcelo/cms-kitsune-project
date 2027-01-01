<?php

namespace Modules\Core\Language\Services;

use App\Support\Version\CmsVersion;
use DirectoryIterator;
use JsonException;
use Modules\Core\Language\Data\LanguagePack;
use Modules\Core\Language\Exceptions\LanguageOperationException;
use Modules\Core\Localization\Exceptions\CatalogValidationException;
use Modules\Core\Localization\Services\UiCatalogRepository;
use Modules\Core\Template\Models\CmsTemplate;
use SplFileInfo;

class LanguagePackValidator
{
    private const MAX_MANIFEST_BYTES = 65_536;

    private const MAX_CATALOG_BYTES = 2 * 1024 * 1024;

    private const ALLOWED_DATA_EXTENSIONS = ['json', 'md', 'markdown', 'yml', 'yaml', 'txt'];

    private const ALLOWED_EXTENSIONLESS_FILES = [
        'LICENSE', 'LICENCE', 'COPYING', 'NOTICE', 'AUTHORS', 'CONTRIBUTORS',
        'CODEOWNERS', '.gitignore', '.gitattributes',
    ];

    public function __construct(
        private readonly CmsVersion $version,
        private readonly string $coreCatalogDirectory,
        private readonly string $templatesRoot,
    ) {}

    public function validate(string $path): LanguagePack
    {
        $root = $this->resolvePackRoot($path);
        $manifest = $this->readManifest($root);
        $locale = $manifest['locale'];

        $this->assertPackStructure($root, $locale);

        $coreBytes = $this->readFile(
            $root,
            'catalogs/core/'.$locale.'.json',
            self::MAX_CATALOG_BYTES,
            'The core UI catalog',
            '2 MiB',
        );
        $baseBytes = $this->readFile(
            $root,
            'catalogs/base/'.$locale.'.json',
            self::MAX_CATALOG_BYTES,
            'The Base UI catalog',
            '2 MiB',
        );

        $this->validateOwnerCatalog('core', $this->coreCatalogDirectory(), $locale, $coreBytes);
        $this->validateOwnerCatalog('base', $this->baseCatalogDirectory(), $locale, $baseBytes);

        return new LanguagePack(
            locale: $locale,
            urlPrefix: $manifest['url_prefix'],
            isUrlGeneral: $manifest['is_url_general'],
            name: $manifest['name'],
            nativeName: $manifest['native_name'],
            textDirection: $manifest['text_direction'],
            version: $manifest['version'],
            requiresCms: $manifest['requires']['cms'],
            coreCatalog: $coreBytes,
            baseCatalog: $baseBytes,
        );
    }

    public function coreCatalogDirectory(): string
    {
        return CatalogPathGuard::canonicalDirectory(
            $this->coreCatalogDirectory,
            'The core UI catalog directory',
        );
    }

    public function baseCatalogDirectory(): string
    {
        $template = CmsTemplate::query()->where('identifier', 'base')->first();

        if ($template === null) {
            throw new LanguageOperationException('The Base template is not registered.');
        }

        $root = CatalogPathGuard::canonicalDirectory($this->templatesRoot, 'The templates directory');
        $path = $root.DIRECTORY_SEPARATOR.$template->directory
            .DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang';
        $resolved = CatalogPathGuard::canonicalDirectory($path, 'The Base template language directory');

        if (! CatalogPathGuard::within($resolved, $root)) {
            throw new LanguageOperationException('The Base template language directory is unavailable or unsafe.');
        }

        return $resolved;
    }

    public function ownerEnglishCatalog(string $owner): string
    {
        if (! in_array($owner, ['core', 'base'], true)) {
            throw new LanguageOperationException("Unknown UI catalog owner [$owner].");
        }

        $root = $owner === 'core' ? $this->coreCatalogDirectory() : $this->baseCatalogDirectory();

        return $this->readFile(
            $root,
            'en.json',
            self::MAX_CATALOG_BYTES,
            "The UI catalog for owner [$owner]",
            '2 MiB',
        );
    }

    public function currentCmsSeries(): string
    {
        $current = $this->version->current();

        if ($current === CmsVersion::UNKNOWN) {
            throw new LanguageOperationException(
                'The CMS version in VERSION is missing or invalid; pack compatibility cannot be verified.',
            );
        }

        return implode('.', array_slice(explode('.', $current), 0, 2));
    }

    private function resolvePackRoot(string $path): string
    {
        $path = rtrim($path, '/\\');

        if ($path === '' || preg_match('/^[A-Za-z]:$/D', $path) === 1) {
            throw new LanguageOperationException('The language pack must be an accessible directory.');
        }

        try {
            CatalogPathGuard::assertCanonicalPathComponents($path, 'The language pack path');
        } catch (LanguageOperationException $exception) {
            throw new LanguageOperationException(
                'The language pack must be an accessible directory: '.$exception->getMessage(),
                previous: $exception,
            );
        }

        if (is_link($path) || ! is_dir($path)) {
            throw new LanguageOperationException('The language pack must be an accessible directory.');
        }

        $root = realpath($path);

        if ($root === false || ! CatalogPathGuard::samePath($root, CatalogPathGuard::absolutePath($path))) {
            throw new LanguageOperationException('The language pack directory could not be resolved.');
        }

        return $root;
    }

    /** @return array<string, mixed> */
    private function readManifest(string $root): array
    {
        $bytes = $this->readFile($root, 'manifest.json', self::MAX_MANIFEST_BYTES, 'The pack manifest', '64 KiB');

        try {
            $manifest = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new LanguageOperationException('The pack manifest is not valid UTF-8 JSON.', previous: $exception);
        }

        if (! is_array($manifest) || array_is_list($manifest)) {
            throw new LanguageOperationException('The pack manifest must be a JSON object.');
        }

        $expectedKeys = [
            'catalogs', 'is_url_general', 'locale', 'name', 'native_name',
            'requires', 'schema_version', 'text_direction', 'url_prefix', 'version',
        ];
        $actualKeys = array_keys($manifest);
        sort($actualKeys);

        if ($actualKeys !== $expectedKeys || ($manifest['schema_version'] ?? null) !== 3) {
            throw new LanguageOperationException('The pack manifest schema is not supported.');
        }

        if (! is_string($manifest['locale'])) {
            throw new LanguageOperationException('Manifest field [locale] is invalid.');
        }

        try {
            UiCatalogRepository::assertLocale($manifest['locale']);
        } catch (CatalogValidationException $exception) {
            throw new LanguageOperationException('Manifest field [locale] is invalid.', previous: $exception);
        }

        if ($manifest['locale'] === 'en') {
            throw new LanguageOperationException('The base locale [en] cannot be distributed, installed or updated by a language pack.');
        }

        if (! is_string($manifest['url_prefix'])
            || preg_match('/^[a-z]{2}(?:-[a-z]{2})?$/D', $manifest['url_prefix']) !== 1) {
            throw new LanguageOperationException('Manifest field [url_prefix] must be xx or xx-xx.');
        }

        if (! is_bool($manifest['is_url_general'])) {
            throw new LanguageOperationException('Manifest field [is_url_general] must be boolean.');
        }

        foreach (['name', 'native_name'] as $field) {
            if (! is_string($manifest[$field])
                || $manifest[$field] === ''
                || mb_strlen($manifest[$field], 'UTF-8') > 100
                || preg_match('/\p{Cc}/u', $manifest[$field]) === 1) {
                throw new LanguageOperationException("Manifest field [$field] is invalid.");
            }
        }

        if (! is_string($manifest['text_direction'])
            || ! in_array($manifest['text_direction'], ['ltr', 'rtl'], true)) {
            throw new LanguageOperationException('Manifest text_direction must be [ltr] or [rtl].');
        }

        if (! is_string($manifest['version'])
            || preg_match('/^(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)$/D', $manifest['version']) !== 1) {
            throw new LanguageOperationException('Manifest field [version] must be SemVer X.Y.Z.');
        }

        if (! is_array($manifest['requires'])
            || array_is_list($manifest['requires'])
            || array_keys($manifest['requires']) !== ['cms']
            || ! is_string($manifest['requires']['cms'])
            || preg_match('/^(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)$/D', $manifest['requires']['cms']) !== 1) {
            throw new LanguageOperationException('Manifest field [requires.cms] must be a CMS version series X.Y.');
        }

        if (! is_array($manifest['catalogs']) || array_is_list($manifest['catalogs'])) {
            throw new LanguageOperationException('Manifest field [catalogs] must declare core and base as true.');
        }

        $catalogs = $manifest['catalogs'];
        ksort($catalogs);

        if ($catalogs !== ['base' => true, 'core' => true]) {
            throw new LanguageOperationException('Manifest field [catalogs] must declare core and base as true.');
        }

        $currentSeries = $this->currentCmsSeries();

        if ($manifest['requires']['cms'] !== $currentSeries) {
            throw new LanguageOperationException(
                "Pack requires CMS [{$manifest['requires']['cms']}] but current CMS series is [$currentSeries].",
            );
        }

        $versionSeries = implode('.', array_slice(explode('.', $manifest['version']), 0, 2));

        if ($versionSeries !== $manifest['requires']['cms']) {
            throw new LanguageOperationException(
                "Pack version [{$manifest['version']}] must align with CMS series [{$manifest['requires']['cms']}].",
            );
        }

        return $manifest;
    }

    private function assertPackStructure(string $root, string $locale): void
    {
        $catalogs = $root.DIRECTORY_SEPARATOR.'catalogs';

        if (is_link($catalogs) || ! is_dir($catalogs)) {
            throw new LanguageOperationException('The pack must contain a safe [catalogs] directory.');
        }

        $catalogEntries = $this->directoryEntryNames($catalogs);
        sort($catalogEntries);

        if ($catalogEntries !== ['base', 'core']) {
            throw new LanguageOperationException('The pack [catalogs] directory must contain exactly [core] and [base].');
        }

        foreach (['core', 'base'] as $owner) {
            $label = $owner === 'core' ? 'core' : 'Base';
            $directory = $catalogs.DIRECTORY_SEPARATOR.$owner;

            if (is_link($directory) || ! is_dir($directory)) {
                throw new LanguageOperationException("The pack catalog directory [$label] is unavailable or unsafe.");
            }

            $entries = $this->directoryEntryNames($directory);

            if ($entries !== [$locale.'.json']) {
                throw new LanguageOperationException(
                    "The pack catalog directory [$label] must contain exactly [$locale.json].",
                );
            }
        }

        $this->assertNoUnsafeEntries($root, $root, '');
    }

    /** @return list<string> */
    private function directoryEntryNames(string $directory): array
    {
        $names = [];

        foreach (new DirectoryIterator($directory) as $entry) {
            if ($entry->isDot()) {
                continue;
            }

            $names[] = $entry->getFilename();
        }

        return $names;
    }

    private function assertNoUnsafeEntries(string $directory, string $root, string $relativePath): void
    {
        foreach (new DirectoryIterator($directory) as $entry) {
            if ($entry->isDot()) {
                continue;
            }

            $path = $entry->getPathname();
            $name = $entry->getFilename();
            $relative = $relativePath === '' ? $name : $relativePath.'/'.$name;

            if (strtolower($name) === '.git') {
                throw new LanguageOperationException("The pack cannot contain Git metadata [.git] at [$relative].");
            }

            if (is_link($path)) {
                throw new LanguageOperationException("The pack contains a symbolic link at [$relative].");
            }

            if ($entry->isDir()) {
                $resolved = realpath($path);

                if ($resolved === false || ! $this->isWithin($resolved, $root)) {
                    throw new LanguageOperationException('The pack contains a path outside its root.');
                }

                $this->assertNoUnsafeEntries($path, $root, $relative);

                continue;
            }

            if (! $entry->isFile()) {
                throw new LanguageOperationException('The pack contains an unsupported filesystem entry.');
            }

            $this->assertDataOnlyFile($entry, $root, $relative);
        }
    }

    private function assertDataOnlyFile(SplFileInfo $entry, string $root, string $relativePath): void
    {
        $name = $entry->getFilename();
        $extension = strtolower($entry->getExtension());
        $resolved = $entry->getRealPath();

        if (! $this->isAllowedPackFile($name, $extension)) {
            throw new LanguageOperationException(
                "The pack cannot contain executable or unsupported files [$relativePath].",
            );
        }

        if (DIRECTORY_SEPARATOR !== '\\' && ($entry->getPerms() & 0o111) !== 0) {
            throw new LanguageOperationException(
                "The pack cannot contain executable files [$relativePath].",
            );
        }

        if ($resolved === false || ! $this->isWithin($resolved, $root)) {
            throw new LanguageOperationException('The pack contains a path outside its root.');
        }
    }

    private function isAllowedPackFile(string $name, string $extension): bool
    {
        if (in_array($name, self::ALLOWED_EXTENSIONLESS_FILES, true)) {
            return true;
        }

        return $extension !== '' && in_array($extension, self::ALLOWED_DATA_EXTENSIONS, true);
    }

    private function validateOwnerCatalog(string $owner, string $directory, string $locale, string $bytes): void
    {
        try {
            (new UiCatalogRepository($directory, $owner))->validateCatalogBytes($locale, $bytes);
        } catch (CatalogValidationException $exception) {
            throw new CatalogValidationException(
                "The $owner UI catalog for locale [$locale] is invalid: ".$exception->getMessage(),
                previous: $exception,
            );
        }
    }

    private function readFile(
        string $root,
        string $relativePath,
        int $maxBytes,
        string $description,
        string $limitLabel,
    ): string {
        $current = $root;

        foreach (explode('/', $relativePath) as $component) {
            if ($component === '' || $component === '.' || $component === '..') {
                throw new LanguageOperationException("$description [$relativePath] is unsafe.");
            }

            $current .= DIRECTORY_SEPARATOR.$component;

            if (is_link($current)) {
                throw new LanguageOperationException("$description [$relativePath] contains a symbolic link.");
            }
        }

        $resolved = realpath($current);

        if ($resolved === false || ! is_file($resolved) || ! $this->isWithin($resolved, $root)) {
            throw new LanguageOperationException("$description [$relativePath] is missing or not a regular file.");
        }

        $bytes = file_get_contents($resolved, false, null, 0, $maxBytes + 1);

        if ($bytes === false || strlen($bytes) > $maxBytes) {
            throw new LanguageOperationException("$description [$relativePath] could not be read or exceeds $limitLabel.");
        }

        return $bytes;
    }

    private function isWithin(string $path, string $root): bool
    {
        $prefix = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        return DIRECTORY_SEPARATOR === '\\'
            ? str_starts_with(strtolower($path), strtolower($prefix))
            : str_starts_with($path, $prefix);
    }
}
