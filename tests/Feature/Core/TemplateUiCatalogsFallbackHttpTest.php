<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Core\Language\Models\Language;
use Modules\Core\Language\Models\LanguageSetting;
use Modules\Core\Localization\Services\UiCatalogOverrideManager;
use Modules\Core\Localization\Services\UiCatalogOverrides;
use Modules\Core\Template\Models\CmsTemplate;
use Modules\Core\Template\Services\TemplateManager;
use Modules\Core\Template\Services\TemplatePresentationResolver;
use Modules\Core\Template\Services\TemplateUiCatalogs;
use Modules\Navigation\Models\Menu;
use Modules\Navigation\Services\MenuManager;
use Modules\Pages\Models\Page;
use Modules\Pages\Services\PageManager;
use Modules\Pages\Services\PublicPageResolver;
use Tests\Support\LanguagePackFixture;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->templateRoot = LanguagePackFixture::tempDirectory('template-fallback-http');
    copyTemplateFallbackTree(base_path('Templates/Base'), $this->templateRoot.DIRECTORY_SEPARATOR.'Base');
    $this->app->instance(TemplateManager::class, new TemplateManager($this->templateRoot));
    $this->app->instance(TemplatePresentationResolver::class, new TemplatePresentationResolver($this->templateRoot));
    $this->app->instance(TemplateUiCatalogs::class, new TemplateUiCatalogs(
        $this->templateRoot,
        app('log'),
        app(UiCatalogOverrides::class),
    ));
    $this->app->forgetInstance(PageManager::class);
    $this->app->forgetInstance(PublicPageResolver::class);
});

afterEach(function () {
    LanguagePackFixture::remove($this->templateRoot);
    foreach ([
        TemplateManager::class,
        TemplatePresentationResolver::class,
        TemplateUiCatalogs::class,
        PageManager::class,
        PublicPageResolver::class,
    ] as $service) {
        $this->app->forgetInstance($service);
    }
});

function copyTemplateFallbackTree(string $source, string $destination): void
{
    if (! is_dir($destination)) {
        mkdir($destination, 0777, true);
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST,
    );

    foreach ($iterator as $entry) {
        if ($entry->isLink()) {
            continue;
        }

        $subPath = $iterator->getSubPathname();
        $normalized = str_replace('\\', '/', $subPath);
        $isLanguageCatalog = preg_match('#(?:^|/)Resources/lang/[^/]+\.json$#', $normalized) === 1;

        if ($isLanguageCatalog && basename($normalized) !== 'en.json') {
            continue;
        }

        $target = $destination.DIRECTORY_SEPARATOR.$subPath;

        if ($entry->isDir()) {
            if (! is_dir($target)) {
                mkdir($target, 0777, true);
            }

            continue;
        }

        copy($entry->getPathname(), $target);
    }
}

function templateFallbackHttpLanguage(): void
{
    $now = now();
    $languageId = DB::table('languages')->insertGetId([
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
    $language = Language::query()->findOrFail($languageId);
    $pages = app(PageManager::class);
    $pages->addLanguageStubs($language);
    $home = Page::query()->where('content_type', 'system.static')->firstOrFail();
    $pages->translate($home->id, 'es_ES', 'inicio', 'Inicio');
    $pages->publish($home->id, 'es_ES');
    $menus = app(MenuManager::class);
    $menu = Menu::query()->where('identifier', 'home')->first() ?? $menus->create('home');
    $item = $menus->createItem('home', 'es_ES', $home->id, 'Home');
    $menus->markHome($item->id);
    LanguageSetting::query()->whereKey(1)->update([
        'frontend_default_language_id' => $languageId,
        'backoffice_default_language_id' => $languageId,
    ]);
}

function templateFallbackHttpLocalizedPath(string $root): string
{
    return $root.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'
        .DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.'es_ES.json';
}

test('the temporary template tree contains only the English language catalog', function () {
    $entries = array_values(array_diff(scandir($this->templateRoot.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang'), ['.', '..']));
    expect($entries)->toBe(['en.json']);

    $source = LanguagePackFixture::tempDirectory('template-fallback-source');
    $copy = LanguagePackFixture::tempDirectory('template-fallback-copy');

    try {
        $lang = $source.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang';
        mkdir($lang, 0777, true);
        file_put_contents($lang.DIRECTORY_SEPARATOR.'en.json', '{}');
        file_put_contents($lang.DIRECTORY_SEPARATOR.'es_ES.json', '{}');
        copyTemplateFallbackTree($source, $copy);
        expect(array_values(array_diff(scandir($copy.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang'), ['.', '..'])))
            ->toBe(['en.json']);
    } finally {
        LanguagePackFixture::remove($source);
        LanguagePackFixture::remove($copy);
    }
});

test('backoffice and public frontend apply valid localized Base catalogs', function () {
    templateFallbackHttpLanguage();
    LanguagePackFixture::writeJson(templateFallbackHttpLocalizedPath($this->templateRoot), LanguagePackFixture::baseLines());

    $this->get('/admin/login')->assertOk()->assertSee('Acceso de administración');
    config(['core.ui_catalog_fallback_mode' => 'base']);
    $this->withSession(['public_locale' => 'es_ES'])
        ->get('/')
        ->assertOk()
        ->assertSee('En construcción')
        ->assertSee('Este sitio se está preparando.');
});

test('backoffice and public frontend degrade absent incomplete or invalid localized Base catalogs without 503', function (string $state) {
    templateFallbackHttpLanguage();
    $localized = templateFallbackHttpLocalizedPath($this->templateRoot);

    if ($state === 'incomplete') {
        $lines = LanguagePackFixture::readLines(base_path('Templates/Base/Resources/lang/en.json'));
        unset($lines['base::admin.login.title'], $lines['base::page.home.under-construction.heading'], $lines['base::page.home.under-construction.message']);
        LanguagePackFixture::writeJson($localized, $lines);
    } elseif ($state === 'invalid') {
        file_put_contents($localized, '{');
    }

    foreach (['base', 'key'] as $mode) {
        config(['core.ui_catalog_fallback_mode' => $mode]);

        $admin = $this->get('/admin/login')->assertOk();
        $public = $this->withSession(['public_locale' => 'es_ES'])->get('/')->assertOk();

        if ($mode === 'base') {
            $admin->assertSee('Administrator sign in');
            $public->assertSee('Under construction')->assertSee('This site is being prepared.');
        } else {
            $admin->assertSee('admin.login.title');
            $public->assertSee('page.home.under-construction.heading')
                ->assertSee('page.home.under-construction.message');
        }
    }
})->with(['absent', 'incomplete', 'invalid']);

test('overrides still take precedence when a localized Base catalog is invalid', function () {
    templateFallbackHttpLanguage();
    $localized = templateFallbackHttpLocalizedPath($this->templateRoot);
    file_put_contents($localized, '{');
    config(['core.ui_catalog_fallback_mode' => 'key']);
    $overrides = app(UiCatalogOverrideManager::class);
    $overrides->set('base::admin.login.title', 'es_ES', 'Acceso verificado');
    $overrides->set('base::page.home.under-construction.heading', 'es_ES', 'Construcción verificada');

    $this->get('/admin/login')->assertOk()->assertSee('Acceso verificado');
    $this->withSession(['public_locale' => 'es_ES'])->get('/')->assertOk()->assertSee('Construcción verificada');
});

test('invalid en Base catalog still returns 503 for backoffice and public frontend', function () {
    templateFallbackHttpLanguage();
    LanguagePackFixture::writeJson(templateFallbackHttpLocalizedPath($this->templateRoot), LanguagePackFixture::baseLines());
    file_put_contents(
        $this->templateRoot.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'
            .DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.'en.json',
        '{',
    );

    foreach (['base', 'key'] as $mode) {
        config(['core.ui_catalog_fallback_mode' => $mode]);
        $this->get('/admin/login')->assertStatus(503);
        $this->withSession(['public_locale' => 'es_ES'])->get('/')->assertStatus(503);
    }
});

test('a changed Base manifest hash still returns 503 for backoffice and public frontend', function () {
    templateFallbackHttpLanguage();
    LanguagePackFixture::writeJson(templateFallbackHttpLocalizedPath($this->templateRoot), LanguagePackFixture::baseLines());
    CmsTemplate::query()->where('identifier', 'base')->update(['manifest_hash' => str_repeat('0', 64)]);

    $this->get('/admin/login')->assertStatus(503);
    $this->withSession(['public_locale' => 'es_ES'])->get('/')->assertStatus(503);
});
