<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Core\Language\Services\LanguageManager;
use Modules\Core\Localization\Services\UiCatalogRepository;
use Tests\Support\LanguagePackFixture;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->coreDirectory = LanguagePackFixture::coreDirectory();
    $this->templatesRoot = LanguagePackFixture::templatesRoot();
    $this->app->instance(
        LanguageManager::class,
        new LanguageManager(new UiCatalogRepository($this->coreDirectory), $this->templatesRoot),
    );
    $this->cleanup = [$this->coreDirectory, $this->templatesRoot];
});

afterEach(function () {
    foreach ($this->cleanup as $directory) {
        LanguagePackFixture::remove($directory);
    }
});

function languageTemplateValidationInstallLocale(string $locale = 'es_ES'): void
{
    $now = now();
    DB::table('languages')->insert([
        'locale' => $locale,
        'url_prefix' => $locale === 'es_ES' ? 'es-es' : strtolower(substr($locale, 0, 2)),
        'name' => $locale,
        'native_name' => $locale,
        'text_direction' => 'ltr',
        'is_active' => true,
        'is_url_general' => false,
        'installed_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
}

function languageTemplateValidationBaseCatalog(string $templatesRoot, string $locale): string
{
    return $templatesRoot.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'
        .DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.$locale.'.json';
}

test('language validate accepts absent template catalogs and present complete template catalogs', function () {
    languageTemplateValidationInstallLocale();
    LanguagePackFixture::writeJson($this->coreDirectory.DIRECTORY_SEPARATOR.'es_ES.json', LanguagePackFixture::coreLines());

    $this->artisan('cms:language:validate', ['locale' => 'es_ES'])
        ->expectsOutputToContain('es_ES')
        ->doesntExpectOutputToContain('Idioma :locale instalado.')
        ->assertSuccessful();

    LanguagePackFixture::writeJson(
        languageTemplateValidationBaseCatalog($this->templatesRoot, 'es_ES'),
        LanguagePackFixture::baseLines(),
    );

    $this->artisan('cms:language:validate', ['locale' => 'es_ES'])
        ->expectsOutputToContain('es_ES')
        ->assertSuccessful();
});

test('language validate fails for present incomplete or invalid template catalogs and reports the owner', function () {
    languageTemplateValidationInstallLocale();
    LanguagePackFixture::writeJson($this->coreDirectory.DIRECTORY_SEPARATOR.'es_ES.json', LanguagePackFixture::coreLines());

    $baseLines = LanguagePackFixture::baseLines();
    unset($baseLines['base::admin.login.title']);
    LanguagePackFixture::writeJson(
        languageTemplateValidationBaseCatalog($this->templatesRoot, 'es_ES'),
        $baseLines,
    );

    $this->artisan('cms:language:validate', ['locale' => 'es_ES'])
        ->expectsOutputToContain('Template [base]')
        ->expectsOutputToContain('base::admin.login.title')
        ->assertFailed();

    file_put_contents(languageTemplateValidationBaseCatalog($this->templatesRoot, 'es_ES'), '{');

    $this->artisan('cms:language:validate', ['locale' => 'es_ES'])
        ->expectsOutputToContain('Template [base]')
        ->assertFailed();

    LanguagePackFixture::writeJson(
        languageTemplateValidationBaseCatalog($this->templatesRoot, 'es_ES'),
        LanguagePackFixture::baseLines(),
    );
    $acmeLang = $this->templatesRoot.DIRECTORY_SEPARATOR.'Acme'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang';
    mkdir($acmeLang, 0777, true);
    LanguagePackFixture::writeJson($acmeLang.DIRECTORY_SEPARATOR.'en.json', ['acme::title' => 'Acme']);
    file_put_contents($acmeLang.DIRECTORY_SEPARATOR.'es_ES.json', '{');
    $now = now();
    DB::table('cms_templates')->insert([
        'directory' => 'Acme',
        'directory_key' => 'acme',
        'identifier' => 'acme',
        'name' => 'Acme',
        'manifest_hash' => str_repeat('a', 64),
        'is_active' => false,
        'registered_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $this->artisan('cms:language:validate', ['locale' => 'es_ES'])
        ->expectsOutputToContain('Template [acme]')
        ->assertFailed();
});

test('language validate without locale checks template catalogs for every installed language', function () {
    languageTemplateValidationInstallLocale();
    LanguagePackFixture::writeJson($this->coreDirectory.DIRECTORY_SEPARATOR.'es_ES.json', LanguagePackFixture::coreLines());
    file_put_contents(languageTemplateValidationBaseCatalog($this->templatesRoot, 'es_ES'), '{');

    $this->artisan('cms:language:validate')
        ->expectsOutputToContain('Template [base]')
        ->assertFailed();

    LanguagePackFixture::writeJson(
        languageTemplateValidationBaseCatalog($this->templatesRoot, 'es_ES'),
        LanguagePackFixture::baseLines(),
    );

    $this->artisan('cms:language:validate')
        ->expectsOutputToContain('en')
        ->expectsOutputToContain('es_ES')
        ->assertSuccessful();
});
