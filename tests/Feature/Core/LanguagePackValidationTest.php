<?php

use App\Support\Version\CmsVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Core\Language\Exceptions\LanguageOperationException;
use Modules\Core\Language\Services\LanguagePackCatalogWriter;
use Modules\Core\Language\Services\LanguagePackManager;
use Modules\Core\Language\Services\LanguagePackValidator;
use Modules\Core\Localization\Exceptions\CatalogValidationException;
use Tests\Support\LanguagePackFixture;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->coreDirectory = LanguagePackFixture::coreDirectory();
    $this->templatesRoot = LanguagePackFixture::templatesRoot();
    $this->validator = new LanguagePackValidator(
        new CmsVersion(base_path('VERSION')),
        $this->coreDirectory,
        $this->templatesRoot,
    );
    $this->packs = new LanguagePackManager($this->validator, new LanguagePackCatalogWriter);
    $this->app->instance(LanguagePackManager::class, $this->packs);
    $this->cleanup = [$this->coreDirectory, $this->templatesRoot];
});

afterEach(function () {
    foreach ($this->cleanup as $directory) {
        LanguagePackFixture::remove($directory);
    }
});

test('a valid v3 pack exposes its metadata and validated catalogs', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-valid');
    $this->cleanup[] = $root;
    $directory = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'pack');
    $pack = $this->packs->validate($directory);

    expect($pack->locale)->toBe('es_ES')
        ->and($pack->urlPrefix)->toBe('es-es')
        ->and($pack->isUrlGeneral)->toBeFalse()
        ->and($pack->name)->toBe('Spanish (Spain)')
        ->and($pack->nativeName)->toBe('Español (España)')
        ->and($pack->textDirection)->toBe('ltr')
        ->and($pack->version)->toBe(LanguagePackFixture::currentSeries().'.0')
        ->and($pack->requiresCms)->toBe(LanguagePackFixture::currentSeries())
        ->and(json_decode($pack->coreCatalog, true, flags: JSON_THROW_ON_ERROR))
        ->toBe(LanguagePackFixture::coreLines())
        ->and(json_decode($pack->baseCatalog, true, flags: JSON_THROW_ON_ERROR))
        ->toBe(LanguagePackFixture::baseLines());

    $reordered = LanguagePackFixture::writePack(
        $root.DIRECTORY_SEPARATOR.'reordered',
        [...LanguagePackFixture::manifest(), 'catalogs' => ['base' => true, 'core' => true]],
    );
    expect($this->validator->validate($reordered)->locale)->toBe('es_ES');
});

test('invalid manifest contracts are rejected', function (Closure $mutate, string $expected) {
    $root = LanguagePackFixture::tempDirectory('language-pack-manifest');
    $this->cleanup[] = $root;
    $manifest = $mutate(LanguagePackFixture::manifest());
    $directory = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'pack', $manifest);

    expect(fn () => $this->validator->validate($directory))
        ->toThrow(LanguageOperationException::class, $expected);
})->with([
    'schema 2' => [fn (array $m) => [...$m, 'schema_version' => 2], 'schema is not supported'],
    'schema 4' => [fn (array $m) => [...$m, 'schema_version' => 4], 'schema is not supported'],
    'unknown key' => [fn (array $m) => [...$m, 'extra' => true], 'schema is not supported'],
    'missing key' => [function (array $m): array {
        unset($m['version']);

        return $m;
    }, 'schema is not supported'],
    'catalogs missing base' => [fn (array $m) => [...$m, 'catalogs' => ['core' => true]], 'catalogs'],
    'catalogs core false' => [fn (array $m) => [...$m, 'catalogs' => ['core' => false, 'base' => true]], 'catalogs'],
    'catalogs extra' => [fn (array $m) => [...$m, 'catalogs' => ['core' => true, 'base' => true, 'extra' => true]], 'catalogs'],
    'requires extra key' => [fn (array $m) => [...$m, 'requires' => ['cms' => LanguagePackFixture::currentSeries(), 'php' => '8.4']], 'requires.cms'],
    'requires missing cms' => [fn (array $m) => [...$m, 'requires' => []], 'requires.cms'],
    'locale invalid' => [fn (array $m) => [...$m, 'locale' => '../es'], 'locale'],
    'locale non-string' => [fn (array $m) => [...$m, 'locale' => 123], 'locale'],
    'url prefix invalid' => [fn (array $m) => [...$m, 'url_prefix' => 'spanish'], 'url_prefix'],
    'url general non-bool' => [fn (array $m) => [...$m, 'is_url_general' => 'no'], 'is_url_general'],
    'empty name' => [fn (array $m) => [...$m, 'name' => ''], 'name'],
    'too long name' => [fn (array $m) => [...$m, 'name' => str_repeat('a', 101)], 'name'],
    'name control char' => [fn (array $m) => [...$m, 'name' => "Spain\e"], 'name'],
    'native name control char' => [fn (array $m) => [...$m, 'native_name' => "Español\n"], 'native_name'],
    'text direction invalid' => [fn (array $m) => [...$m, 'text_direction' => 'up'], 'text_direction'],
    'version prefix' => [fn (array $m) => [...$m, 'version' => 'v1.0.0'], 'version'],
    'version two parts' => [fn (array $m) => [...$m, 'version' => '1.0'], 'version'],
    'version leading zero' => [fn (array $m) => [...$m, 'version' => '01.0.0'], 'version'],
    'version prerelease' => [fn (array $m) => [...$m, 'version' => '1.0.0-beta'], 'version'],
    'version non-string' => [fn (array $m) => [...$m, 'version' => 100], 'version'],
    'requires cms three parts' => [fn (array $m) => [...$m, 'requires' => ['cms' => '0.1.0']], 'requires.cms'],
    'requires cms malformed' => [fn (array $m) => [...$m, 'requires' => ['cms' => 'v0.1']], 'requires.cms'],
    'requires cms incompatible' => [fn (array $m) => [...$m, 'requires' => ['cms' => '9.9']], 'current CMS series'],
    'version not aligned with cms series' => [fn (array $m) => [...$m, 'version' => '9.9.0'], 'align with CMS series'],
]);

test('an unknown VERSION rejects pack validation with an actionable message', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-version');
    $this->cleanup[] = $root;
    $directory = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'pack');
    $validator = new LanguagePackValidator(
        new CmsVersion($root.DIRECTORY_SEPARATOR.'missing-version'),
        $this->coreDirectory,
        $this->templatesRoot,
    );

    expect(fn () => $validator->validate($directory))
        ->toThrow(LanguageOperationException::class, 'VERSION');
});

test('pack directory structure, unsafe files and catalogs are rejected with owner and key context', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-structure');
    $this->cleanup[] = $root;

    expect(fn () => $this->validator->validate($root.DIRECTORY_SEPARATOR.'missing'))
        ->toThrow(LanguageOperationException::class, 'directory');
    $file = $root.DIRECTORY_SEPARATOR.'file';
    file_put_contents($file, 'x');
    expect(fn () => $this->validator->validate($file))
        ->toThrow(LanguageOperationException::class, 'directory');

    $missingManifest = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'missing-manifest');
    unlink($missingManifest.DIRECTORY_SEPARATOR.'manifest.json');
    expect(fn () => $this->validator->validate($missingManifest))
        ->toThrow(LanguageOperationException::class, 'manifest.json');

    $invalidJson = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'invalid-json');
    file_put_contents($invalidJson.DIRECTORY_SEPARATOR.'manifest.json', '{');
    expect(fn () => $this->validator->validate($invalidJson))
        ->toThrow(LanguageOperationException::class, 'JSON');

    $largeManifest = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'large-manifest');
    file_put_contents($largeManifest.DIRECTORY_SEPARATOR.'manifest.json', str_repeat('x', 65_537));
    expect(fn () => $this->validator->validate($largeManifest))
        ->toThrow(LanguageOperationException::class, '64 KiB');

    $missingCore = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'missing-core');
    unlink($missingCore.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'core'.DIRECTORY_SEPARATOR.'es_ES.json');
    expect(fn () => $this->validator->validate($missingCore))
        ->toThrow(LanguageOperationException::class, 'core');

    $missingBase = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'missing-base');
    unlink($missingBase.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'base'.DIRECTORY_SEPARATOR.'es_ES.json');
    expect(fn () => $this->validator->validate($missingBase))
        ->toThrow(LanguageOperationException::class, 'Base');

    $largeCatalog = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'large-catalog');
    file_put_contents(
        $largeCatalog.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'core'.DIRECTORY_SEPARATOR.'es_ES.json',
        str_repeat('x', 2 * 1024 * 1024 + 1),
    );
    expect(fn () => $this->validator->validate($largeCatalog))
        ->toThrow(LanguageOperationException::class, '2 MiB');

    $extraCatalogFile = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'extra-catalog');
    file_put_contents(
        $extraCatalogFile.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'core'.DIRECTORY_SEPARATOR.'other.json',
        '{}',
    );
    expect(fn () => $this->validator->validate($extraCatalogFile))
        ->toThrow(LanguageOperationException::class, 'core');

    $executable = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'executable');
    file_put_contents($executable.DIRECTORY_SEPARATOR.'script.php', '<?php echo 1;');
    expect(fn () => $this->validator->validate($executable))
        ->toThrow(LanguageOperationException::class, 'script.php');

    $nestedExecutable = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'nested-executable');
    mkdir($nestedExecutable.DIRECTORY_SEPARATOR.'docs');
    file_put_contents($nestedExecutable.DIRECTORY_SEPARATOR.'docs'.DIRECTORY_SEPARATOR.'run.php', '<?php echo 1;');
    expect(fn () => $this->validator->validate($nestedExecutable))
        ->toThrow(LanguageOperationException::class, 'run.php');

    $cgi = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'cgi');
    file_put_contents($cgi.DIRECTORY_SEPARATOR.'handler.cgi', '#!/bin/sh');
    expect(fn () => $this->validator->validate($cgi))
        ->toThrow(LanguageOperationException::class, 'handler.cgi');

    $extensionless = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'extensionless');
    file_put_contents($extensionless.DIRECTORY_SEPARATOR.'runme', '#!/bin/sh');
    expect(fn () => $this->validator->validate($extensionless))
        ->toThrow(LanguageOperationException::class, 'runme');

    $allowedDocs = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'allowed-docs');
    file_put_contents($allowedDocs.DIRECTORY_SEPARATOR.'README.md', '# Pack');
    file_put_contents($allowedDocs.DIRECTORY_SEPARATOR.'LICENSE', 'GPL-2.0-or-later');
    file_put_contents($allowedDocs.DIRECTORY_SEPARATOR.'.gitignore', "*.tmp\n");
    mkdir($allowedDocs.DIRECTORY_SEPARATOR.'.github'.DIRECTORY_SEPARATOR.'workflows', 0777, true);
    file_put_contents($allowedDocs.DIRECTORY_SEPARATOR.'.github'.DIRECTORY_SEPARATOR.'workflows'.DIRECTORY_SEPARATOR.'validate.yml', 'name: Validate');
    mkdir($allowedDocs.DIRECTORY_SEPARATOR.'docs');
    file_put_contents($allowedDocs.DIRECTORY_SEPARATOR.'docs'.DIRECTORY_SEPARATOR.'guia.md', '# Guía');
    expect($this->validator->validate($allowedDocs)->locale)->toBe('es_ES');

    $gitMetadata = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'git-metadata');
    mkdir($gitMetadata.DIRECTORY_SEPARATOR.'.git', 0777, true);
    file_put_contents($gitMetadata.DIRECTORY_SEPARATOR.'.git'.DIRECTORY_SEPARATOR.'config', "[core]\n");
    expect(fn () => $this->validator->validate($gitMetadata))
        ->toThrow(LanguageOperationException::class, '.git');

    $emptyGit = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'empty-git');
    mkdir($emptyGit.DIRECTORY_SEPARATOR.'.git');
    expect(fn () => $this->validator->validate($emptyGit))
        ->toThrow(LanguageOperationException::class, '.git');

    $allowedGitFile = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'allowed-git-file');
    mkdir($allowedGitFile.DIRECTORY_SEPARATOR.'.git');
    file_put_contents($allowedGitFile.DIRECTORY_SEPARATOR.'.git'.DIRECTORY_SEPARATOR.'notes.md', '# notes');
    expect(fn () => $this->validator->validate($allowedGitFile))
        ->toThrow(LanguageOperationException::class, '.git');

    $invalidCatalogJson = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'invalid-catalog-json');
    file_put_contents(
        $invalidCatalogJson.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'core'.DIRECTORY_SEPARATOR.'es_ES.json',
        "{'core::language.installed':'x'}",
    );
    expect(fn () => $this->validator->validate($invalidCatalogJson))
        ->toThrow(CatalogValidationException::class, 'core');

    $notObject = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'not-object');
    file_put_contents(
        $notObject.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'core'.DIRECTORY_SEPARATOR.'es_ES.json',
        '["x"]',
    );
    expect(fn () => $this->validator->validate($notObject))
        ->toThrow(CatalogValidationException::class, 'core');

    $invalidUtf8 = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'invalid-utf8');
    file_put_contents(
        $invalidUtf8.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'core'.DIRECTORY_SEPARATOR.'es_ES.json',
        "{\"core::language.installed\":\"\xB1\"}",
    );
    expect(fn () => $this->validator->validate($invalidUtf8))
        ->toThrow(CatalogValidationException::class, 'core');

    $incomplete = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'incomplete');
    $baseLines = LanguagePackFixture::baseLines();
    unset($baseLines['base::admin.login.title']);
    LanguagePackFixture::writeJson(
        $incomplete.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'base'.DIRECTORY_SEPARATOR.'es_ES.json',
        $baseLines,
    );
    expect(fn () => $this->validator->validate($incomplete))
        ->toThrow(CatalogValidationException::class, 'base::admin.login.title');

    $extraKey = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'extra-key');
    $coreLines = LanguagePackFixture::coreLines();
    $coreLines['core::unknown'] = 'Sobra';
    LanguagePackFixture::writeJson(
        $extraKey.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'core'.DIRECTORY_SEPARATOR.'es_ES.json',
        $coreLines,
    );
    expect(fn () => $this->validator->validate($extraKey))
        ->toThrow(CatalogValidationException::class, 'core::unknown');

    $placeholder = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'placeholder');
    $coreLines = LanguagePackFixture::coreLines();
    $coreLines['core::language.installed'] = 'Idioma :other instalado.';
    LanguagePackFixture::writeJson(
        $placeholder.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'core'.DIRECTORY_SEPARATOR.'es_ES.json',
        $coreLines,
    );
    expect(fn () => $this->validator->validate($placeholder))
        ->toThrow(CatalogValidationException::class, 'core::language.installed');

    $tooManyKeys = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'too-many-keys');
    $coreLines = LanguagePackFixture::coreLines();
    for ($i = 0; $i <= 10_000; $i++) {
        $coreLines['core::extra'.$i] = 'Value';
    }
    LanguagePackFixture::writeJson(
        $tooManyKeys.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'core'.DIRECTORY_SEPARATOR.'es_ES.json',
        $coreLines,
    );
    expect(fn () => $this->validator->validate($tooManyKeys))
        ->toThrow(CatalogValidationException::class, '10,000');
});

test('manifest names count UTF-8 characters and reject Unicode control characters', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-unicode-names');
    $this->cleanup[] = $root;

    $multibyte = str_repeat('é', 100);
    expect(strlen($multibyte))->toBeGreaterThan(100);
    $accepted = LanguagePackFixture::writePack(
        $root.DIRECTORY_SEPARATOR.'accepted',
        LanguagePackFixture::manifest(['name' => $multibyte, 'native_name' => 'Español 😀']),
    );
    $pack = $this->validator->validate($accepted);
    expect($pack->name)->toBe($multibyte)
        ->and($pack->nativeName)->toBe('Español 😀');

    $tooLong = LanguagePackFixture::writePack(
        $root.DIRECTORY_SEPARATOR.'too-long',
        LanguagePackFixture::manifest(['name' => str_repeat('é', 101)]),
    );
    expect(fn () => $this->validator->validate($tooLong))
        ->toThrow(LanguageOperationException::class, 'name');

    $control = LanguagePackFixture::writePack(
        $root.DIRECTORY_SEPARATOR.'control',
        LanguagePackFixture::manifest(['native_name' => "Espa\u{0085}ol"]),
    );
    expect(fn () => $this->validator->validate($control))
        ->toThrow(LanguageOperationException::class, 'native_name');
});

test('pluralization mismatches are rejected with owner and key context', function () {
    LanguagePackFixture::remove($this->coreDirectory);
    $this->coreDirectory = LanguagePackFixture::coreDirectory([
        'core::items.count' => '{0} No items|{1} One item|[2,*] :count items',
    ]);
    $this->cleanup[] = $this->coreDirectory;
    $validator = new LanguagePackValidator(
        new CmsVersion(base_path('VERSION')),
        $this->coreDirectory,
        $this->templatesRoot,
    );
    $root = LanguagePackFixture::tempDirectory('language-pack-plural');
    $this->cleanup[] = $root;
    $directory = LanguagePackFixture::writePack(
        $root.DIRECTORY_SEPARATOR.'pack',
        coreLines: ['core::items.count' => 'Elementos :count'],
    );

    expect(fn () => $validator->validate($directory))
        ->toThrow(CatalogValidationException::class, 'core::items.count');
});

test('symbolic links inside a pack and as the pack root are rejected', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-symlink');
    $this->cleanup[] = $root;
    $directory = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'pack');
    $outside = $root.DIRECTORY_SEPARATOR.'outside.json';
    file_put_contents($outside, json_encode(LanguagePackFixture::coreLines(), JSON_THROW_ON_ERROR));
    $catalog = $directory.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'core'.DIRECTORY_SEPARATOR.'es_ES.json';
    unlink($catalog);
    symlink($outside, $catalog);

    expect(fn () => $this->validator->validate($directory))
        ->toThrow(LanguageOperationException::class, 'symbolic link');

    $rootLink = $root.DIRECTORY_SEPARATOR.'pack-link';
    symlink($root.DIRECTORY_SEPARATOR.'pack', $rootLink);

    expect(fn () => $this->validator->validate($rootLink.DIRECTORY_SEPARATOR))
        ->toThrow(LanguageOperationException::class, 'accessible directory');

    $realParent = $root.DIRECTORY_SEPARATOR.'real-parent';
    mkdir($realParent);
    $cleanPack = LanguagePackFixture::writePack($realParent.DIRECTORY_SEPARATOR.'pack');
    $linkedParent = $root.DIRECTORY_SEPARATOR.'linked-parent';
    symlink($realParent, $linkedParent);
    $linkedPack = $root.DIRECTORY_SEPARATOR.'clean-pack-link';
    symlink($cleanPack, $linkedPack);

    expect(fn () => $this->validator->validate($linkedPack.DIRECTORY_SEPARATOR.'.'))
        ->toThrow(LanguageOperationException::class, 'accessible directory')
        ->and(fn () => $this->validator->validate($linkedParent.DIRECTORY_SEPARATOR.'pack'))
        ->toThrow(LanguageOperationException::class, 'accessible directory')
        ->and(fn () => $this->validator->validate($cleanPack.DIRECTORY_SEPARATOR.'.'))
        ->toThrow(LanguageOperationException::class, 'accessible directory');
})->skip(PHP_OS_FAMILY === 'Windows', 'Symbolic link tests run in CI on Linux.');

test('allowed data files with POSIX execute bits are rejected', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-exec-bit');
    $this->cleanup[] = $root;
    $directory = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'pack');
    $readme = $directory.DIRECTORY_SEPARATOR.'README.md';
    file_put_contents($readme, '# Pack');
    chmod($readme, 0755);

    expect(fn () => $this->validator->validate($directory))
        ->toThrow(LanguageOperationException::class, 'executable files');
})->skip(PHP_OS_FAMILY === 'Windows', 'POSIX permission bits are not reproducible on Windows.');

test('pack validate command succeeds and fails without modifying files or database', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-command');
    $this->cleanup[] = $root;
    $directory = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'pack');
    $languagesBefore = DB::table('languages')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    $filesBefore = languagePackValidationSnapshot([$directory, $this->coreDirectory, $this->templatesRoot]);

    $this->artisan('cms:language:pack:validate', ['path' => $directory])
        ->expectsOutputToContain('es_ES')
        ->assertSuccessful();

    expect(DB::table('languages')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all())->toBe($languagesBefore)
        ->and(languagePackValidationSnapshot([$directory, $this->coreDirectory, $this->templatesRoot]))->toBe($filesBefore);

    $incomplete = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'incomplete');
    $baseLines = LanguagePackFixture::baseLines();
    unset($baseLines['base::admin.login.title']);
    LanguagePackFixture::writeJson(
        $incomplete.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'base'.DIRECTORY_SEPARATOR.'es_ES.json',
        $baseLines,
    );
    $incompleteBefore = languagePackValidationSnapshot([$incomplete]);

    $this->artisan('cms:language:pack:validate', ['path' => $incomplete])
        ->expectsOutputToContain('base::admin.login.title')
        ->assertFailed();

    expect(languagePackValidationSnapshot([$incomplete]))->toBe($incompleteBefore);

    $incompatible = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'incompatible', [
        ...LanguagePackFixture::manifest(),
        'requires' => ['cms' => '9.9'],
    ]);

    $this->artisan('cms:language:pack:validate', ['path' => $incompatible])
        ->expectsOutputToContain('9.9')
        ->assertFailed();

    expect(DB::table('languages')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all())->toBe($languagesBefore);
});

/** @param list<string> $directories @return array<string, string> */
function languagePackValidationSnapshot(array $directories): array
{
    $snapshot = [];

    foreach ($directories as $directory) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && ! $file->isLink()) {
                $snapshot[$file->getPathname()] = hash_file('sha256', $file->getPathname());
            }
        }
    }

    ksort($snapshot);

    return $snapshot;
}
