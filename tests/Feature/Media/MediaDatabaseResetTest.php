<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\MediaDatabase;
use Tests\Support\MediaFixtures;

beforeEach(function () {
    MediaDatabase::reset();
});

/**
 * SQLite recrea el esquema con migrate:fresh, por lo que este escenario no
 * ejercita el orden de borrado ni la limpieza de huérfanos. La cobertura real
 * corresponde a MySQL y MariaDB en la matriz.
 */
test('the media database reset removes added locale content without violating foreign keys', function () {
    if (DB::getDriverName() === 'sqlite') {
        $this->markTestSkipped('The locale cleanup path only runs on MySQL and MariaDB.');
    }

    $settingsBefore = (array) DB::table('language_settings')->where('id', 1)->first();
    $homeItemBefore = (array) DB::table('menu_items')->where('label', 'Home')->sole();
    $homeBefore = (array) DB::table('menu_item_homes')->where('menu_item_id', $homeItemBefore['id'])->sole();
    $englishTranslationsBefore = DB::table('page_translations')->count();

    $spanish = MediaFixtures::installLanguage('es_ES');
    $now = now();

    $pageId = DB::table('pages')->insertGetId([
        'name' => 'Spanish page',
        'name_key' => 'spanish-page',
        'uses_explicit_template' => false,
        'explicit_template_id' => null,
        'presentation_key' => 'public.page.standard',
        'content_type' => 'rich-text',
        'is_published' => false,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $translationId = DB::table('page_translations')->insertGetId([
        'page_id' => $pageId,
        'language_id' => $spanish->id,
        'title' => 'Página',
        'slug' => 'pagina',
        'is_published' => false,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    DB::table('page_translation_contents')->insert([
        'page_translation_id' => $translationId,
        'key' => 'body',
        'content' => '<p>Contenido</p>',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $menuId = DB::table('menus')->insertGetId(['identifier' => 'spanish-menu', 'created_at' => $now, 'updated_at' => $now]);
    $parentId = DB::table('menu_items')->insertGetId([
        'menu_id' => $menuId,
        'language_id' => $spanish->id,
        'parent_id' => null,
        'page_id' => $pageId,
        'label' => 'Padre',
        'position' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $childId = DB::table('menu_items')->insertGetId([
        'menu_id' => $menuId,
        'language_id' => $spanish->id,
        'parent_id' => $parentId,
        'page_id' => $pageId,
        'label' => 'Hijo',
        'position' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    DB::table('menu_item_homes')->insert([
        'language_id' => $spanish->id,
        'menu_item_id' => $childId,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    DB::table('ui_catalog_overrides')->insert([
        'locale' => 'es_ES',
        'key' => 'admin.media.title',
        'value' => 'Medios',
        'created_by' => 'test',
        'updated_by' => 'test',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    MediaDatabase::reset();
    $englishId = DB::table('languages')->where('locale', 'en')->value('id');

    expect(DB::table('languages')->pluck('locale')->all())->toBe(['en'])
        ->and(DB::table('ui_catalog_overrides')->count())->toBe(0)
        ->and(DB::table('page_translations')->where('language_id', '<>', $englishId)->count())->toBe(0)
        ->and(DB::table('page_translation_contents')->where('page_translation_id', $translationId)->count())->toBe(0)
        ->and(DB::table('menu_items')->where('language_id', '<>', $englishId)->count())->toBe(0)
        ->and(DB::table('menu_items')->whereIn('id', [$parentId, $childId])->count())->toBe(0)
        ->and(DB::table('menu_item_homes')->where('language_id', '<>', $englishId)->count())->toBe(0)
        ->and(DB::table('pages')->where('name_key', 'spanish-page')->count())->toBe(0)
        ->and(DB::table('menus')->where('identifier', 'spanish-menu')->count())->toBe(0)
        ->and(DB::table('page_translations')->count())->toBe($englishTranslationsBefore)
        ->and((array) DB::table('language_settings')->where('id', 1)->first())->toBe($settingsBefore)
        ->and((array) DB::table('menu_items')->where('id', $homeItemBefore['id'])->sole())->toBe($homeItemBefore)
        ->and((array) DB::table('menu_item_homes')->where('menu_item_id', $homeItemBefore['id'])->sole())->toBe($homeBefore);

    MediaDatabase::reset();

    expect(DB::table('languages')->count())->toBe(1)
        ->and(DB::table('page_translations')->count())->toBe($englishTranslationsBefore)
        ->and(DB::table('menu_items')->where('label', 'Home')->count())->toBe(1)
        ->and((array) DB::table('language_settings')->where('id', 1)->first())->toBe($settingsBefore)
        ->and(DB::table('pages')->where('name_key', 'spanish-page')->count())->toBe(0)
        ->and(DB::table('menus')->where('identifier', 'spanish-menu')->count())->toBe(0);
});
