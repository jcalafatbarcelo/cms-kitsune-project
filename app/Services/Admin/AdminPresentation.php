<?php

namespace App\Services\Admin;

use App\Support\Diagnostics\ErrorDetails;
use App\Support\Version\CmsVersion;
use Illuminate\Http\Response;
use Modules\Core\Language\Models\LanguageSetting;
use Modules\Core\Localization\Exceptions\CatalogValidationException;
use Modules\Core\Template\Enums\CmsPresentation;
use Modules\Core\Template\Exceptions\TemplateOperationException;
use Modules\Core\Template\Models\CmsTemplate;
use Modules\Core\Template\Services\TemplatePresentationResolver;
use Modules\Core\Template\Services\TemplateUiCatalogs;

class AdminPresentation
{
    public function __construct(
        private TemplatePresentationResolver $presentations,
        private TemplateUiCatalogs $catalogs,
        private CmsVersion $version,
    ) {}

    /** @param array<string, mixed> $data */
    public function render(CmsPresentation $key, int $status = 200, array $data = []): Response
    {
        try {
            $base = CmsTemplate::query()->where('identifier', 'base')->first();
            if ($base === null) {
                abort(503);
            }
            $presentation = $this->presentations->resolve($key, $base);
            $locale = LanguageSetting::query()->findOrFail(1)->backofficeDefaultLanguage->locale;
            $text = fn (string $key): string => $this->catalogs->text($base, $base, $key, $locale);
            $errorDetails = ErrorDetails::enabled();
            $version = $this->version->current();

            return response()->view($presentation->viewName, array_merge(compact('locale', 'text', 'errorDetails', 'version'), $data), $status)
                ->header('Cache-Control', 'private, no-store');
        } catch (TemplateOperationException|CatalogValidationException) {
            abort(503);
        }
    }

    public function text(string $key): string
    {
        try {
            $base = CmsTemplate::query()->where('identifier', 'base')->first();
            if ($base === null) {
                abort(503);
            }
            $locale = LanguageSetting::query()->findOrFail(1)->backofficeDefaultLanguage->locale;

            return $this->catalogs->text($base, $base, $key, $locale);
        } catch (TemplateOperationException|CatalogValidationException) {
            abort(503);
        }
    }
}
