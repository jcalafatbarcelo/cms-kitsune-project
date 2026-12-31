<?php

namespace Modules\Core\Template\Services;

use Modules\Core\Localization\Exceptions\CatalogValidationException;
use Modules\Core\Localization\Services\UiCatalogOverrides;
use Modules\Core\Localization\Services\UiCatalogRepository;
use Modules\Core\Template\Exceptions\TemplateOperationException;
use Modules\Core\Template\Models\CmsTemplate;
use Psr\Log\LoggerInterface;

class TemplateUiCatalogs
{
    private const STANDARD_KEYS = [
        'page.home.under-construction.heading',
        'page.home.under-construction.message',
    ];

    /** @var array<string, true> */
    private array $reportedInvalidCatalogs = [];

    public function __construct(
        private readonly string $root,
        private readonly LoggerInterface $logger,
        private readonly ?UiCatalogOverrides $overrides = null,
    ) {}

    public function text(CmsTemplate $effectiveTemplate, CmsTemplate $presentationTemplate, string $key, string $locale): string
    {
        if (! preg_match('/^[a-z][a-z0-9-]*(?:\.[a-z][a-z0-9-]*)+$/D', $key)) {
            throw new TemplateOperationException('Template UI key is invalid.');
        }

        $templates = $effectiveTemplate->id === $presentationTemplate->id
            ? [$effectiveTemplate]
            : [$effectiveTemplate, $presentationTemplate];
        $locales = (string) config('core.ui_catalog_fallback_mode') === 'base' && $locale !== 'en'
            ? [$locale, 'en']
            : [$locale];

        foreach ($templates as $template) {
            foreach ($locales as $candidateLocale) {
                $line = $this->line($template, $key, $candidateLocale);
                if ($line !== null) {
                    return $line;
                }
            }
        }

        $this->logger->warning('UI catalog key is missing.', ['key' => $key, 'locale' => $locale]);

        return $key;
    }

    public function validateStandard(CmsTemplate $effectiveTemplate, CmsTemplate $presentationTemplate): void
    {
        foreach (self::STANDARD_KEYS as $key) {
            $this->text($effectiveTemplate, $presentationTemplate, $key, 'en');
        }
    }

    private function line(CmsTemplate $template, string $key, string $locale): ?string
    {
        $fullKey = $template->identifier.'::'.$key;
        $override = $this->overrides?->line($fullKey, $locale);

        if ($override !== null) {
            return $override;
        }

        $path = $this->catalogPath($template);

        if (! is_dir($path)) {
            if ($locale !== 'en') {
                $this->reportIgnoredLocalizedCatalog(
                    $template->identifier,
                    $locale,
                    'The localized UI catalog directory is missing.',
                );
            }

            return null;
        }

        $baseCatalog = $path.DIRECTORY_SEPARATOR.'en.json';

        if (! file_exists($baseCatalog) && ! is_link($baseCatalog) && $template->identifier !== 'base') {
            if ($locale !== 'en') {
                $this->reportIgnoredLocalizedCatalog(
                    $template->identifier,
                    $locale,
                    'The template UI catalog base file is missing.',
                );
            }

            return null;
        }

        $repository = new UiCatalogRepository($path, $template->identifier);
        $base = $repository->snapshot('en');

        if ($locale === 'en') {
            return $base->lines[$fullKey] ?? null;
        }

        $catalog = $path.DIRECTORY_SEPARATOR.$locale.'.json';

        if (! is_file($catalog) && ! is_link($catalog)) {
            $this->reportIgnoredLocalizedCatalog(
                $template->identifier,
                $locale,
                'The localized UI catalog file is missing.',
            );

            return null;
        }

        try {
            return $repository->snapshot($locale)->lines[$fullKey] ?? null;
        } catch (CatalogValidationException $exception) {
            $this->reportIgnoredLocalizedCatalog(
                $template->identifier,
                $locale,
                mb_substr($exception->getMessage(), 0, 200),
            );

            return null;
        }
    }

    private function reportIgnoredLocalizedCatalog(string $owner, string $locale, string $reason): void
    {
        $reportKey = $owner.':'.$locale.':'.$reason;

        if (isset($this->reportedInvalidCatalogs[$reportKey])) {
            return;
        }

        $this->reportedInvalidCatalogs[$reportKey] = true;
        $this->logger->warning('A localized template UI catalog was ignored.', [
            'owner' => $owner,
            'locale' => $locale,
            'reason' => $reason,
        ]);
    }

    private function catalogPath(CmsTemplate $template): string
    {
        return $this->root.DIRECTORY_SEPARATOR.$template->directory.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang';
    }
}
