<?php

use App\Support\Version\CmsVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Core\Language\Events\LanguageInstalled;
use Modules\Core\Language\Exceptions\LanguageOperationException;
use Modules\Core\Language\Models\Language;
use Modules\Core\Language\Services\LanguagePackCatalogWriter;
use Modules\Core\Language\Services\LanguagePackManager;
use Modules\Core\Language\Services\LanguagePackValidator;
use Tests\Support\FailingLanguagePackCatalogWriter;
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

test('scaffold creates a valid v3 pack from the current English catalogs and metadata', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-scaffold');
    $this->cleanup[] = $root;
    $destination = $root.DIRECTORY_SEPARATOR.'es_ES';

    $this->artisan('cms:language:pack:scaffold', [
        'locale' => 'es_ES',
        'directory' => $destination,
        '--url-prefix' => 'es-es',
        '--name' => 'Spanish (Spain)',
        '--native-name' => 'Español (España)',
    ])->expectsOutputToContain('es_ES')->assertSuccessful();

    $manifest = json_decode((string) file_get_contents($destination.DIRECTORY_SEPARATOR.'manifest.json'), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest)->toBe([
        'schema_version' => 3,
        'locale' => 'es_ES',
        'url_prefix' => 'es-es',
        'is_url_general' => false,
        'name' => 'Spanish (Spain)',
        'native_name' => 'Español (España)',
        'text_direction' => 'ltr',
        'version' => LanguagePackFixture::currentSeries().'.0',
        'requires' => ['cms' => LanguagePackFixture::currentSeries()],
        'catalogs' => ['core' => true, 'base' => true],
    ])->and(LanguagePackFixture::readLines(
        $destination.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'core'.DIRECTORY_SEPARATOR.'es_ES.json',
    ))->toBe(LanguagePackFixture::readLines($this->coreDirectory.DIRECTORY_SEPARATOR.'en.json'))
        ->and(LanguagePackFixture::readLines(
            $destination.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'base'.DIRECTORY_SEPARATOR.'es_ES.json',
        ))->toBe(LanguagePackFixture::readLines(
            $this->templatesRoot.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.'en.json',
        ));

    $this->artisan('cms:language:pack:validate', ['path' => $destination])->assertSuccessful();

    $second = $root.DIRECTORY_SEPARATOR.'ar';
    $this->artisan('cms:language:pack:scaffold', [
        'locale' => 'ar',
        'directory' => $second,
        '--url-prefix' => 'ar',
        '--name' => 'Arabic',
        '--native-name' => 'العربية',
        '--text-direction' => 'rtl',
    ])->assertSuccessful();

    $rtl = json_decode((string) file_get_contents($second.DIRECTORY_SEPARATOR.'manifest.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($rtl['text_direction'])->toBe('rtl');
});

test('scaffold rejects existing files and non-empty directories without overwriting them', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-scaffold-existing');
    $this->cleanup[] = $root;

    $nonEmpty = $root.DIRECTORY_SEPARATOR.'non-empty';
    mkdir($nonEmpty);
    file_put_contents($nonEmpty.DIRECTORY_SEPARATOR.'keep.txt', 'keep');
    $this->artisan('cms:language:pack:scaffold', [
        'locale' => 'es_ES',
        'directory' => $nonEmpty,
        '--url-prefix' => 'es-es',
        '--name' => 'Spanish (Spain)',
        '--native-name' => 'Español (España)',
    ])->expectsOutputToContain('not empty')->assertFailed();
    expect(file_get_contents($nonEmpty.DIRECTORY_SEPARATOR.'keep.txt'))->toBe('keep')
        ->and(file_exists($nonEmpty.DIRECTORY_SEPARATOR.'manifest.json'))->toBeFalse();

    $file = $root.DIRECTORY_SEPARATOR.'file.txt';
    file_put_contents($file, 'original');
    $this->artisan('cms:language:pack:scaffold', [
        'locale' => 'es_ES',
        'directory' => $file,
        '--url-prefix' => 'es-es',
        '--name' => 'Spanish (Spain)',
        '--native-name' => 'Español (España)',
    ])->expectsOutputToContain('not a directory')->assertFailed();
    expect(file_get_contents($file))->toBe('original');

    $empty = $root.DIRECTORY_SEPARATOR.'empty';
    mkdir($empty);
    $this->artisan('cms:language:pack:scaffold', [
        'locale' => 'es_ES',
        'directory' => $empty.DIRECTORY_SEPARATOR.'.',
        '--url-prefix' => 'es-es',
        '--name' => 'Spanish (Spain)',
        '--native-name' => 'Español (España)',
    ])->assertSuccessful();
    expect(is_file($empty.DIRECTORY_SEPARATOR.'manifest.json'))->toBeTrue()
        ->and(is_dir($root.DIRECTORY_SEPARATOR.'empty'))->toBeTrue();
});

test('scaffold rejects a symbolic link destination without modifying its target', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-scaffold-symlink');
    $this->cleanup[] = $root;
    $target = $root.DIRECTORY_SEPARATOR.'target';
    mkdir($target);
    file_put_contents($target.DIRECTORY_SEPARATOR.'keep.txt', 'keep');
    $link = $root.DIRECTORY_SEPARATOR.'link';
    symlink($target, $link);

    $this->artisan('cms:language:pack:scaffold', [
        'locale' => 'es_ES',
        'directory' => $link.DIRECTORY_SEPARATOR.'.',
        '--url-prefix' => 'es-es',
        '--name' => 'Spanish (Spain)',
        '--native-name' => 'Español (España)',
    ])->expectsOutputToContain('symbolic link')->assertFailed();

    expect(is_link($link))->toBeTrue()
        ->and(file_get_contents($target.DIRECTORY_SEPARATOR.'keep.txt'))->toBe('keep')
        ->and(file_exists($target.DIRECTORY_SEPARATOR.'manifest.json'))->toBeFalse()
        ->and(file_exists($link.DIRECTORY_SEPARATOR.'manifest.json'))->toBeFalse();
})->skip(PHP_OS_FAMILY === 'Windows', 'Symbolic link tests run in CI on Linux.');

test('scaffold rejects symbolic link ancestors without writing into their target', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-scaffold-ancestor-symlink');
    $this->cleanup[] = $root;
    $target = $root.DIRECTORY_SEPARATOR.'target';
    $targetSub = $target.DIRECTORY_SEPARATOR.'sub';
    mkdir($targetSub, 0777, true);
    $link = $root.DIRECTORY_SEPARATOR.'link';
    symlink($target, $link);

    $this->artisan('cms:language:pack:scaffold', [
        'locale' => 'es_ES',
        'directory' => $link.DIRECTORY_SEPARATOR.'sub'.DIRECTORY_SEPARATOR.'pack',
        '--url-prefix' => 'es-es',
        '--name' => 'Spanish (Spain)',
        '--native-name' => 'Español (España)',
    ])->expectsOutputToContain('symbolic link')->assertFailed();

    expect(is_link($link))->toBeTrue()
        ->and(file_exists($targetSub.DIRECTORY_SEPARATOR.'pack'))->toBeFalse()
        ->and(glob($targetSub.DIRECTORY_SEPARATOR.'.language-pack-*') ?: [])->toBe([]);
})->skip(PHP_OS_FAMILY === 'Windows', 'Symbolic link tests run in CI on Linux.');

test('catalog writer enforces configured allowed directories when method argument is omitted', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-writer-allowed');
    $this->cleanup[] = $root;
    $allowed = $root.DIRECTORY_SEPARATOR.'allowed';
    $outside = $root.DIRECTORY_SEPARATOR.'outside';
    mkdir($allowed);
    mkdir($outside);
    $writer = new LanguagePackCatalogWriter([$allowed]);
    $outsideFile = $outside.DIRECTORY_SEPARATOR.'es_ES.json';

    expect(fn () => $writer->capture([$outsideFile]))
        ->toThrow(LanguageOperationException::class, 'outside its allowed directory')
        ->and(fn () => $writer->write([$outsideFile => '{}']))
        ->toThrow(LanguageOperationException::class, 'outside its allowed directory')
        ->and(fn () => $writer->restore([$outsideFile => '{}']))
        ->toThrow(LanguageOperationException::class, 'outside its allowed directory')
        ->and(file_exists($outsideFile))->toBeFalse();

    $emptyWriter = new LanguagePackCatalogWriter([]);
    expect(fn () => $emptyWriter->write([$outsideFile => '{}']))
        ->toThrow(LanguageOperationException::class, 'No allowed catalog directory is configured.')
        ->and(fn () => $emptyWriter->capture([$outsideFile]))
        ->toThrow(LanguageOperationException::class, 'No allowed catalog directory is configured.')
        ->and(fn () => $emptyWriter->restore([$outsideFile => '{}']))
        ->toThrow(LanguageOperationException::class, 'No allowed catalog directory is configured.')
        ->and(file_exists($outsideFile))->toBeFalse();

    $defaultWriter = new LanguagePackCatalogWriter;
    expect(fn () => $defaultWriter->write([$outsideFile => '{}'], []))
        ->toThrow(LanguageOperationException::class, 'No allowed catalog directory is configured.')
        ->and(fn () => $defaultWriter->capture([$outsideFile], []))
        ->toThrow(LanguageOperationException::class, 'No allowed catalog directory is configured.')
        ->and(fn () => $defaultWriter->restore([$outsideFile => '{}'], []))
        ->toThrow(LanguageOperationException::class, 'No allowed catalog directory is configured.')
        ->and(file_exists($outsideFile))->toBeFalse();

    $insideFile = $allowed.DIRECTORY_SEPARATOR.'es_ES.json';
    $writer->write([$insideFile => '{"core::language.installed":"Idioma :locale instalado."}']);
    expect(file_get_contents($insideFile))->toBe('{"core::language.installed":"Idioma :locale instalado."}');
});

test('catalog writer handles empty inputs according to the effective allowlist', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-writer-empty');
    $this->cleanup[] = $root;
    $allowed = $root.DIRECTORY_SEPARATOR.'allowed';
    mkdir($allowed);
    $defaultWriter = new LanguagePackCatalogWriter;

    expect($defaultWriter->capture([]))->toBe([]);
    expect(fn () => $defaultWriter->restore([]))->not->toThrow(LanguageOperationException::class);
    expect(fn () => $defaultWriter->write([]))->not->toThrow(LanguageOperationException::class);

    $explicitWriter = new LanguagePackCatalogWriter([$allowed]);
    expect($explicitWriter->capture([]))->toBe([]);
    expect(fn () => $explicitWriter->restore([]))->not->toThrow(LanguageOperationException::class);
    expect(fn () => $explicitWriter->write([]))->not->toThrow(LanguageOperationException::class);

    expect(fn () => $defaultWriter->write([], []))
        ->toThrow(LanguageOperationException::class, 'No allowed catalog directory is configured.')
        ->and(fn () => $defaultWriter->capture([], []))
        ->toThrow(LanguageOperationException::class, 'No allowed catalog directory is configured.')
        ->and(fn () => $defaultWriter->restore([], []))
        ->toThrow(LanguageOperationException::class, 'No allowed catalog directory is configured.');

    $emptyWriter = new LanguagePackCatalogWriter([]);
    expect(fn () => $emptyWriter->write([]))
        ->toThrow(LanguageOperationException::class, 'No allowed catalog directory is configured.')
        ->and(fn () => $emptyWriter->capture([]))
        ->toThrow(LanguageOperationException::class, 'No allowed catalog directory is configured.')
        ->and(fn () => $emptyWriter->restore([]))
        ->toThrow(LanguageOperationException::class, 'No allowed catalog directory is configured.');
});

test('packs cannot target the base locale en and never modify canonical English catalogs', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-en-guard');
    $this->cleanup[] = $root;
    $coreEnglish = base_path('Modules/Core/Resources/lang/en.json');
    $baseEnglish = base_path('Templates/Base/Resources/lang/en.json');
    $coreBefore = file_get_contents($coreEnglish);
    $baseBefore = file_get_contents($baseEnglish);
    $en = DB::table('languages')->where('locale', 'en')->first();
    $manifest = [
        ...LanguagePackFixture::manifest(),
        'locale' => 'en',
        'url_prefix' => is_string($en->url_prefix ?? null) ? $en->url_prefix : 'en',
        'is_url_general' => (bool) ($en->is_url_general ?? false),
        'name' => (string) ($en->name ?? 'English'),
        'native_name' => (string) ($en->native_name ?? 'English'),
        'text_direction' => (string) ($en->text_direction ?? 'ltr'),
    ];
    $coreLines = LanguagePackFixture::readLines($coreEnglish);
    $coreLines['core::language.installed'] = 'Modified :locale installed.';
    $baseLines = LanguagePackFixture::readLines($baseEnglish);
    $baseLines['base::admin.login.title'] = 'Modified sign in';
    $pack = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'pack', $manifest, $coreLines, $baseLines);

    $this->app->instance(LanguagePackManager::class, new LanguagePackManager(
        new LanguagePackValidator(
            new CmsVersion(base_path('VERSION')),
            base_path('Modules/Core/Resources/lang'),
            base_path('Templates'),
        ),
        new LanguagePackCatalogWriter,
    ));

    try {
        $this->artisan('cms:language:pack:validate', ['path' => $pack])
            ->expectsOutputToContain('base locale [en]')
            ->assertFailed();
        $this->artisan('cms:language:pack:install', ['path' => $pack])
            ->expectsOutputToContain('base locale [en]')
            ->assertFailed();
        $this->artisan('cms:language:pack:update', ['path' => $pack])
            ->expectsOutputToContain('base locale [en]')
            ->assertFailed();
        $this->artisan('cms:language:pack:scaffold', [
            'locale' => 'en',
            'directory' => $root.DIRECTORY_SEPARATOR.'scaffold',
            '--url-prefix' => 'en',
            '--name' => 'English',
            '--native-name' => 'English',
        ])->expectsOutputToContain('base locale [en]')->assertFailed();

        expect(file_get_contents($coreEnglish))->toBe($coreBefore)
            ->and(file_get_contents($baseEnglish))->toBe($baseBefore)
            ->and(file_exists($root.DIRECTORY_SEPARATOR.'scaffold'))->toBeFalse();
    } finally {
        if (file_get_contents($coreEnglish) !== $coreBefore) {
            file_put_contents($coreEnglish, $coreBefore);
        }
        if (file_get_contents($baseEnglish) !== $baseBefore) {
            file_put_contents($baseEnglish, $baseBefore);
        }
    }
});

test('install restores catalogs and rolls back when transaction commit fails after catalog writes', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-install-commit-failure');
    $this->cleanup[] = $root;
    $pack = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'pack');
    $coreFile = $this->coreDirectory.DIRECTORY_SEPARATOR.'es_ES.json';
    $baseFile = $this->templatesRoot.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.'es_ES.json';
    file_put_contents($coreFile, 'old-core');

    $manager = new class($this->validator, new LanguagePackCatalogWriter) extends LanguagePackManager
    {
        protected function transaction(callable $callback): mixed
        {
            DB::beginTransaction();

            try {
                $callback();

                throw new RuntimeException('Simulated commit failure.');
            } catch (Throwable $exception) {
                DB::rollBack();

                throw $exception;
            }
        }
    };
    $this->app->instance(LanguagePackManager::class, $manager);

    $this->artisan('cms:language:pack:install', ['path' => $pack])
        ->expectsOutputToContain('Simulated commit failure')
        ->assertFailed();

    expect(Language::query()->where('locale', 'es_ES')->exists())->toBeFalse()
        ->and(file_get_contents($coreFile))->toBe('old-core')
        ->and(file_exists($baseFile))->toBeFalse();
});

test('scaffold requires mandatory options and leaves no partial output on failure', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-scaffold-failure');
    $this->cleanup[] = $root;
    $destination = $root.DIRECTORY_SEPARATOR.'missing-option';

    foreach (['--url-prefix', '--name', '--native-name'] as $missing) {
        $options = [
            '--url-prefix' => 'es-es',
            '--name' => 'Spanish (Spain)',
            '--native-name' => 'Español (España)',
        ];
        unset($options[$missing]);

        $this->artisan('cms:language:pack:scaffold', [
            'locale' => 'es_ES',
            'directory' => $destination,
            ...$options,
        ])->expectsOutputToContain($missing)->assertFailed();

        expect(file_exists($destination))->toBeFalse();
    }

    $invalid = $root.DIRECTORY_SEPARATOR.'invalid';
    $this->artisan('cms:language:pack:scaffold', [
        'locale' => 'es_ES',
        'directory' => $invalid,
        '--url-prefix' => 'invalid',
        '--name' => 'Spanish (Spain)',
        '--native-name' => 'Español (España)',
    ])->expectsOutputToContain('url_prefix')->assertFailed();
    expect(file_exists($invalid))->toBeFalse()
        ->and(glob($root.DIRECTORY_SEPARATOR.'.language-pack-*') ?: [])->toBe([]);

    $missingVersion = new LanguagePackValidator(
        new CmsVersion($root.DIRECTORY_SEPARATOR.'missing-version'),
        $this->coreDirectory,
        $this->templatesRoot,
    );
    $this->app->instance(LanguagePackManager::class, new LanguagePackManager($missingVersion, new LanguagePackCatalogWriter));
    $nested = $root.DIRECTORY_SEPARATOR.'nested'.DIRECTORY_SEPARATOR.'deeper'.DIRECTORY_SEPARATOR.'pack';

    $this->artisan('cms:language:pack:scaffold', [
        'locale' => 'es_ES',
        'directory' => $nested,
        '--url-prefix' => 'es-es',
        '--name' => 'Spanish (Spain)',
        '--native-name' => 'Español (España)',
    ])->expectsOutputToContain('VERSION')->assertFailed();
    expect(file_exists($root.DIRECTORY_SEPARATOR.'nested'))->toBeFalse();
});

test('install deploys catalogs registers an inactive language and dispatches LanguageInstalled', function () {
    Event::fake([LanguageInstalled::class]);
    $root = LanguagePackFixture::tempDirectory('language-pack-install');
    $this->cleanup[] = $root;
    $pack = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'pack');

    $this->artisan('cms:language:pack:install', ['path' => $pack])
        ->expectsOutputToContain('installed as inactive')
        ->assertSuccessful();

    $language = Language::query()->where('locale', 'es_ES')->sole();
    expect($language->is_active)->toBeFalse()
        ->and($language->is_url_general)->toBeFalse()
        ->and($language->url_prefix)->toBe('es-es')
        ->and($language->name)->toBe('Spanish (Spain)')
        ->and($language->native_name)->toBe('Español (España)')
        ->and($language->text_direction)->toBe('ltr')
        ->and($language->installed_at)->not->toBeNull()
        ->and(LanguagePackFixture::readLines($this->coreDirectory.DIRECTORY_SEPARATOR.'es_ES.json'))
        ->toBe(LanguagePackFixture::coreLines())
        ->and(LanguagePackFixture::readLines(
            $this->templatesRoot.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.'es_ES.json',
        ))->toBe(LanguagePackFixture::baseLines());

    Event::assertDispatched(LanguageInstalled::class, fn (LanguageInstalled $event) => $event->language->locale === 'es_ES');
});

test('install rejects duplicate locales and occupied URL prefixes without changes', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-install-conflict');
    $this->cleanup[] = $root;
    $pack = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'pack');
    $this->artisan('cms:language:pack:install', ['path' => $pack])->assertSuccessful();
    $coreFile = $this->coreDirectory.DIRECTORY_SEPARATOR.'es_ES.json';
    $baseFile = $this->templatesRoot.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.'es_ES.json';
    $coreBefore = file_get_contents($coreFile);
    $baseBefore = file_get_contents($baseFile);

    $changed = LanguagePackFixture::writePack(
        $root.DIRECTORY_SEPARATOR.'changed',
        coreLines: [...LanguagePackFixture::coreLines(), 'core::language.installed' => 'Cambiado :locale'],
        baseLines: LanguagePackFixture::baseLines(),
    );
    $this->artisan('cms:language:pack:install', ['path' => $changed])
        ->expectsOutputToContain('already installed')
        ->assertFailed();
    expect(Language::query()->where('locale', 'es_ES')->count())->toBe(1)
        ->and(file_get_contents($coreFile))->toBe($coreBefore)
        ->and(file_get_contents($baseFile))->toBe($baseBefore);

    $occupiedRoot = LanguagePackFixture::tempDirectory('language-pack-prefix');
    $this->cleanup[] = $occupiedRoot;
    $occupied = LanguagePackFixture::writePack($occupiedRoot.DIRECTORY_SEPARATOR.'pack', [
        ...LanguagePackFixture::manifest(),
        'locale' => 'fr_FR',
        'url_prefix' => 'es-es',
    ]);

    $this->artisan('cms:language:pack:install', ['path' => $occupied])
        ->expectsOutputToContain('URL prefix')
        ->assertFailed();
    expect(Language::query()->where('locale', 'fr_FR')->exists())->toBeFalse();
});

test('install validation failure leaves files and database unchanged', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-install-invalid');
    $this->cleanup[] = $root;
    $pack = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'pack');
    $baseLines = LanguagePackFixture::baseLines();
    unset($baseLines['base::admin.login.title']);
    LanguagePackFixture::writeJson(
        $pack.DIRECTORY_SEPARATOR.'catalogs'.DIRECTORY_SEPARATOR.'base'.DIRECTORY_SEPARATOR.'es_ES.json',
        $baseLines,
    );

    $this->artisan('cms:language:pack:install', ['path' => $pack])
        ->expectsOutputToContain('base::admin.login.title')
        ->assertFailed();

    expect(Language::query()->where('locale', 'es_ES')->exists())->toBeFalse()
        ->and(file_exists($this->coreDirectory.DIRECTORY_SEPARATOR.'es_ES.json'))->toBeFalse()
        ->and(file_exists($this->templatesRoot.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.'es_ES.json'))->toBeFalse();
});

test('install restores previous catalog files when a write fails', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-install-rollback');
    $this->cleanup[] = $root;
    $pack = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'pack');
    $coreFile = $this->coreDirectory.DIRECTORY_SEPARATOR.'es_ES.json';
    file_put_contents($coreFile, 'old-core');
    $writer = new FailingLanguagePackCatalogWriter(2);
    $this->app->instance(LanguagePackManager::class, new LanguagePackManager($this->validator, $writer));

    $this->artisan('cms:language:pack:install', ['path' => $pack])
        ->expectsOutputToContain('Could not write language pack catalogs')
        ->assertFailed();

    expect(file_get_contents($coreFile))->toBe('old-core')
        ->and(file_exists($this->templatesRoot.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.'es_ES.json'))->toBeFalse()
        ->and(Language::query()->where('locale', 'es_ES')->exists())->toBeFalse();
});

test('install rolls back catalogs when language registration fails after files are written', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-install-event-rollback');
    $this->cleanup[] = $root;
    $pack = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'pack');
    Event::listen(LanguageInstalled::class, function (): void {
        throw new RuntimeException('Simulated event failure.');
    });

    $this->artisan('cms:language:pack:install', ['path' => $pack])
        ->expectsOutputToContain('installation failed')
        ->assertFailed();

    expect(Language::query()->where('locale', 'es_ES')->exists())->toBeFalse()
        ->and(file_exists($this->coreDirectory.DIRECTORY_SEPARATOR.'es_ES.json'))->toBeFalse()
        ->and(file_exists($this->templatesRoot.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.'es_ES.json'))->toBeFalse();
});

test('update replaces both catalogs while preserving language state and defaults', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-update');
    $this->cleanup[] = $root;
    $pack = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'pack');
    $this->artisan('cms:language:pack:install', ['path' => $pack])->assertSuccessful();

    $language = Language::query()->where('locale', 'es_ES')->sole();
    $language->update(['is_active' => true, 'is_url_general' => true]);
    DB::table('language_settings')->where('id', 1)->update([
        'frontend_default_language_id' => $language->id,
        'backoffice_default_language_id' => $language->id,
    ]);
    $languageBefore = DB::table('languages')->where('id', $language->id)->first();
    $settingsBefore = DB::table('language_settings')->where('id', 1)->first();

    $updatedCore = [...LanguagePackFixture::coreLines(), 'core::language.installed' => 'Idioma actualizado :locale.'];
    $updatedBase = [...LanguagePackFixture::baseLines(), 'base::admin.login.title' => 'Acceso actualizado'];
    $updated = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'updated', [
        ...LanguagePackFixture::manifest(),
        'version' => '0.2.0',
        'is_url_general' => true,
    ], $updatedCore, $updatedBase);
    Event::fake([LanguageInstalled::class]);

    $this->artisan('cms:language:pack:update', ['path' => $updated])
        ->expectsOutputToContain('updated')
        ->assertSuccessful();

    $storedLanguage = DB::table('languages')->where('id', $language->id)->first();
    $storedSettings = DB::table('language_settings')->where('id', 1)->first();

    expect(LanguagePackFixture::readLines($this->coreDirectory.DIRECTORY_SEPARATOR.'es_ES.json'))->toBe($updatedCore)
        ->and(LanguagePackFixture::readLines(
            $this->templatesRoot.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.'es_ES.json',
        ))->toBe($updatedBase)
        ->and((array) $storedLanguage)->toBe((array) $languageBefore)
        ->and((array) $storedSettings)->toBe((array) $settingsBefore);
    Event::assertNotDispatched(LanguageInstalled::class);
});

test('update rejects uninstalled locales and diverging metadata without modifying catalogs', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-update-rejects');
    $this->cleanup[] = $root;
    $pack = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'pack');

    $this->artisan('cms:language:pack:update', ['path' => $pack])
        ->expectsOutputToContain('not installed')
        ->assertFailed();
    expect(file_exists($this->coreDirectory.DIRECTORY_SEPARATOR.'es_ES.json'))->toBeFalse();

    $this->artisan('cms:language:pack:install', ['path' => $pack])->assertSuccessful();
    $coreFile = $this->coreDirectory.DIRECTORY_SEPARATOR.'es_ES.json';
    $baseFile = $this->templatesRoot.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.'es_ES.json';
    $coreBefore = file_get_contents($coreFile);
    $baseBefore = file_get_contents($baseFile);

    $variants = [
        'url_prefix' => 'es-mx',
        'is_url_general' => true,
        'name' => 'Other name',
        'native_name' => 'Otro nombre',
        'text_direction' => 'rtl',
    ];

    foreach ($variants as $field => $value) {
        $manifest = [...LanguagePackFixture::manifest(), $field => $value];
        $mismatch = LanguagePackFixture::writePack(
            $root.DIRECTORY_SEPARATOR.'mismatch-'.$field,
            $manifest,
            [...LanguagePackFixture::coreLines(), 'core::language.installed' => 'Cambiado '.$field.' :locale'],
            LanguagePackFixture::baseLines(),
        );

        $this->artisan('cms:language:pack:update', ['path' => $mismatch])
            ->expectsOutputToContain($field)
            ->assertFailed();
    }

    expect(file_get_contents($coreFile))->toBe($coreBefore)
        ->and(file_get_contents($baseFile))->toBe($baseBefore);
});

test('update rejects incompatible packs and restores catalogs when replacement fails', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-update-rollback');
    $this->cleanup[] = $root;
    $pack = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'pack');
    $this->artisan('cms:language:pack:install', ['path' => $pack])->assertSuccessful();
    $coreFile = $this->coreDirectory.DIRECTORY_SEPARATOR.'es_ES.json';
    $baseFile = $this->templatesRoot.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.'es_ES.json';
    $coreBefore = file_get_contents($coreFile);
    $baseBefore = file_get_contents($baseFile);

    $incompatible = LanguagePackFixture::writePack(
        $root.DIRECTORY_SEPARATOR.'incompatible',
        [...LanguagePackFixture::manifest(), 'requires' => ['cms' => '9.9']],
        [...LanguagePackFixture::coreLines(), 'core::language.installed' => 'Incompatible :locale'],
        LanguagePackFixture::baseLines(),
    );

    $this->artisan('cms:language:pack:update', ['path' => $incompatible])
        ->expectsOutputToContain('9.9')
        ->assertFailed();
    expect(file_get_contents($coreFile))->toBe($coreBefore)
        ->and(file_get_contents($baseFile))->toBe($baseBefore);

    $updated = LanguagePackFixture::writePack(
        $root.DIRECTORY_SEPARATOR.'updated',
        LanguagePackFixture::manifest(),
        [...LanguagePackFixture::coreLines(), 'core::language.installed' => 'Nuevo :locale'],
        [...LanguagePackFixture::baseLines(), 'base::admin.login.title' => 'Nuevo acceso'],
    );
    $this->app->instance(
        LanguagePackManager::class,
        new LanguagePackManager($this->validator, new FailingLanguagePackCatalogWriter(2)),
    );

    $this->artisan('cms:language:pack:update', ['path' => $updated])
        ->expectsOutputToContain('Could not write language pack catalogs')
        ->assertFailed();

    expect(file_get_contents($coreFile))->toBe($coreBefore)
        ->and(file_get_contents($baseFile))->toBe($baseBefore);
});

test('symbolic link ancestors are rejected by install update and catalog writer without writing outside', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-symlink-ancestor');
    $this->cleanup[] = $root;
    $target = $root.DIRECTORY_SEPARATOR.'target';
    $targetLang = $target.DIRECTORY_SEPARATOR.'lang';
    mkdir($targetLang, 0777, true);
    copy(base_path('Modules/Core/Resources/lang/en.json'), $targetLang.DIRECTORY_SEPARATOR.'en.json');
    $link = $root.DIRECTORY_SEPARATOR.'core-link';
    symlink($target, $link);
    $linkedCoreDirectory = $link.DIRECTORY_SEPARATOR.'lang';
    $validator = new LanguagePackValidator(
        new CmsVersion(base_path('VERSION')),
        $linkedCoreDirectory,
        $this->templatesRoot,
    );
    $pack = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'pack');

    $this->app->instance(
        LanguagePackManager::class,
        new LanguagePackManager($validator, new LanguagePackCatalogWriter),
    );
    $this->artisan('cms:language:pack:install', ['path' => $pack])
        ->expectsOutputToContain('symbolic link')
        ->assertFailed();
    expect(file_exists($targetLang.DIRECTORY_SEPARATOR.'es_ES.json'))->toBeFalse()
        ->and(Language::query()->where('locale', 'es_ES')->exists())->toBeFalse();

    $now = now();
    DB::table('languages')->insert([
        'locale' => 'es_ES',
        'url_prefix' => 'es-es',
        'name' => 'Spanish (Spain)',
        'native_name' => 'Español (España)',
        'text_direction' => 'ltr',
        'is_active' => true,
        'is_url_general' => false,
        'installed_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $oldCore = $targetLang.DIRECTORY_SEPARATOR.'es_ES.json';
    file_put_contents($oldCore, 'old-core');
    $updated = LanguagePackFixture::writePack(
        $root.DIRECTORY_SEPARATOR.'updated',
        coreLines: [...LanguagePackFixture::coreLines(), 'core::language.installed' => 'Nuevo :locale instalado.'],
    );
    $this->artisan('cms:language:pack:update', ['path' => $updated])
        ->expectsOutputToContain('symbolic link')
        ->assertFailed();
    expect(file_get_contents($oldCore))->toBe('old-core');

    $outside = $root.DIRECTORY_SEPARATOR.'writer-target';
    mkdir($outside);
    $writerLink = $root.DIRECTORY_SEPARATOR.'writer-link';
    symlink($outside, $writerLink);
    $writer = new LanguagePackCatalogWriter;
    $linkedDestination = $writerLink.DIRECTORY_SEPARATOR.'es_ES.json';

    expect(fn () => $writer->capture([$linkedDestination]))->toThrow(LanguageOperationException::class, 'symbolic link')
        ->and(fn () => $writer->write([$linkedDestination => '{}']))->toThrow(LanguageOperationException::class)
        ->and(fn () => $writer->restore([$linkedDestination => '{}']))->toThrow(LanguageOperationException::class)
        ->and(file_exists($outside.DIRECTORY_SEPARATOR.'es_ES.json'))->toBeFalse();
})->skip(PHP_OS_FAMILY === 'Windows', 'Symbolic link tests run in CI on Linux.');

test('update can add the Base catalog to an existing v2 installation without touching its registration', function () {
    $root = LanguagePackFixture::tempDirectory('language-pack-update-legacy');
    $this->cleanup[] = $root;
    $now = now();
    DB::table('languages')->insert([
        'locale' => 'es_ES',
        'url_prefix' => 'es-es',
        'name' => 'Spanish (Spain)',
        'native_name' => 'Español (España)',
        'text_direction' => 'ltr',
        'is_active' => true,
        'is_url_general' => true,
        'installed_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    file_put_contents(
        $this->coreDirectory.DIRECTORY_SEPARATOR.'es_ES.json',
        json_encode(['core::language.installed' => 'Idioma :locale instalado.'], JSON_THROW_ON_ERROR),
    );
    $languageBefore = DB::table('languages')->where('locale', 'es_ES')->first();
    $pack = LanguagePackFixture::writePack($root.DIRECTORY_SEPARATOR.'pack', [
        ...LanguagePackFixture::manifest(),
        'is_url_general' => true,
    ]);

    $this->artisan('cms:language:pack:update', ['path' => $pack])->assertSuccessful();

    expect(LanguagePackFixture::readLines($this->coreDirectory.DIRECTORY_SEPARATOR.'es_ES.json'))->toBe(LanguagePackFixture::coreLines())
        ->and(LanguagePackFixture::readLines(
            $this->templatesRoot.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.'es_ES.json',
        ))->toBe(LanguagePackFixture::baseLines())
        ->and((array) DB::table('languages')->where('locale', 'es_ES')->first())->toBe((array) $languageBefore);
});
