<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Modules\Core\Localization\Services\UiCatalogRepository;
use Modules\Core\Template\Enums\CmsPresentation;
use Modules\Core\Template\Exceptions\TemplateOperationException;
use Modules\Core\Template\Models\CmsTemplate;
use Modules\Core\Template\Services\TemplateManifestValidator;
use Modules\Core\Template\Services\TemplatePresentationResolver;

uses(RefreshDatabase::class);

test('Base declares the Media system presentations and their UI keys', function () {
    $manifest = json_decode(file_get_contents(base_path('Templates/Base/template.json')), true, flags: JSON_THROW_ON_ERROR);
    $catalog = (new UiCatalogRepository(base_path('Templates/Base/Resources/lang'), 'base'))->snapshot('en');

    expect(CmsPresentation::SystemAdminMedia->value)->toBe('system.admin.media')
        ->and(CmsPresentation::SystemAdminMediaNew->value)->toBe('system.admin.media.new')
        ->and(CmsPresentation::SystemAdminMediaEdit->value)->toBe('system.admin.media.edit')
        ->and($manifest['presentations'])->toContain('system.admin.media', 'system.admin.media.new', 'system.admin.media.edit')
        ->and(file_exists(base_path('Templates/Base/Resources/views/system/admin/media.blade.php')))->toBeTrue()
        ->and(file_exists(base_path('Templates/Base/Resources/views/system/admin/media/new.blade.php')))->toBeTrue()
        ->and(file_exists(base_path('Templates/Base/Resources/views/system/admin/media/edit.blade.php')))->toBeTrue();

    foreach ([
        'admin.media.title', 'admin.media.create',
        'admin.media.upload', 'admin.media.upload-help', 'admin.media.empty', 'admin.media.file',
        'admin.media.original-file', 'admin.media.sources', 'admin.media.sources-help',
        'admin.media.add-variant', 'admin.media.remove-variant', 'admin.media.breakpoint', 'admin.media.priority',
        'admin.media.source-none', 'admin.media.original', 'admin.media.source-key',
        'admin.media.existing-source', 'admin.media.update-source', 'admin.media.update-source-action',
        'admin.media.delete-source', 'admin.media.delete-source-confirm', 'admin.media.delete-source-confirm-checkbox',
        'admin.media.source-delete-confirm-required', 'admin.media.source-updated', 'admin.media.source-updated-with-warning', 'admin.media.source-deleted',
        'admin.media.source-deleted-with-warning', 'admin.media.variant',
        'admin.media.choose-file', 'admin.media.dropzone-help',
        'admin.media.errors.invalid-sources', 'admin.media.errors.invalid-breakpoint',
        'admin.media.errors.source-occupied',
        'admin.media.errors.invalid-profile', 'admin.media.errors.slot-occupied',
        'admin.media.errors.default-required', 'admin.media.errors.multiple-files', 'admin.media.files',
        'admin.media.profile', 'admin.media.content', 'admin.media.opengraph', 'admin.media.add-file',
        'admin.media.add-file-help', 'admin.media.remove-file', 'admin.media.replace-action',
        'admin.media.remove-action', 'admin.media.file-deleted', 'admin.media.file-deleted-with-warning',
        'admin.media.replaced-with-warning',
        'admin.media.alt', 'admin.media.image-title', 'admin.media.decorative', 'admin.media.decorative-help',
        'admin.media.format', 'admin.media.dimensions', 'admin.media.size', 'admin.media.edit', 'admin.media.delete',
        'admin.media.created', 'admin.media.updated', 'admin.media.replaced', 'admin.media.deleted',
        'admin.media.save', 'admin.media.replace', 'admin.media.replace-help', 'admin.media.current-file',
        'admin.media.delete-confirm', 'admin.media.delete-confirm-checkbox', 'admin.media.delete-confirm-required',
        'admin.media.deleted-with-warning', 'admin.media.language',
        'admin.media.current-language', 'admin.media.search-language',
        'admin.media.preview', 'admin.media.effective-alt', 'admin.media.effective-title', 'admin.media.fallback-from',
        'admin.media.errors.invalid-file', 'admin.media.errors.too-large', 'admin.media.errors.limit-exceeded',
        'admin.media.errors.dimensions',
        'admin.media.errors.alt-required', 'admin.media.errors.alt-must-be-empty', 'admin.media.errors.url-unavailable',
        'admin.media.errors.generic',
    ] as $key) {
        expect(array_key_exists('base::'.$key, $catalog->lines))->toBeTrue("Missing Base UI key [$key].");
    }
});

test('the Base manifest rejects each UI key used by the Media views when it is missing', function () {
    $root = storage_path('framework/testing/media-manifest-'.bin2hex(random_bytes(4)));
    File::copyDirectory(base_path('Templates/Base'), $root.DIRECTORY_SEPARATOR.'Base');
    $catalogPath = $root.DIRECTORY_SEPARATOR.'Base'.DIRECTORY_SEPARATOR.'Resources'.DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.'en.json';
    $catalog = json_decode(file_get_contents($catalogPath), true, flags: JSON_THROW_ON_ERROR);

    $mediaKeys = array_values(array_filter(
        array_keys($catalog),
        fn (string $key) => str_starts_with($key, 'base::admin.media.'),
    ));

    try {
        foreach ($mediaKeys as $key) {
            $mutated = $catalog;
            unset($mutated[$key]);
            file_put_contents($catalogPath, json_encode($mutated, JSON_THROW_ON_ERROR));

            expect(fn () => (new TemplateManifestValidator($root))->presentationSnapshot('Base'))
                ->toThrow(TemplateOperationException::class);
        }
    } finally {
        File::deleteDirectory($root);
    }
});

test('the Base manifest validates and template synchronization accepts the Media presentations', function () {
    $snapshot = (new TemplateManifestValidator(base_path('Templates')))->presentationSnapshot('Base');

    expect($snapshot['presentations'])->toContain('system.admin.media', 'system.admin.media.edit')
        ->and(Artisan::call('cms:template:sync'))->toBe(0);

    $base = CmsTemplate::query()->where('identifier', 'base')->sole();
    $presentation = app(TemplatePresentationResolver::class)->resolve(CmsPresentation::SystemAdminMedia, $base);

    expect($presentation->viewName)->toBe('cms-template-base::system.admin.media')
        ->and(app(TemplatePresentationResolver::class)->resolve(CmsPresentation::SystemAdminMediaEdit, $base)->viewName)
        ->toBe('cms-template-base::system.admin.media.edit');
});

test('the administration navigation guards the Media link by route availability', function () {
    $navbar = file_get_contents(base_path('Templates/Base/Resources/views/system/admin/_navbar.blade.php'));

    expect($navbar)->toContain("@if(Route::has('admin.media.index'))");
});
