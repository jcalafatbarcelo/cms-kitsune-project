<?php

use Modules\Core\Localization\Exceptions\CatalogValidationException;
use Modules\Core\Localization\Services\UiCatalogOverrides;
use Modules\Core\Localization\Services\UiCatalogOverrideStore;
use Modules\Core\Localization\Services\UiCatalogOverrideValidator;
use Modules\Core\Template\Models\CmsTemplate;
use Modules\Core\Template\Services\TemplateUiCatalogs;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tests\Support\LanguagePackFixture;

function templateFallbackRoot(): string
{
    $root = LanguagePackFixture::tempDirectory('template-fallback');
    $lang = $root.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang';
    mkdir($lang, 0777, true);
    copy(base_path('Templates/Base/Resources/lang/en.json'), $lang.DIRECTORY_SEPARATOR.'en.json');

    return $root;
}

function templateFallbackLocalizedPath(string $root): string
{
    return $root.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'
        .DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.'es_ES.json';
}

function templateFallbackBase(): CmsTemplate
{
    return new CmsTemplate(['identifier' => 'base', 'directory' => 'Base']);
}

test('localized template catalogs degrade to en in base mode and literal keys in key mode when absent incomplete or invalid', function (string $state) {
    $root = templateFallbackRoot();
    $localized = templateFallbackLocalizedPath($root);

    try {
        if ($state === 'incomplete') {
            $lines = LanguagePackFixture::readLines(base_path('Templates/Base/Resources/lang/en.json'));
            unset($lines['base::admin.login.title'], $lines['base::page.home.under-construction.heading']);
            LanguagePackFixture::writeJson($localized, $lines);
        } elseif ($state === 'invalid-json') {
            file_put_contents($localized, '{');
        } elseif ($state === 'invalid-value') {
            $lines = LanguagePackFixture::readLines(base_path('Templates/Base/Resources/lang/en.json'));
            $lines['base::admin.login.title'] = '<strong>Unsafe</strong>';
            $lines['base::page.home.under-construction.heading'] = '<strong>Unsafe</strong>';
            LanguagePackFixture::writeJson($localized, $lines);
        }

        config(['core.ui_catalog_fallback_mode' => 'base']);
        $baseMode = new TemplateUiCatalogs($root, new NullLogger);

        expect($baseMode->text(templateFallbackBase(), templateFallbackBase(), 'admin.login.title', 'es_ES'))
            ->toBe('Administrator sign in')
            ->and($baseMode->text(templateFallbackBase(), templateFallbackBase(), 'page.home.under-construction.heading', 'es_ES'))
            ->toBe('Under construction');

        config(['core.ui_catalog_fallback_mode' => 'key']);
        $keyMode = new TemplateUiCatalogs($root, new NullLogger);

        expect($keyMode->text(templateFallbackBase(), templateFallbackBase(), 'admin.login.title', 'es_ES'))
            ->toBe('admin.login.title')
            ->and($keyMode->text(templateFallbackBase(), templateFallbackBase(), 'page.home.under-construction.heading', 'es_ES'))
            ->toBe('page.home.under-construction.heading');
    } finally {
        LanguagePackFixture::remove($root);
    }
})->with(['absent', 'incomplete', 'invalid-json', 'invalid-value']);

test('absent localized template catalogs log one deduplicated warning per instance in both fallback modes', function () {
    $root = templateFallbackRoot();
    $warnings = [];
    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('warning')->andReturnUsing(function (string $message, array $context = []) use (&$warnings): void {
        $warnings[] = [$message, $context];
    });

    try {
        config(['core.ui_catalog_fallback_mode' => 'base']);
        $catalogs = new TemplateUiCatalogs($root, $logger);

        expect($catalogs->text(templateFallbackBase(), templateFallbackBase(), 'admin.login.title', 'es_ES'))
            ->toBe('Administrator sign in')
            ->and($catalogs->text(templateFallbackBase(), templateFallbackBase(), 'admin.login.title', 'es_ES'))
            ->toBe('Administrator sign in');

        config(['core.ui_catalog_fallback_mode' => 'key']);

        expect($catalogs->text(templateFallbackBase(), templateFallbackBase(), 'admin.login.title', 'es_ES'))
            ->toBe('admin.login.title')
            ->and($catalogs->text(templateFallbackBase(), templateFallbackBase(), 'admin.login.title', 'es_ES'))
            ->toBe('admin.login.title');

        $absentWarnings = array_values(array_filter(
            $warnings,
            fn (array $warning): bool => $warning[0] === 'A localized template UI catalog was ignored.',
        ));

        expect($absentWarnings)->toHaveCount(1)
            ->and($absentWarnings[0][1]['owner'])->toBe('base')
            ->and($absentWarnings[0][1]['locale'])->toBe('es_ES')
            ->and($absentWarnings[0][1]['reason'])->toBeString()->not->toBe('')
            ->and(mb_strlen($absentWarnings[0][1]['reason']))->toBeLessThanOrEqual(200);
    } finally {
        LanguagePackFixture::remove($root);
    }
});

test('a template without a catalog directory logs one deduplicated warning and keeps presentation fallback', function () {
    $root = templateFallbackRoot();
    LanguagePackFixture::writeJson(templateFallbackLocalizedPath($root), LanguagePackFixture::baseLines());
    $warnings = [];
    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('warning')->andReturnUsing(function (string $message, array $context = []) use (&$warnings): void {
        $warnings[] = [$message, $context];
    });

    try {
        config(['core.ui_catalog_fallback_mode' => 'base']);
        $catalogs = new TemplateUiCatalogs($root, $logger);
        $effective = new CmsTemplate(['id' => 1, 'identifier' => 'acme', 'directory' => 'Acme']);
        $presentation = new CmsTemplate(['id' => 2, 'identifier' => 'base', 'directory' => 'Base']);

        expect($effective->id)->toBe(1)
            ->and($presentation->id)->toBe(2)
            ->and($catalogs->text($effective, $presentation, 'admin.login.title', 'es_ES'))
            ->toBe('Acceso de administración')
            ->and($catalogs->text($effective, $presentation, 'admin.login.title', 'es_ES'))
            ->toBe('Acceso de administración');

        $directoryWarnings = array_values(array_filter(
            $warnings,
            fn (array $warning): bool => $warning[0] === 'A localized template UI catalog was ignored.',
        ));

        expect($directoryWarnings)->toHaveCount(1)
            ->and($directoryWarnings[0][1]['owner'])->toBe('acme')
            ->and($directoryWarnings[0][1]['locale'])->toBe('es_ES')
            ->and($directoryWarnings[0][1]['reason'])->toBeString()->not->toBe('')
            ->and(mb_strlen($directoryWarnings[0][1]['reason']))->toBeLessThanOrEqual(200);
    } finally {
        LanguagePackFixture::remove($root);
    }
});

test('a custom template without en catalog ignores its localized file and falls back to presentation or key', function () {
    $root = templateFallbackRoot();
    $acmeLang = $root.DIRECTORY_SEPARATOR.'Acme'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang';
    mkdir($acmeLang, 0777, true);
    LanguagePackFixture::writeJson($acmeLang.DIRECTORY_SEPARATOR.'es_ES.json', [
        'acme::admin.login.title' => 'Acceso acme',
    ]);
    $warnings = [];
    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('warning')->andReturnUsing(function (string $message, array $context = []) use (&$warnings): void {
        $warnings[] = [$message, $context];
    });

    try {
        $catalogs = new TemplateUiCatalogs($root, $logger);
        $effective = new CmsTemplate(['id' => 1, 'identifier' => 'acme', 'directory' => 'Acme']);
        $presentation = new CmsTemplate(['id' => 2, 'identifier' => 'base', 'directory' => 'Base']);

        config(['core.ui_catalog_fallback_mode' => 'base']);
        expect($catalogs->text($effective, $presentation, 'admin.login.title', 'es_ES'))
            ->toBe('Administrator sign in')
            ->and($catalogs->text($effective, $presentation, 'admin.login.title', 'es_ES'))
            ->toBe('Administrator sign in');

        config(['core.ui_catalog_fallback_mode' => 'key']);
        expect($catalogs->text($effective, $presentation, 'admin.login.title', 'es_ES'))
            ->toBe('admin.login.title');

        $customWarnings = array_values(array_filter(
            $warnings,
            fn (array $warning): bool => $warning[0] === 'A localized template UI catalog was ignored.'
                && $warning[1]['owner'] === 'acme',
        ));

        expect($customWarnings)->toHaveCount(1)
            ->and($customWarnings[0][1]['locale'])->toBe('es_ES')
            ->and($customWarnings[0][1]['reason'])->toBeString()->not->toBe('')
            ->and(mb_strlen($customWarnings[0][1]['reason']))->toBeLessThanOrEqual(200);

        config(['core.ui_catalog_fallback_mode' => 'base']);
        expect(fn () => $catalogs->validateStandard($effective, $presentation))->not->toThrow(Throwable::class);
    } finally {
        LanguagePackFixture::remove($root);
    }
});

test('a custom template with invalid en catalog keeps the structural failure', function () {
    $root = templateFallbackRoot();
    $acmeLang = $root.DIRECTORY_SEPARATOR.'Acme'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang';
    mkdir($acmeLang, 0777, true);
    file_put_contents($acmeLang.DIRECTORY_SEPARATOR.'en.json', '{');

    try {
        config(['core.ui_catalog_fallback_mode' => 'base']);
        $catalogs = new TemplateUiCatalogs($root, new NullLogger);
        $effective = new CmsTemplate(['id' => 1, 'identifier' => 'acme', 'directory' => 'Acme']);
        $presentation = new CmsTemplate(['id' => 2, 'identifier' => 'base', 'directory' => 'Base']);

        expect(fn () => $catalogs->text($effective, $presentation, 'admin.login.title', 'es_ES'))
            ->toThrow(CatalogValidationException::class);
    } finally {
        LanguagePackFixture::remove($root);
    }
});

test('a custom template without catalog directory does not hide Base en catalog failures', function () {
    $root = templateFallbackRoot();
    $baseEn = $root.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'
        .DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.'en.json';

    try {
        $catalogs = new TemplateUiCatalogs($root, new NullLogger);
        $effective = new CmsTemplate(['id' => 1, 'identifier' => 'acme', 'directory' => 'Acme']);
        $presentation = new CmsTemplate(['id' => 2, 'identifier' => 'base', 'directory' => 'Base']);
        config(['core.ui_catalog_fallback_mode' => 'base']);

        unlink($baseEn);
        expect(fn () => $catalogs->text($effective, $presentation, 'admin.login.title', 'es_ES'))
            ->toThrow(CatalogValidationException::class);

        file_put_contents($baseEn, '{');
        expect(fn () => $catalogs->text($effective, $presentation, 'admin.login.title', 'es_ES'))
            ->toThrow(CatalogValidationException::class);
    } finally {
        LanguagePackFixture::remove($root);
    }
});

test('localized template catalog degradation logs one bounded warning per instance without translated values', function () {
    $root = templateFallbackRoot();
    $localized = templateFallbackLocalizedPath($root);
    $lines = LanguagePackFixture::readLines(base_path('Templates/Base/Resources/lang/en.json'));
    $lines['base::admin.login.title'] = '<strong>SECRET TRANSLATED VALUE</strong>';
    LanguagePackFixture::writeJson($localized, $lines);
    $warnings = [];
    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('warning')->andReturnUsing(function (string $message, array $context = []) use (&$warnings): void {
        $warnings[] = [$message, $context];
    });

    try {
        config(['core.ui_catalog_fallback_mode' => 'base']);
        $catalogs = new TemplateUiCatalogs($root, $logger);

        expect($catalogs->text(templateFallbackBase(), templateFallbackBase(), 'admin.login.title', 'es_ES'))
            ->toBe('Administrator sign in')
            ->and($catalogs->text(templateFallbackBase(), templateFallbackBase(), 'admin.login.title', 'es_ES'))
            ->toBe('Administrator sign in');

        $invalidWarnings = array_values(array_filter(
            $warnings,
            fn (array $warning): bool => $warning[0] === 'A localized template UI catalog was ignored.',
        ));

        expect($invalidWarnings)->toHaveCount(1)
            ->and($invalidWarnings[0][1]['owner'])->toBe('base')
            ->and($invalidWarnings[0][1]['locale'])->toBe('es_ES')
            ->and($invalidWarnings[0][1]['reason'])->toBeString()->not->toBe('')
            ->and(mb_strlen($invalidWarnings[0][1]['reason']))->toBeLessThanOrEqual(200)
            ->and(json_encode($invalidWarnings[0][1], JSON_THROW_ON_ERROR))->not->toContain('SECRET TRANSLATED VALUE');

        config(['core.ui_catalog_fallback_mode' => 'key']);

        expect($catalogs->text(templateFallbackBase(), templateFallbackBase(), 'admin.login.title', 'es_ES'))
            ->toBe('admin.login.title');
    } finally {
        LanguagePackFixture::remove($root);
    }
});

test('valid overrides keep precedence over valid invalid or absent localized template catalogs', function () {
    $root = templateFallbackRoot();
    $localized = templateFallbackLocalizedPath($root);
    $overrides = new class(Mockery::mock(UiCatalogOverrideStore::class), Mockery::mock(UiCatalogOverrideValidator::class), new NullLogger) extends UiCatalogOverrides
    {
        public function line(string $key, string $locale): ?string
        {
            return $locale === 'es_ES' && $key === 'base::admin.login.title' ? 'Acceso override' : null;
        }
    };

    try {
        foreach (['absent', 'valid', 'invalid'] as $state) {
            if ($state === 'valid') {
                LanguagePackFixture::writeJson($localized, LanguagePackFixture::baseLines());
            } elseif ($state === 'invalid') {
                file_put_contents($localized, '{');
            } elseif (file_exists($localized)) {
                unlink($localized);
            }

            config(['core.ui_catalog_fallback_mode' => 'key']);
            $catalogs = new TemplateUiCatalogs($root, new NullLogger, $overrides);

            expect($catalogs->text(templateFallbackBase(), templateFallbackBase(), 'admin.login.title', 'es_ES'))
                ->toBe('Acceso override');
        }
    } finally {
        LanguagePackFixture::remove($root);
    }
});

test('invalid or missing en template catalogs still throw for localized locales in both fallback modes', function () {
    $root = templateFallbackRoot();
    $lang = $root.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang';
    $en = $lang.DIRECTORY_SEPARATOR.'en.json';
    $localized = templateFallbackLocalizedPath($root);

    try {
        LanguagePackFixture::writeJson($localized, LanguagePackFixture::baseLines());

        foreach (['base', 'key'] as $mode) {
            config(['core.ui_catalog_fallback_mode' => $mode]);
            $catalogs = new TemplateUiCatalogs($root, new NullLogger);

            unlink($en);

            expect(fn () => $catalogs->text(templateFallbackBase(), templateFallbackBase(), 'admin.login.title', 'es_ES'))
                ->toThrow(CatalogValidationException::class);

            file_put_contents($en, '{');

            expect(fn () => $catalogs->text(templateFallbackBase(), templateFallbackBase(), 'admin.login.title', 'es_ES'))
                ->toThrow(CatalogValidationException::class);

            copy(base_path('Templates/Base/Resources/lang/en.json'), $en);
        }
    } finally {
        LanguagePackFixture::remove($root);
    }
});
