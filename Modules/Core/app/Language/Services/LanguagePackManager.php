<?php

namespace Modules\Core\Language\Services;

use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use Modules\Core\Language\Data\LanguagePack;
use Modules\Core\Language\Events\LanguageInstalled;
use Modules\Core\Language\Exceptions\LanguageOperationException;
use Modules\Core\Language\Models\Language;
use Modules\Core\Language\Models\LanguageSetting;
use Modules\Core\Localization\Exceptions\CatalogValidationException;
use Modules\Core\Localization\Services\UiCatalogRepository;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

class LanguagePackManager
{
    private const SCAFFOLD_VERSION = '0.1.0';

    private readonly LanguagePackLock $lock;

    public function __construct(
        private readonly LanguagePackValidator $validator,
        private readonly LanguagePackCatalogWriter $writer,
        ?LanguagePackLock $lock = null,
    ) {
        $this->lock = $lock ?? new LanguagePackLock(storage_path('framework/cache/language-pack.lock'));
    }

    public function validate(string $path): LanguagePack
    {
        return $this->validator->validate($path);
    }

    public function scaffold(
        string $locale,
        string $directory,
        string $urlPrefix,
        string $name,
        string $nativeName,
        string $textDirection = 'ltr',
    ): LanguagePack {
        try {
            UiCatalogRepository::assertLocale($locale);
        } catch (CatalogValidationException $exception) {
            throw new LanguageOperationException('The locale is not a valid CMS locale.', previous: $exception);
        }

        if ($locale === 'en') {
            throw new LanguageOperationException('The base locale [en] cannot be scaffolded by a language pack.');
        }

        $manifest = [
            'schema_version' => 3,
            'locale' => $locale,
            'url_prefix' => $urlPrefix,
            'is_url_general' => false,
            'name' => $name,
            'native_name' => $nativeName,
            'text_direction' => $textDirection,
            'version' => self::SCAFFOLD_VERSION,
            'requires' => ['cms' => $this->validator->currentCmsSeries()],
            'catalogs' => ['core' => true, 'base' => true],
        ];

        $destination = $this->normalizeScaffoldDestination($directory);
        CatalogPathGuard::assertCanonicalPathComponents($destination, 'The scaffold destination directory');

        if (is_link($destination)) {
            throw new LanguageOperationException("Destination [$directory] cannot be a symbolic link.");
        }

        $destinationExisted = file_exists($destination);

        if ($destinationExisted) {
            if (! is_dir($destination)) {
                throw new LanguageOperationException("Destination [$directory] exists and is not a directory.");
            }

            if ((new FilesystemIterator($destination))->valid()) {
                throw new LanguageOperationException("Destination directory [$directory] is not empty.");
            }
        }

        $coreCatalog = $this->validator->ownerEnglishCatalog('core');
        $baseCatalog = $this->validator->ownerEnglishCatalog('base');

        $parentPath = dirname($destination);

        if ($parentPath === '.') {
            $parentPath = (string) getcwd();
        }

        $createdDirectories = $this->ensureDirectoryTree($parentPath);
        $parent = CatalogPathGuard::canonicalDirectory($parentPath, 'The scaffold destination parent directory');
        $destination = $parent.DIRECTORY_SEPARATOR.basename($destination);
        $staging = $parent.DIRECTORY_SEPARATOR.'.language-pack-'.bin2hex(random_bytes(8));
        $removedEmptyDestination = false;

        try {
            if (! @mkdir($staging)) {
                throw new LanguageOperationException("Could not create the staging directory for [$directory].");
            }

            $this->writeFile(
                $staging.DIRECTORY_SEPARATOR.'manifest.json',
                json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n",
            );

            foreach (['core' => $coreCatalog, 'base' => $baseCatalog] as $owner => $contents) {
                $ownerDirectory = $staging.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.$owner;

                if (! @mkdir($ownerDirectory, 0777, true)) {
                    throw new LanguageOperationException("Could not create the scaffold catalog directory [$owner].");
                }

                $this->writeFile($ownerDirectory.DIRECTORY_SEPARATOR.$locale.'.json', $contents);
            }

            $pack = $this->validator->validate($staging);

            if ($destinationExisted) {
                if (! @rmdir($destination)) {
                    throw new LanguageOperationException("Destination directory [$directory] could not be prepared.");
                }

                $removedEmptyDestination = true;
            }

            if (! @rename($staging, $destination)) {
                throw new LanguageOperationException("Could not move the scaffolded pack to [$directory].");
            }

            $staging = null;

            return $pack;
        } catch (Throwable $exception) {
            if ($staging !== null && is_dir($staging)) {
                $this->removeTree($staging);
            }

            if ($removedEmptyDestination && ! file_exists($destination)) {
                @mkdir($destination);
            }

            $this->removeCreatedDirectories($createdDirectories);

            if ($exception instanceof LanguageOperationException || $exception instanceof CatalogValidationException) {
                throw $exception;
            }

            throw new LanguageOperationException(
                'Language pack scaffold failed: '.$exception->getMessage(),
                previous: $exception,
            );
        }
    }

    public function install(string $path): Language
    {
        $pack = $this->validator->validate($path);

        try {
            return $this->lock->exclusive(function () use ($pack) {
                [$files, $allowedDirectories] = $this->catalogPlan($pack);
                $previous = $this->writer->capture(array_keys($files), $allowedDirectories);
                $written = false;

                try {
                    return $this->transaction(function () use ($pack, $files, $allowedDirectories, &$written) {
                        LanguageSetting::query()->lockForUpdate()->findOrFail(1);

                        if (Language::query()->where('locale', $pack->locale)->exists()) {
                            throw new LanguageOperationException("Language [{$pack->locale}] is already installed.");
                        }

                        if (Language::query()->where('url_prefix', $pack->urlPrefix)->exists()) {
                            throw new LanguageOperationException("URL prefix [{$pack->urlPrefix}] is already installed.");
                        }

                        $this->writer->write($files, $allowedDirectories);
                        $written = true;

                        $language = Language::query()->create([
                            'locale' => $pack->locale,
                            'url_prefix' => $pack->urlPrefix,
                            'name' => $pack->name,
                            'native_name' => $pack->nativeName,
                            'text_direction' => $pack->textDirection,
                            'is_active' => false,
                            'is_url_general' => $pack->isUrlGeneral,
                            'installed_at' => now(),
                        ]);

                        LanguageInstalled::dispatch($language);

                        return $language;
                    });
                } catch (Throwable $exception) {
                    if ($written) {
                        try {
                            $this->writer->restore($previous, $allowedDirectories);
                        } catch (Throwable $restoreError) {
                            throw new LanguageOperationException(
                                'Language pack installation failed and catalog rollback could not be completed: '.$restoreError->getMessage(),
                                previous: $exception,
                            );
                        }
                    }

                    if ($exception instanceof LanguageOperationException || $exception instanceof CatalogValidationException) {
                        throw $exception;
                    }

                    throw new LanguageOperationException(
                        'Language pack installation failed: '.$exception->getMessage(),
                        previous: $exception,
                    );
                }
            });
        } catch (LanguageOperationException|CatalogValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new LanguageOperationException(
                'Language pack installation failed: '.$exception->getMessage(),
                previous: $exception,
            );
        }
    }

    protected function transaction(callable $callback): mixed
    {
        return DB::transaction($callback, attempts: 5);
    }

    public function update(string $path): Language
    {
        $pack = $this->validator->validate($path);

        try {
            return $this->lock->exclusive(function () use ($pack) {
                $language = Language::query()->where('locale', $pack->locale)->first();

                if ($language === null) {
                    throw new LanguageOperationException("Language [{$pack->locale}] is not installed.");
                }

                $registered = [
                    'locale' => $language->locale,
                    'url_prefix' => $language->url_prefix,
                    'is_url_general' => $language->is_url_general,
                    'name' => $language->name,
                    'native_name' => $language->native_name,
                    'text_direction' => $language->text_direction,
                ];
                $provided = [
                    'locale' => $pack->locale,
                    'url_prefix' => $pack->urlPrefix,
                    'is_url_general' => $pack->isUrlGeneral,
                    'name' => $pack->name,
                    'native_name' => $pack->nativeName,
                    'text_direction' => $pack->textDirection,
                ];
                $mismatches = [];

                foreach ($registered as $field => $value) {
                    if ($provided[$field] !== $value) {
                        $mismatches[] = $field;
                    }
                }

                if ($mismatches !== []) {
                    throw new LanguageOperationException(
                        'Language pack metadata does not match the installed language for fields ['.implode(', ', $mismatches).'].',
                    );
                }

                [$files, $allowedDirectories] = $this->catalogPlan($pack);

                try {
                    $this->writer->write($files, $allowedDirectories);
                } catch (LanguageOperationException|CatalogValidationException $exception) {
                    throw $exception;
                } catch (Throwable $exception) {
                    throw new LanguageOperationException(
                        'Language pack update failed: '.$exception->getMessage(),
                        previous: $exception,
                    );
                }

                return $language;
            });
        } catch (LanguageOperationException|CatalogValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new LanguageOperationException(
                'Language pack update failed: '.$exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /** @return array{array<string, string>, list<string>} */
    private function catalogPlan(LanguagePack $pack): array
    {
        $coreDirectory = $this->validator->coreCatalogDirectory();
        $baseDirectory = $this->validator->baseCatalogDirectory();

        return [
            [
                $coreDirectory.DIRECTORY_SEPARATOR.$pack->locale.'.json' => $pack->coreCatalog,
                $baseDirectory.DIRECTORY_SEPARATOR.$pack->locale.'.json' => $pack->baseCatalog,
            ],
            [$coreDirectory, $baseDirectory],
        ];
    }

    private function normalizeScaffoldDestination(string $directory): string
    {
        $path = $directory;

        while (true) {
            $path = rtrim($path, '/\\');

            if ($path === '' || $path === '.') {
                break;
            }

            if (preg_match('#[/\\\\]\.$#', $path) === 1) {
                $path = substr($path, 0, -2);

                continue;
            }

            break;
        }

        if ($path === '' || preg_match('/^[A-Za-z]:$/D', $path) === 1
            || preg_match('#(?:^|[/\\\\])\.{1,2}(?:[/\\\\]|$)#', $path) === 1) {
            throw new LanguageOperationException('The scaffold destination directory is invalid or ambiguous.');
        }

        return $path;
    }

    /** @return list<string> */
    private function ensureDirectoryTree(string $directory): array
    {
        $missing = [];
        $cursor = $directory;

        while (! file_exists($cursor)) {
            if (is_link($cursor)) {
                throw new LanguageOperationException("Directory [$directory] contains a symbolic link.");
            }

            $missing[] = $cursor;
            $parent = dirname($cursor);

            if ($parent === $cursor) {
                break;
            }

            $cursor = $parent;
        }

        if (is_link($cursor) || ! is_dir($cursor)) {
            throw new LanguageOperationException("Directory [$directory] is unavailable or unsafe.");
        }

        $created = [];

        foreach (array_reverse($missing) as $path) {
            if (! @mkdir($path)) {
                throw new LanguageOperationException("Directory [$path] could not be created.");
            }

            $created[] = $path;
        }

        return $created;
    }

    /** @param list<string> $directories */
    private function removeCreatedDirectories(array $directories): void
    {
        foreach (array_reverse($directories) as $directory) {
            if (is_dir($directory) && ! is_link($directory)) {
                @rmdir($directory);
            }
        }
    }

    private function writeFile(string $path, string $contents): void
    {
        if (@file_put_contents($path, $contents, LOCK_EX) !== strlen($contents)) {
            throw new LanguageOperationException("File [$path] could not be written.");
        }
    }

    private function removeTree(string $path): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $entry) {
            $entry->isLink() || ! $entry->isDir()
                ? @unlink($entry->getPathname())
                : @rmdir($entry->getPathname());
        }

        @rmdir($path);
    }
}
