<?php

use App\Services\Admin\SuperAdminBootstrap;
use App\Support\Version\CmsVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Core\Language\Models\LanguageSetting;
use Modules\Core\Localization\Services\UiCatalogOverrideManager;
use Modules\Core\Localization\Services\UiCatalogRepository;
use Modules\Navigation\Models\Menu;
use Modules\Pages\Models\Page;
use Tests\Support\MediaFixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

test('every authenticated admin presentation renders the shared footer with the product version', function () {
    $admin = app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');
    $page = Page::query()->firstOrFail();
    $menu = Menu::query()->firstOrFail();
    $media = MediaFixtures::seedMedia(['alt' => 'A cat']);
    $version = app(CmsVersion::class)->current();
    $this->actingAs($admin, 'web');

    $paths = [
        '/admin',
        '/admin/audit',
        '/admin/pages',
        '/admin/pages/new',
        '/admin/pages/'.$page->id,
        '/admin/menus',
        '/admin/menus/new',
        '/admin/menus/'.$menu->id,
        '/admin/media',
        '/admin/media/new',
        '/admin/media/'.$media->id.'/edit',
    ];

    foreach ($paths as $path) {
        $response = $this->get($path);

        $response->assertOk()
            ->assertSeeInOrder(['</main>', '<footer class="c-adminfooter">', '</body>'], false)
            ->assertSee('class="c-adminfooter__inner"', false)
            ->assertSee('class="c-adminfooter__copy"', false)
            ->assertSee('CMS Kitsune · Modular, multilingual content management.')
            ->assertSee('class="c-adminfooter__version"', false)
            ->assertSee('Version v'.$version);

        expect(substr_count((string) $response->getContent(), '<footer class="c-adminfooter">'))->toBe(1, $path);
    }
});

test('login and the public frontend do not render the admin footer', function () {
    app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');
    $version = app(CmsVersion::class)->current();

    foreach (['/admin/login', '/'] as $path) {
        $this->get($path)->assertOk()
            ->assertDontSee('c-adminfooter', false)
            ->assertDontSee('CMS Kitsune · Modular, multilingual content management.')
            ->assertDontSee('Version v'.$version);
    }
});

test('an absent or invalid VERSION renders unknown without affecting the admin response', function () {
    $admin = app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');
    $this->actingAs($admin, 'web');
    $directory = storage_path('framework/testing/cms-version-'.bin2hex(random_bytes(6)));
    mkdir($directory, recursive: true);

    try {
        $missing = $directory.DIRECTORY_SEPARATOR.'missing';
        app()->instance(CmsVersion::class, new CmsVersion($missing));
        $this->get('/admin')->assertOk()
            ->assertSee('Version unknown')
            ->assertDontSee('Version vunknown')
            ->assertDontSee($missing);

        $invalid = $directory.DIRECTORY_SEPARATOR.'VERSION';
        file_put_contents($invalid, 'release-1');
        app()->instance(CmsVersion::class, new CmsVersion($invalid));
        $this->get('/admin')->assertOk()
            ->assertSee('Version unknown')
            ->assertDontSee('Version vunknown')
            ->assertDontSee('release-1');
    } finally {
        if (is_file($directory.DIRECTORY_SEPARATOR.'VERSION')) {
            unlink($directory.DIRECTORY_SEPARATOR.'VERSION');
        }
        rmdir($directory);
    }
});

test('Base catalog defines footer keys and an override is applied and escaped', function () {
    $catalog = (new UiCatalogRepository(base_path('Templates/Base/Resources/lang'), 'base'))->snapshot('en');

    expect($catalog->lines['base::admin.footer.copy'] ?? null)
        ->toBe('CMS Kitsune · Modular, multilingual content management.')
        ->and($catalog->lines['base::admin.footer.version'] ?? null)->toBe('Version');

    $admin = app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');
    $version = app(CmsVersion::class)->current();
    app(UiCatalogOverrideManager::class)->set('base::admin.footer.copy', 'en', 'Kitsune & "friends"');

    $this->actingAs($admin, 'web')->get('/admin')->assertOk()
        ->assertSee('Kitsune &amp; &quot;friends&quot;', false)
        ->assertDontSee('Kitsune & "friends"', false)
        ->assertSee('Version v'.$version);
});

test('the footer applies the configured catalog fallback', function () {
    $admin = app(SuperAdminBootstrap::class)->create('Administrator', 'admin@example.test', 'Safe-Test-Password9!');
    $spanishId = DB::table('languages')->insertGetId([
        'locale' => 'es_ES', 'url_prefix' => 'es-es', 'name' => 'Spanish (Spain)',
        'native_name' => 'Español (España)', 'text_direction' => 'ltr', 'is_active' => true,
        'installed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    LanguageSetting::query()->whereKey(1)->update(['backoffice_default_language_id' => $spanishId]);
    $this->actingAs($admin, 'web');

    config(['core.ui_catalog_fallback_mode' => 'base']);
    $version = app(CmsVersion::class)->current();
    $this->get('/admin')->assertOk()
        ->assertSee('CMS Kitsune · Modular, multilingual content management.')
        ->assertSee('Version v'.$version);

    config(['core.ui_catalog_fallback_mode' => 'key']);
    $this->get('/admin')->assertOk()
        ->assertSee('admin.footer.copy')
        ->assertSee('admin.footer.version');
});

test('the footer partial escapes copy and label output', function () {
    $html = view('base::system.admin._footer', [
        'text' => fn (string $key): string => match ($key) {
            'admin.footer.copy' => '<script>alert("copy")</script>',
            'admin.footer.version' => '<strong>Version</strong>',
            default => $key,
        },
        'version' => '0.1.0',
    ])->render();

    expect($html)
        ->toContain('&lt;script&gt;alert(&quot;copy&quot;)&lt;/script&gt;')
        ->toContain('&lt;strong&gt;Version&lt;/strong&gt;')
        ->not->toContain('<script>')
        ->not->toContain('<strong>');
});
