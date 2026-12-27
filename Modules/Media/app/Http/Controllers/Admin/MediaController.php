<?php

namespace Modules\Media\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminPresentation;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\Core\Language\Models\Language;
use Modules\Core\Language\Models\LanguageSetting;
use Modules\Core\Template\Enums\CmsPresentation;
use Modules\Media\Enums\MediaProfile;
use Modules\Media\Exceptions\MediaOperationException;
use Modules\Media\Models\Media;
use Modules\Media\Services\MediaManager;
use Modules\Media\Services\MediaUrlGenerator;
use RuntimeException;
use Throwable;

class MediaController extends Controller
{
    public function __construct(
        private readonly MediaManager $media,
        private readonly MediaUrlGenerator $urls,
    ) {}

    public function index(AdminPresentation $presentation): Response
    {
        $defaultLocale = $this->defaultLocale();
        $media = Media::query()->with([
            'translations.language',
            'files' => fn ($query) => $query->orderBy('id'),
        ])->orderByDesc('id')
            ->paginate(config('media.pagination.per_page'))->withQueryString();
        $urls = [];
        $urlWarning = null;

        foreach ($media->getCollection()->flatMap->files as $file) {
            try {
                $urls[$file->id] = $this->urls->url($file);
            } catch (RuntimeException) {
                $urlWarning = $presentation->text('admin.media.errors.url-unavailable');
            }
        }

        $data = [
            'media' => $media,
            'defaultLocale' => $defaultLocale,
            'urls' => $urls,
            'urlWarning' => $urlWarning,
        ];

        return $presentation->render(CmsPresentation::SystemAdminMedia, data: $data);
    }

    public function create(AdminPresentation $presentation): Response
    {
        return $presentation->render(CmsPresentation::SystemAdminMediaNew, data: [
            'languages' => Language::query()->orderBy('id')->get(),
            'defaultLocale' => $this->defaultLocale(),
        ]);
    }

    public function store(Request $request, AdminPresentation $presentation): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'file' => ['required', 'file'],
            'decorative' => ['nullable', 'boolean'],
            'translations' => ['nullable', 'array'],
            'translations.*' => ['array'],
            'translations.*.alt' => ['nullable', 'string', 'max:255'],
            'translations.*.title' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return redirect()->route('admin.media.create')->withInput()->withErrors($validator);
        }

        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            $validator->errors()->add('file', $presentation->text('admin.media.errors.invalid-file'));

            return redirect()->route('admin.media.create')->withInput()->withErrors($validator);
        }

        try {
            $this->media->create(
                $file,
                $request->boolean('decorative'),
                (array) ($request->input('translations') ?? []),
            );
        } catch (MediaOperationException $exception) {
            return $this->failure($presentation, $exception->uiKey(), 'admin.media.create');
        } catch (Throwable $exception) {
            report($exception);

            return $this->failure($presentation, 'admin.media.errors.'.MediaOperationException::GENERIC, 'admin.media.create');
        }

        return redirect()->route('admin.media.index')->with('admin_flash', ['type' => 'success', 'key' => 'admin.media.created']);
    }

    public function edit(int $mediaId, AdminPresentation $presentation): Response
    {
        return $presentation->render(CmsPresentation::SystemAdminMediaEdit, data: $this->editData($mediaId, $presentation));
    }

    public function update(int $mediaId, Request $request, AdminPresentation $presentation): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'decorative' => ['nullable', 'boolean'],
            'translations' => ['nullable', 'array'],
            'translations.*' => ['array'],
            'translations.*.alt' => ['nullable', 'string', 'max:255'],
            'translations.*.title' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return redirect()->route('admin.media.edit', $mediaId)->withInput()->withErrors($validator);
        }

        try {
            $this->media->updateMetadata($mediaId, $request->boolean('decorative'), (array) ($request->input('translations') ?? []));
        } catch (MediaOperationException $exception) {
            return $this->failure($presentation, $exception->uiKey(), 'admin.media.edit', $mediaId);
        } catch (Throwable $exception) {
            report($exception);

            return $this->failure($presentation, 'admin.media.errors.'.MediaOperationException::GENERIC, 'admin.media.edit', $mediaId);
        }

        return redirect()->route('admin.media.edit', $mediaId)->with('admin_flash', ['type' => 'success', 'key' => 'admin.media.updated']);
    }

    public function addFile(int $mediaId, Request $request, AdminPresentation $presentation): RedirectResponse
    {
        $values = $request->validate(['profile' => ['required', Rule::enum(MediaProfile::class)], 'file' => ['required', 'file']]);
        try {
            $this->media->addFile($mediaId, MediaProfile::from($values['profile']), $values['file']);
        } catch (MediaOperationException $exception) {
            return $this->failure($presentation, $exception->uiKey(), 'admin.media.edit', $mediaId);
        } catch (ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return $this->failure($presentation, 'admin.media.errors.generic', 'admin.media.edit', $mediaId);
        }

        return redirect()->route('admin.media.edit', $mediaId)->with('admin_flash', ['type' => 'success', 'key' => 'admin.media.updated']);
    }

    public function deleteFile(int $mediaId, int $fileId, Request $request, AdminPresentation $presentation): RedirectResponse
    {
        $request->validate(['confirm_delete' => ['accepted']]);
        try {
            $cleaned = $this->media->deleteFile($mediaId, $fileId);
        } catch (MediaOperationException $exception) {
            return $this->failure($presentation, $exception->uiKey(), 'admin.media.edit', $mediaId);
        } catch (ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return $this->failure($presentation, 'admin.media.errors.generic', 'admin.media.edit', $mediaId);
        }

        return redirect()->route('admin.media.edit', $mediaId)->with('admin_flash', [
            'type' => $cleaned ? 'success' : 'warning',
            'key' => $cleaned ? 'admin.media.file-deleted' : 'admin.media.file-deleted-with-warning',
        ]);
    }

    public function replace(int $mediaId, Request $request, AdminPresentation $presentation, ?int $fileId = null): RedirectResponse
    {
        $validator = Validator::make($request->all(), ['file' => ['required', 'file']]);

        if ($validator->fails()) {
            return redirect()->route('admin.media.edit', $mediaId)->withInput()->withErrors($validator);
        }

        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            $validator->errors()->add('file', $presentation->text('admin.media.errors.invalid-file'));

            return redirect()->route('admin.media.edit', $mediaId)->withInput()->withErrors($validator);
        }

        try {
            if ($fileId === null) {
                $this->media->replace($mediaId, $file);
            } else {
                $this->media->replaceFile($mediaId, $fileId, $file);
            }
        } catch (MediaOperationException $exception) {
            return $this->failure($presentation, $exception->uiKey(), 'admin.media.edit', $mediaId);
        } catch (ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return $this->failure($presentation, 'admin.media.errors.'.MediaOperationException::GENERIC, 'admin.media.edit', $mediaId);
        }

        return redirect()->route('admin.media.edit', $mediaId)->with('admin_flash', [
            'type' => $this->media->cleanupPending() ? 'warning' : 'success',
            'key' => $this->media->cleanupPending() ? 'admin.media.replaced-with-warning' : 'admin.media.replaced',
        ]);
    }

    public function delete(int $mediaId, Request $request, AdminPresentation $presentation): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'confirm_delete' => ['accepted'],
        ], [
            'confirm_delete.accepted' => $presentation->text('admin.media.delete-confirm-required'),
        ]);

        if ($validator->fails()) {
            return redirect()->route('admin.media.edit', $mediaId)->withInput()->withErrors($validator);
        }

        try {
            $cleaned = $this->media->delete($mediaId);
        } catch (MediaOperationException $exception) {
            return $this->failure($presentation, $exception->uiKey(), 'admin.media.index');
        } catch (Throwable $exception) {
            report($exception);

            return $this->failure($presentation, 'admin.media.errors.'.MediaOperationException::GENERIC, 'admin.media.index');
        }

        return redirect()->route('admin.media.index')->with('admin_flash', [
            'type' => $cleaned ? 'success' : 'warning',
            'key' => $cleaned ? 'admin.media.deleted' : 'admin.media.deleted-with-warning',
        ]);
    }

    /** @return array<string, mixed> */
    private function editData(int $mediaId, AdminPresentation $presentation): array
    {
        $defaultLocale = $this->defaultLocale();
        $media = Media::query()->with(['translations.language', 'files'])->findOrFail($mediaId);
        $languages = Language::query()->orderBy('id')->get();
        $previews = $languages->mapWithKeys(
            fn (Language $language) => [$language->id => $media->localizedDetails($language->locale, $defaultLocale)],
        )->all();
        $default = $media->files->where('profile', 'content')->firstWhere('variant_key', 'default');
        $urls = [];
        $urlWarning = null;

        foreach ($media->files as $file) {
            try {
                $urls[$file->id] = $this->urls->url($file);
            } catch (RuntimeException) {
                $urlWarning = $presentation->text('admin.media.errors.url-unavailable');
            }
        }

        return [
            'media' => $media,
            'languages' => $languages,
            'defaultLocale' => $defaultLocale,
            'previews' => $previews,
            'url' => $urls[$default?->id] ?? null,
            'urls' => $urls,
            'urlWarning' => $urlWarning,
        ];
    }

    private function defaultLocale(): string
    {
        return LanguageSetting::query()->with('frontendDefaultLanguage')->findOrFail(1)->frontendDefaultLanguage->locale;
    }

    private function failure(AdminPresentation $presentation, string $uiKey, string $route, ?int $mediaId = null): RedirectResponse
    {
        $redirect = redirect()->route($route, $mediaId === null ? [] : ['media' => $mediaId]);

        return $redirect->withInput()->withErrors(['operation' => $presentation->text($uiKey)]);
    }
}
