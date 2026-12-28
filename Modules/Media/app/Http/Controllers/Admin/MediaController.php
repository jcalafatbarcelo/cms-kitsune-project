<?php

namespace Modules\Media\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminPresentation;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\Rule;
use Modules\Core\Language\Models\Language;
use Modules\Core\Language\Models\LanguageSetting;
use Modules\Core\Template\Enums\CmsPresentation;
use Modules\Media\Enums\MediaProfile;
use Modules\Media\Enums\MediaSourceKey;
use Modules\Media\Exceptions\MediaOperationException;
use Modules\Media\Models\Media;
use Modules\Media\Models\MediaSource;
use Modules\Media\Services\MediaManager;
use Modules\Media\Services\MediaOptionResolver;
use Modules\Media\Services\MediaUrlGenerator;
use RuntimeException;
use Throwable;

class MediaController extends Controller
{
    public function __construct(
        private readonly MediaManager $media,
        private readonly MediaUrlGenerator $urls,
        private readonly MediaOptionResolver $options,
    ) {}

    public function options(): JsonResponse
    {
        try {
            $media = $this->options->options($this->defaultLocale());
        } catch (RuntimeException) {
            $media = [];
        }

        return response()->json(['media' => $media]);
    }

    public function index(AdminPresentation $presentation): Response
    {
        $defaultLocale = $this->defaultLocale();
        $media = Media::query()->with([
            'translations.language',
            'sources.files' => fn ($query) => $query->orderBy('id'),
        ])->orderByDesc('id')
            ->paginate(config('media.pagination.per_page'))->withQueryString();
        $urls = [];
        $urlWarning = null;

        $files = $media->getCollection()
            ->flatMap(fn (Media $item) => $item->sources->flatMap->files);

        foreach ($files as $file) {
            try {
                $urls[$file->id] = $this->urls->url($file);
            } catch (RuntimeException) {
                $urlWarning = $this->mediaText($presentation, 'admin.media.errors.url-unavailable');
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
            'sourceOptions' => $this->sourceOptions(),
            'uploadHelp' => $this->mediaText($presentation, 'admin.media.upload-help'),
        ]);
    }

    public function store(Request $request, AdminPresentation $presentation): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'file' => ['required', 'file'],
            'sources' => ['nullable', 'array'],
            'sources.*' => ['array'],
            'decorative' => ['nullable', 'boolean'],
            'translations' => ['nullable', 'array'],
            'translations.*' => ['array'],
            'translations.*.alt' => ['nullable', 'string', 'max:255'],
            'translations.*.title' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return redirect()->route('admin.media.create')
                ->withInput()
                ->withErrors($this->normalizeCreateErrors($validator->errors(), $presentation));
        }

        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            $validator->errors()->add('file', $this->mediaText($presentation, 'admin.media.errors.invalid-file'));

            return redirect()->route('admin.media.create')->withInput()->withErrors($validator);
        }

        $rawSources = $request->input('sources', []);
        if ($rawSources === null) {
            $rawSources = [];
        }

        if (! is_array($rawSources)) {
            $validator->errors()->add('sources', $this->mediaText($presentation, 'admin.media.errors.invalid-sources'));

            return redirect()->route('admin.media.create')->withInput()->withErrors($validator);
        }

        $sourceBlocks = [];
        foreach (array_keys($rawSources) as $index) {
            $meta = is_array($rawSources[$index] ?? null) ? $rawSources[$index] : [];
            $upload = $request->file('sources.'.$index.'.file');

            if ($upload === null || ($upload instanceof UploadedFile && $upload->getError() === UPLOAD_ERR_NO_FILE)) {
                continue;
            }

            $sourceBlocks[$index] = [
                'breakpoint' => $meta['breakpoint'] ?? null,
                'file' => $upload,
            ];
        }

        try {
            $this->media->create(
                $file,
                $request->boolean('decorative'),
                (array) ($request->input('translations') ?? []),
                $sourceBlocks,
            );
        } catch (MediaOperationException $exception) {
            return $this->creationFailure($presentation, $exception->uiKey(), $exception->field() ?? 'operation');
        } catch (Throwable $exception) {
            report($exception);

            return $this->creationFailure($presentation, 'admin.media.errors.'.MediaOperationException::GENERIC, 'operation');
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
        $validator = Validator::make($request->all(), [
            'profile' => ['required', Rule::enum(MediaProfile::class)],
            'file' => ['required', 'file'],
            'source_key' => ['nullable', 'string'],
        ]);

        if ($validator->fails()) {
            $errors = new MessageBag;
            foreach ($validator->errors()->keys() as $key) {
                $errors->add($key, $this->mediaText($presentation, match ($key) {
                    'file' => 'admin.media.errors.invalid-file',
                    'source_key' => 'admin.media.errors.invalid-breakpoint',
                    default => 'admin.media.errors.invalid-profile',
                }));
            }

            return redirect()->route('admin.media.edit', $mediaId)->withInput()->withErrors($errors);
        }

        $values = $validator->validated();

        try {
            $this->media->addFile(
                $mediaId,
                MediaProfile::from($values['profile']),
                $values['file'],
                $request->input('source_key'),
            );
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

    public function updateSource(int $mediaId, int $sourceId, Request $request, AdminPresentation $presentation): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'breakpoint' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            return $this->failure($presentation, 'admin.media.errors.invalid-breakpoint', 'admin.media.edit', $mediaId);
        }

        try {
            $this->media->updateSource(
                $mediaId,
                $sourceId,
                (string) $request->input('breakpoint'),
            );
        } catch (MediaOperationException $exception) {
            return $this->failure($presentation, $exception->uiKey(), 'admin.media.edit', $mediaId);
        } catch (ModelNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return $this->failure($presentation, 'admin.media.errors.generic', 'admin.media.edit', $mediaId);
        }

        $cleanupPending = $this->media->cleanupPending();

        return redirect()->route('admin.media.edit', $mediaId)->with('admin_flash', [
            'type' => $cleanupPending ? 'warning' : 'success',
            'key' => $cleanupPending ? 'admin.media.source-updated-with-warning' : 'admin.media.source-updated',
        ]);
    }

    public function deleteSource(int $mediaId, int $sourceId, Request $request, AdminPresentation $presentation): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'confirm_delete' => ['accepted'],
        ], [
            'confirm_delete.accepted' => $this->mediaText($presentation, 'admin.media.source-delete-confirm-required'),
        ]);

        if ($validator->fails()) {
            return redirect()->route('admin.media.edit', $mediaId)->withInput()->withErrors($validator);
        }

        try {
            $cleaned = $this->media->deleteSource($mediaId, $sourceId);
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
            'key' => $cleaned ? 'admin.media.source-deleted' : 'admin.media.source-deleted-with-warning',
        ]);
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
            $validator->errors()->add('file', $this->mediaText($presentation, 'admin.media.errors.invalid-file'));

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
            'confirm_delete.accepted' => $this->mediaText($presentation, 'admin.media.delete-confirm-required'),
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
        $media = Media::query()->with([
            'translations.language',
            'sources.files' => fn ($query) => $query->orderBy('id'),
        ])->findOrFail($mediaId);
        $languages = Language::query()->orderBy('id')->get();
        $previews = $languages->mapWithKeys(
            fn (Language $language) => [$language->id => $media->localizedDetails($language->locale, $defaultLocale)],
        )->all();
        $sources = $media->sources->sortBy(fn (MediaSource $source) => sprintf(
            '%d-%d-%010d-%010d',
            $source->profile === MediaProfile::Content->value ? 0 : 1,
            $source->isDefault() ? 0 : 1,
            (int) ($source->priority ?? 0),
            $source->id,
        ))->values();
        $default = $sources->first(fn (MediaSource $source) => $source->profile === 'content' && $source->key === 'default');
        $defaultFile = $default?->files->sortBy('id')->first();
        $urls = [];
        $urlWarning = null;

        foreach ($sources->flatMap->files as $file) {
            try {
                $urls[$file->id] = $this->urls->url($file);
            } catch (RuntimeException) {
                $urlWarning = $this->mediaText($presentation, 'admin.media.errors.url-unavailable');
            }
        }

        return [
            'media' => $media,
            'sources' => $sources,
            'languages' => $languages,
            'defaultLocale' => $defaultLocale,
            'previews' => $previews,
            'url' => $urls[$defaultFile?->id] ?? null,
            'urls' => $urls,
            'urlWarning' => $urlWarning,
            'sourceOptions' => $this->sourceOptions($sources),
        ];
    }

    /** @param Collection<int, MediaSource>|null $sources */
    private function sourceOptions(?Collection $sources = null): array
    {
        return array_map(function (MediaSourceKey $key) use ($sources): array {
            $existing = $sources?->first(
                fn (MediaSource $source) => $source->profile === MediaProfile::Content->value
                    && $source->key === $key->value,
            );

            return [
                'value' => $key->value,
                'mediaQuery' => $key->mediaQuery(),
                'existing' => $existing !== null,
            ];
        }, MediaSourceKey::contentOptions());
    }

    private function defaultLocale(): string
    {
        return LanguageSetting::query()->with('frontendDefaultLanguage')->findOrFail(1)->frontendDefaultLanguage->locale;
    }

    /** @return array<string, string> */
    private function limitReplacements(): array
    {
        return [
            ':files' => (string) (int) config('media.limits.files'),
            ':total_size' => $this->formatBytes((int) config('media.limits.total_bytes')),
            ':file_size' => $this->formatBytes((int) config('media.limits.file_bytes')),
        ];
    }

    private function mediaText(AdminPresentation $presentation, string $key): string
    {
        return strtr($presentation->text($key), $this->limitReplacements());
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) {
            return $this->trimNumber($bytes / (1024 * 1024)).' MiB';
        }

        if ($bytes >= 1024) {
            return $this->trimNumber($bytes / 1024).' KiB';
        }

        return $bytes.' B';
    }

    private function trimNumber(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    private function failure(AdminPresentation $presentation, string $uiKey, string $route, ?int $mediaId = null): RedirectResponse
    {
        $redirect = redirect()->route($route, $mediaId === null ? [] : ['media' => $mediaId]);

        return $redirect->withInput()->withErrors(['operation' => $this->mediaText($presentation, $uiKey)]);
    }

    private function creationFailure(AdminPresentation $presentation, string $uiKey, string $field): RedirectResponse
    {
        return redirect()->route('admin.media.create')
            ->withInput()
            ->withErrors([$field => $this->mediaText($presentation, $uiKey)]);
    }

    private function normalizeCreateErrors(MessageBag $errors, AdminPresentation $presentation): MessageBag
    {
        $normalized = new MessageBag;

        foreach ($errors->toArray() as $key => $messages) {
            if ($key === 'file') {
                $normalized->add('file', $this->mediaText($presentation, 'admin.media.errors.invalid-file'));

                continue;
            }

            if ($key === 'sources' || str_starts_with($key, 'sources.')) {
                $normalized->add('sources', $this->mediaText($presentation, 'admin.media.errors.invalid-sources'));

                continue;
            }

            foreach ($messages as $message) {
                $normalized->add($key, $message);
            }
        }

        return $normalized;
    }
}
