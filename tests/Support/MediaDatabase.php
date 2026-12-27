<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class MediaDatabase
{
    /**
     * Tables that Media tests may mutate and that must be empty between tests.
     * Seed tables that other suites rely on are preserved.
     *
     * @var list<string>
     */
    private const TRUNCATED = [
        'media_files', 'media_sources', 'media_translations', 'media',
        'admin_audit_events', 'users', 'sessions',
        'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens',
        'ui_catalog_overrides',
    ];

    public static function reset(): void
    {
        if (DB::getDriverName() === 'sqlite' || ! Schema::hasTable('migrations')) {
            Artisan::call('migrate:fresh', ['--force' => true]);

            return;
        }

        Artisan::call('migrate', ['--force' => true]);

        $tables = array_map(
            fn (string $table) => str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table,
            Schema::getTableListing(),
        );

        $englishId = DB::table('languages')->where('locale', 'en')->value('id');

        if ($englishId === null) {
            DB::table('language_settings')->delete();
            $englishId = self::seedDefaultLanguage();
        } else {
            $englishId = (int) $englishId;
            self::resetLanguageSettings($englishId);
        }

        DB::table('administration_access')->update(['super_admin_user_id' => null]);

        DB::getSchemaBuilder()->withoutForeignKeyConstraints(function () use ($tables) {
            foreach (array_intersect(self::TRUNCATED, $tables) as $table) {
                DB::table($table)->truncate();
            }
        });

        self::deleteAddedLocaleContent($englishId, $tables);
        self::deleteOrphanedPagesAndMenus($tables);

        DB::table('languages')->where('locale', '<>', 'en')->delete();
    }

    /**
     * Pages and menus left without translations or items are test artifacts of
     * an added locale; delete them so repeated resets stay idempotent.
     *
     * @param  list<string>  $tables
     */
    private static function deleteOrphanedPagesAndMenus(array $tables): void
    {
        if (in_array('pages', $tables, true) && in_array('page_translations', $tables, true)) {
            $orphans = DB::table('pages')
                ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                    ->from('page_translations')
                    ->whereColumn('page_translations.page_id', 'pages.id'))
                ->pluck('id')
                ->all();

            while ($orphans !== []) {
                $parents = DB::table('pages')->whereIn('parent_id', $orphans)->pluck('parent_id')->all();
                $leaves = array_values(array_diff($orphans, array_map('intval', $parents)));

                if ($leaves === []) {
                    break;
                }

                DB::table('pages')->whereIn('id', $leaves)->delete();
                $orphans = array_values(array_diff($orphans, $leaves));
            }
        }

        if (in_array('menus', $tables, true) && in_array('menu_items', $tables, true)) {
            DB::table('menus')
                ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                    ->from('menu_items')
                    ->whereColumn('menu_items.menu_id', 'menus.id'))
                ->delete();
        }
    }

    /**
     * Remove dependent rows for added locales in FK-safe order instead of
     * disabling constraints and leaving orphaned references.
     *
     * @param  list<string>  $tables
     */
    private static function deleteAddedLocaleContent(int $englishId, array $tables): void
    {
        if (in_array('page_translations', $tables, true)) {
            $translations = DB::table('page_translations')
                ->where('language_id', '<>', $englishId)
                ->pluck('id');

            if (in_array('page_translation_contents', $tables, true) && $translations->isNotEmpty()) {
                DB::table('page_translation_contents')->whereIn('page_translation_id', $translations)->delete();
            }

            DB::table('page_translations')->whereIn('id', $translations)->delete();
        }

        if (! in_array('menu_items', $tables, true)) {
            return;
        }

        $doomed = DB::table('menu_items')->where('language_id', '<>', $englishId)->pluck('id')->all();
        $parents = DB::table('menu_items')->pluck('parent_id', 'id')->all();

        do {
            $children = [];
            foreach ($parents as $id => $parentId) {
                if ($parentId !== null && in_array($parentId, $doomed, true) && ! in_array((int) $id, $doomed, true)) {
                    $children[] = (int) $id;
                }
            }
            $doomed = array_values(array_unique(array_merge($doomed, $children)));
        } while ($children !== []);

        if ($doomed === []) {
            return;
        }

        if (in_array('menu_item_homes', $tables, true)) {
            DB::table('menu_item_homes')->whereIn('menu_item_id', $doomed)->delete();
        }

        $remaining = $doomed;
        do {
            $parentsWithChildren = [];
            foreach ($remaining as $id) {
                $parentId = $parents[$id] ?? null;
                if ($parentId !== null && in_array((int) $parentId, $remaining, true)) {
                    $parentsWithChildren[(int) $parentId] = true;
                }
            }

            $leaves = array_values(array_filter($remaining, fn (int $id) => ! isset($parentsWithChildren[$id])));

            if ($leaves === []) {
                break;
            }

            DB::table('menu_items')->whereIn('id', $leaves)->delete();
            $remaining = array_values(array_diff($remaining, $leaves));
        } while ($remaining !== []);
    }

    /**
     * Keep language settings valid when a test pointed defaults at an added
     * locale that the reset is about to delete.
     */
    private static function resetLanguageSettings(int $englishId): void
    {
        $settings = DB::table('language_settings')->where('id', 1)->first();

        if ($settings === null) {
            return;
        }

        $update = [];
        foreach (['base_language_id', 'frontend_default_language_id', 'backoffice_default_language_id'] as $column) {
            if ((int) $settings->{$column} !== $englishId) {
                $update[$column] = $englishId;
            }
        }

        if ($update !== []) {
            DB::table('language_settings')->where('id', 1)->update($update);
        }
    }

    private static function seedDefaultLanguage(): int
    {
        $now = now();
        $languageId = DB::table('languages')->insertGetId([
            'locale' => 'en',
            'url_prefix' => 'en',
            'name' => 'English',
            'native_name' => 'English',
            'text_direction' => 'ltr',
            'is_active' => true,
            'installed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('language_settings')->insert([
            'id' => 1,
            'base_language_id' => $languageId,
            'frontend_default_language_id' => $languageId,
            'backoffice_default_language_id' => $languageId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $languageId;
    }
}
