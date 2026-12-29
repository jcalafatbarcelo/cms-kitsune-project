<?php

namespace Modules\Core\Template\Services;

use JsonException;
use Modules\Core\Localization\Services\UiCatalogRepository;
use Modules\Core\Template\Exceptions\TemplateOperationException;

class TemplateManifestValidator
{
    private const MAX_MANIFEST_BYTES = 65_536;

    private const ADMIN_SHARED_UI_KEYS = [
        'admin.brand', 'admin.navigation', 'admin.dashboard.title', 'admin.dashboard.logout', 'admin.footer.copy', 'admin.footer.version', 'admin.pages.title', 'admin.menus.title', 'admin.media.title', 'admin.audit.title',
        'admin.pages.created', 'admin.pages.updated', 'admin.pages.published', 'admin.pages.unpublished', 'admin.pages.moved', 'admin.pages.template-updated', 'admin.pages.deleted',
        'admin.menus.created', 'admin.menus.item-created', 'admin.menus.item-updated', 'admin.menus.item-moved', 'admin.menus.item-removed', 'admin.menus.home-assigned', 'admin.menus.home-removed',
    ];

    private const MEDIA_METADATA_UI_KEYS = [
        'admin.media.title', 'admin.media.create', 'admin.media.upload', 'admin.media.upload-help', 'admin.media.empty',
        'admin.media.file', 'admin.media.original-file', 'admin.media.sources', 'admin.media.sources-help',
        'admin.media.add-variant', 'admin.media.remove-variant', 'admin.media.breakpoint', 'admin.media.priority',
        'admin.media.source-none', 'admin.media.original', 'admin.media.source-key',
        'admin.media.existing-source', 'admin.media.update-source', 'admin.media.update-source-action',
        'admin.media.delete-source', 'admin.media.delete-source-confirm', 'admin.media.delete-source-confirm-checkbox',
        'admin.media.source-delete-confirm-required', 'admin.media.source-updated', 'admin.media.source-updated-with-warning', 'admin.media.source-deleted',
        'admin.media.source-deleted-with-warning',
        'admin.media.alt', 'admin.media.image-title', 'admin.media.decorative', 'admin.media.decorative-help',
        'admin.media.format', 'admin.media.dimensions', 'admin.media.size', 'admin.media.edit', 'admin.media.delete',
        'admin.media.created', 'admin.media.updated', 'admin.media.replaced', 'admin.media.deleted', 'admin.media.save',
        'admin.media.replace', 'admin.media.replace-action', 'admin.media.replace-help', 'admin.media.current-file',
        'admin.media.delete-confirm', 'admin.media.delete-confirm-checkbox', 'admin.media.delete-confirm-required',
        'admin.media.deleted-with-warning', 'admin.media.language', 'admin.media.current-language', 'admin.media.search-language',
        'admin.media.preview', 'admin.media.effective-alt', 'admin.media.effective-title', 'admin.media.fallback-from',
        'admin.media.errors.invalid-file', 'admin.media.errors.invalid-sources', 'admin.media.errors.invalid-breakpoint',
        'admin.media.errors.source-occupied', 'admin.media.errors.invalid-profile', 'admin.media.errors.too-large',
        'admin.media.errors.limit-exceeded', 'admin.media.errors.dimensions', 'admin.media.errors.lease-lost', 'admin.media.errors.stale-file',
        'admin.media.errors.nested-transaction', 'admin.media.files', 'admin.media.profile', 'admin.media.variant',
        'admin.media.content', 'admin.media.opengraph', 'admin.media.add-file', 'admin.media.add-file-help',
        'admin.media.choose-file', 'admin.media.dropzone-help', 'admin.media.remove-file', 'admin.media.replace-action',
        'admin.media.remove-action', 'admin.media.errors.slot-occupied', 'admin.media.errors.default-required',
        'admin.media.errors.multiple-files', 'admin.media.file-deleted', 'admin.media.file-deleted-with-warning',
        'admin.media.replaced-with-warning', 'admin.media.errors.alt-required', 'admin.media.errors.alt-must-be-empty',
        'admin.media.errors.url-unavailable', 'admin.media.errors.generic',
        'admin.media.select', 'admin.media.clear', 'admin.media.search', 'admin.media.cancel', 'admin.media.no-results',
    ];

    private const REQUIRED_BASE_UI_KEYS = [
        'public.page.standard' => [
            'page.home.under-construction.heading',
            'page.home.under-construction.message',
        ],
        'public.navigation.menu' => ['navigation.menu.label'],
        'public.embed.default' => ['embed.default.placeholder'],
        'system.auth.login' => ['admin.login.title', 'admin.login.email', 'admin.login.password', 'admin.login.submit', 'admin.login.failed', 'admin.login.throttled'],
        'system.admin.dashboard' => ['admin.dashboard.title', 'admin.dashboard.lead', 'admin.diagnostics.warning'],
        'system.admin.audit' => ['admin.audit.title', 'admin.audit.empty', 'admin.audit.operation', 'admin.audit.entity', 'admin.audit.from', 'admin.audit.until', 'admin.audit.filter', 'admin.audit.occurred-at', 'admin.audit.actor', 'admin.audit.origin', 'admin.audit.before', 'admin.audit.after'],
        'system.admin.pages' => ['admin.pages.title', 'admin.pages.empty', 'admin.pages.create', 'admin.pages.id', 'admin.pages.name', 'admin.pages.type', 'admin.pages.actions', 'admin.pages.home', 'admin.pages.edit', 'admin.pages.unpublished-badge'],
        'system.admin.pages.new' => ['admin.pages.new', 'admin.pages.create', 'admin.pages.name', 'admin.pages.name-help', 'admin.pages.language', 'admin.pages.slug', 'admin.pages.heading', 'admin.pages.parent', 'admin.pages.root', 'admin.pages.type', 'admin.pages.template', 'admin.pages.default-template'],
        'system.admin.pages.edit' => ['admin.pages.edit', 'admin.pages.save', 'admin.pages.heading', 'admin.pages.slug', 'admin.pages.publish', 'admin.pages.unpublish', 'admin.pages.move', 'admin.pages.parent', 'admin.pages.root', 'admin.pages.template', 'admin.pages.default-template', 'admin.pages.delete', 'admin.pages.translations', 'admin.pages.current-language', 'admin.pages.search-language', 'admin.pages.published-badge', 'admin.pages.unpublished-badge', 'admin.pages.fields.heading', 'admin.pages.fields.message', 'admin.pages.fields.image', 'admin.pages.fields.hero-media', 'admin.pages.fields.body-content', 'admin.media.select', 'admin.media.clear', 'admin.media.search', 'admin.media.cancel', 'admin.media.no-results'],
        'system.admin.menus' => ['admin.menus.title', 'admin.menus.create', 'admin.menus.identifier', 'admin.menus.items', 'admin.menus.detail', 'admin.menus.empty', 'admin.pages.actions'],
        'system.admin.menus.new' => ['admin.menus.new', 'admin.menus.create', 'admin.menus.identifier'],
        'system.admin.menus.show' => ['admin.menus.detail', 'admin.menus.items', 'admin.menus.add-item', 'admin.menus.remove-home', 'admin.menus.mark-home', 'admin.menus.home-badge', 'admin.menus.page', 'admin.menus.label', 'admin.menus.position', 'admin.menus.position-first', 'admin.menus.position-after', 'admin.menus.position-last', 'admin.menus.position-last-after', 'admin.pages.language', 'admin.pages.actions', 'admin.pages.save', 'admin.pages.move', 'admin.pages.delete', 'admin.pages.parent', 'admin.pages.root', 'admin.pages.unpublished-badge'],
        'system.admin.media' => ['admin.media.create', 'admin.media.empty', 'admin.media.file', 'admin.media.format', 'admin.media.dimensions', 'admin.media.size', 'admin.media.edit', 'admin.media.created', 'admin.media.updated', 'admin.media.replaced', 'admin.media.deleted', 'admin.media.deleted-with-warning', 'admin.pages.actions'],
        'system.admin.media.new' => ['admin.media.create', 'admin.media.upload', 'admin.media.upload-help', 'admin.media.original-file', 'admin.media.sources', 'admin.media.sources-help', 'admin.media.add-variant', 'admin.media.remove-variant', 'admin.media.breakpoint', 'admin.media.source-none', 'admin.media.variant', 'admin.media.choose-file', 'admin.media.dropzone-help', 'admin.media.file', 'admin.media.language', 'admin.media.current-language', 'admin.media.search-language', 'admin.media.alt', 'admin.media.image-title', 'admin.media.decorative', 'admin.media.decorative-help'],
        'system.admin.media.edit' => ['admin.media.edit', 'admin.media.save', 'admin.media.replace', 'admin.media.replace-help', 'admin.media.current-file', 'admin.media.delete', 'admin.media.delete-confirm', 'admin.media.delete-confirm-checkbox', 'admin.media.delete-confirm-required', 'admin.media.language', 'admin.media.current-language', 'admin.media.search-language', 'admin.media.preview', 'admin.media.effective-alt', 'admin.media.effective-title', 'admin.media.fallback-from', 'admin.media.updated', 'admin.media.replaced'],
    ];

    public function __construct(private readonly string $root) {}

    /** @return array{directory: string, directory_key: string, identifier: string, name: string, manifest_hash: string} */
    public function inspect(string $directory): array
    {
        $snapshot = $this->presentationSnapshot($directory);

        return array_diff_key($snapshot, array_flip(['presentations', 'views_path']));
    }

    /** @return array{directory: string, directory_key: string, identifier: string, name: string, manifest_hash: string, presentations: array<int, string>, views_path: string} */
    public function presentationSnapshot(string $directory): array
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9]{0,99}$/D', $directory)) {
            throw new TemplateOperationException('Template directory is invalid.');
        }

        $templatePath = $this->root.DIRECTORY_SEPARATOR.$directory;
        $rootPath = realpath($this->root);
        $resolvedPath = realpath($templatePath);

        if (is_link($templatePath) || $rootPath === false || $resolvedPath === false || ! is_dir($resolvedPath)
            || dirname($resolvedPath) !== $rootPath) {
            throw new TemplateOperationException("Template directory [$directory] is unavailable or unsafe.");
        }

        $manifestPath = $resolvedPath.DIRECTORY_SEPARATOR.'template.json';

        if (is_link($manifestPath) || ! is_file($manifestPath)) {
            throw new TemplateOperationException("Template [$directory] must contain a regular template.json file.");
        }

        $bytes = file_get_contents($manifestPath, false, null, 0, self::MAX_MANIFEST_BYTES + 1);

        if ($bytes === false || strlen($bytes) > self::MAX_MANIFEST_BYTES) {
            throw new TemplateOperationException("Template manifest [$directory] could not be read or exceeds 64 KiB.");
        }

        try {
            $manifest = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new TemplateOperationException("Template manifest [$directory] is not valid UTF-8 JSON.", previous: $exception);
        }

        $keys = is_array($manifest) ? array_keys($manifest) : [];
        sort($keys);

        if ($keys !== ['identifier', 'name', 'presentations', 'schema_version']
            || ($manifest['schema_version'] ?? null) !== 1
            || ! is_string($manifest['identifier'])
            || ! preg_match('/^[a-z][a-z0-9-]{0,99}$/D', $manifest['identifier'])
            || ! is_string($manifest['name'])
            || $manifest['name'] === ''
            || mb_strlen($manifest['name'], 'UTF-8') > 100
            || preg_match('/[\x00-\x1F\x7F]/', $manifest['name'])
            || ! is_array($manifest['presentations'])
            || count($manifest['presentations']) < 1
            || count($manifest['presentations']) > 100) {
            throw new TemplateOperationException("Template manifest [$directory] has an unsupported schema.");
        }

        if ($manifest['identifier'] === 'core') {
            throw new TemplateOperationException(
                "Template [$directory] cannot use the reserved [core] identifier.",
            );
        }

        $viewsPath = $resolvedPath.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'views';
        $this->assertSafeDirectory($resolvedPath.DIRECTORY_SEPARATOR.'Resources', $resolvedPath);
        $this->assertSafeDirectory($viewsPath, $resolvedPath);
        $resolvedViewsPath = realpath($viewsPath);

        if ($directory === 'Base' && $manifest['identifier'] !== 'base') {
            throw new TemplateOperationException('Base must use the [base] identifier.');
        }

        foreach ($manifest['presentations'] as $presentation) {
            if (! is_string($presentation)
                || ! preg_match('/^[a-z][a-z0-9]*(?:\.[a-z][a-z0-9]*)+$/D', $presentation)
                || count(array_keys($manifest['presentations'], $presentation, true)) !== 1) {
                throw new TemplateOperationException("Template [$directory] has an invalid presentation.");
            }

            $relativePath = str_replace('.', DIRECTORY_SEPARATOR, $presentation).'.blade.php';
            $viewPath = $viewsPath.DIRECTORY_SEPARATOR.$relativePath;
            $this->assertSafePathComponents($viewsPath, $relativePath);
            $resolvedViewPath = realpath($viewPath);

            if ($resolvedViewPath === false || ! is_file($resolvedViewPath)
                || ! str_starts_with($resolvedViewPath, $resolvedViewsPath.DIRECTORY_SEPARATOR)) {
                throw new TemplateOperationException("Template [$directory] is missing the Blade for [$presentation].");
            }
        }

        if ($directory === 'Base') {
            $catalog = (new UiCatalogRepository(
                $resolvedPath.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang',
                $manifest['identifier'],
            ))->snapshot('en');
            foreach ($manifest['presentations'] as $presentation) {
                $keys = str_starts_with($presentation, 'system.admin.')
                    ? array_merge(
                        self::ADMIN_SHARED_UI_KEYS,
                        str_starts_with($presentation, 'system.admin.media') ? self::MEDIA_METADATA_UI_KEYS : [],
                        self::REQUIRED_BASE_UI_KEYS[$presentation] ?? [],
                    )
                    : self::REQUIRED_BASE_UI_KEYS[$presentation] ?? [];
                foreach ($keys as $key) {
                    if (! array_key_exists($manifest['identifier'].'::'.$key, $catalog->lines)) {
                        throw new TemplateOperationException("Template [$directory] is missing required UI key [$key].");
                    }
                }
            }
        }

        return [
            'directory' => $directory,
            'directory_key' => strtolower($directory),
            'identifier' => $manifest['identifier'],
            'name' => $manifest['name'],
            'manifest_hash' => hash('sha256', $bytes),
            'presentations' => $manifest['presentations'],
            'views_path' => $resolvedViewsPath,
        ];
    }

    private function assertSafeDirectory(string $path, string $templatePath): void
    {
        $resolvedPath = realpath($path);

        if (is_link($path) || $resolvedPath === false || ! is_dir($resolvedPath)
            || ! str_starts_with($resolvedPath, $templatePath.DIRECTORY_SEPARATOR)) {
            throw new TemplateOperationException('Template views directory is unavailable or unsafe.');
        }
    }

    private function assertSafePathComponents(string $basePath, string $relativePath): void
    {
        $currentPath = $basePath;

        foreach (explode(DIRECTORY_SEPARATOR, $relativePath) as $component) {
            $currentPath .= DIRECTORY_SEPARATOR.$component;

            if (is_link($currentPath)) {
                throw new TemplateOperationException('Template Blade path contains a symbolic link.');
            }
        }
    }
}
