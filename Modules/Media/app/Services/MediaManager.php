<?php

namespace Modules\Media\Services;

use App\Services\Admin\AdminAuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Core\Language\Models\Language;
use Modules\Core\Language\Models\LanguageSetting;
use Modules\Media\Enums\MediaFormat;
use Modules\Media\Enums\MediaProfile;
use Modules\Media\Enums\MediaSourceKey;
use Modules\Media\Exceptions\MediaOperationException;
use Modules\Media\Models\Media;
use Modules\Media\Models\MediaFile;
use Modules\Media\Models\MediaSource;
use Modules\Media\Models\MediaTranslation;
use Modules\Media\Support\StoredMediaFile;
use Modules\Media\Support\ValidatedMediaFile;
use Throwable;

class MediaManager
{
    private bool $cleanupPending = false;

    public function __construct(
        private readonly MediaFileValidator $validator,
        private readonly MediaStorage $storage,
        private readonly AdminAuditLogger $audit,
    ) {}

    public function cleanupPending(): bool
    {
        return $this->cleanupPending;
    }

    /**
     * @param  array<string, array{alt?: string|null, title?: string|null}>  $translations
     * @param  array<int|string, array{breakpoint?: mixed, file?: mixed}>  $sourceBlocks
     */
    public function create(UploadedFile $upload, bool $isDecorative, array $translations, array $sourceBlocks = []): Media
    {
        $this->requireTopLevel();
        $this->cleanupPending = false;

        $original = $this->validateCreateFile($upload, 'file');
        $plannedDefault = [
            'key' => MediaSourceKey::Default,
            'priority' => null,
            'files' => [['upload' => $upload, 'validated' => $original]],
        ];

        $plannedSources = [];
        $blocks = $sourceBlocks;

        foreach ($blocks as $index => $block) {
            $field = 'sources.'.$index;

            if (! is_array($block)) {
                throw (new MediaOperationException(MediaOperationException::INVALID_SOURCES, 'The source block is not valid.'))
                    ->forField('sources');
            }

            $blockUpload = $block['file'] ?? null;
            if (! $blockUpload instanceof UploadedFile) {
                throw (new MediaOperationException(MediaOperationException::INVALID_FILE, 'The uploaded source file is not a valid file.'))
                    ->forField($field.'.file');
            }

            $rawKey = $block['breakpoint'] ?? null;
            $key = is_string($rawKey) ? MediaSourceKey::tryFrom($rawKey) : null;
            if ($key === null || ! ($key->isBreakpoint() || $key->isNone())) {
                throw (new MediaOperationException(MediaOperationException::INVALID_BREAKPOINT, 'The source breakpoint is not supported.'))
                    ->forField($field.'.breakpoint');
            }

            $priority = $key->defaultPriority();
            $validated = $this->validateCreateFile($blockUpload, $field.'.file');

            if (isset($plannedSources[$key->value])) {
                $existing = $plannedSources[$key->value];
                foreach ($existing['files'] as $file) {
                    if ($file['validated']->format === $validated->format) {
                        throw (new MediaOperationException(MediaOperationException::SLOT_OCCUPIED, 'This format is already present in the source.'))
                            ->forField($field.'.file');
                    }
                }
                $plannedSources[$key->value]['files'][] = ['upload' => $blockUpload, 'validated' => $validated];

                continue;
            }

            $plannedSources[$key->value] = [
                'key' => $key,
                'priority' => $priority,
                'files' => [['upload' => $blockUpload, 'validated' => $validated]],
            ];
        }

        $plannedGroups = [$plannedDefault, ...array_values($plannedSources)];
        $plannedFiles = [];
        foreach ($plannedGroups as $group) {
            foreach ($group['files'] as $file) {
                $plannedFiles[] = [
                    'upload' => $file['upload'],
                    'validated' => $file['validated'],
                    'key' => $group['key'],
                ];
            }
        }

        $totalBytes = array_sum(array_map(fn (array $row): int => $row['validated']->size, $plannedFiles));
        $this->assertStaticCapacity(count($plannedFiles), $totalBytes, $blocks !== [] ? 'sources' : 'file');

        $publicId = strtolower((string) Str::ulid());
        $stored = [];

        try {
            foreach ($plannedFiles as $row) {
                $stored[] = $this->storage->store(
                    $row['upload'],
                    $publicId,
                    MediaProfile::Content,
                    $row['key'],
                    $row['validated']->format,
                );
            }

            return DB::transaction(function () use ($plannedGroups, $stored, $isDecorative, $translations, $publicId, $totalBytes) {
                $settings = LanguageSetting::query()->findOrFail(1);
                $languages = $this->languages();
                $metadata = $this->collectTranslations($translations, $languages, $isDecorative);
                $this->requireDefaultAlt($metadata, (int) $settings->frontend_default_language_id, $isDecorative);

                $media = Media::query()->create([
                    'public_id' => $publicId,
                    'is_decorative' => $isDecorative,
                ]);

                foreach ($metadata as $languageId => $values) {
                    MediaTranslation::query()->create([
                        'media_id' => $media->id,
                        'language_id' => $languageId,
                        'alt' => $values['alt'],
                        'title' => $values['title'],
                    ]);
                }

                $this->assertCapacity((int) $media->id, $totalBytes, additionalCount: count($stored));

                $storedIndex = 0;
                foreach ($plannedGroups as $group) {
                    $source = MediaSource::query()->create([
                        'media_id' => $media->id,
                        'profile' => MediaProfile::Content->value,
                        'key' => $group['key']->value,
                        'priority' => $group['priority'],
                    ]);

                    foreach ($group['files'] as $file) {
                        $this->createFile($source, $file['validated'], $stored[$storedIndex]);
                        $storedIndex++;
                    }
                }

                $this->audit->record('media.create', 'media', $media->id, null, $this->state($media->fresh()));

                return $media;
            }, attempts: 5);
        } catch (Throwable $exception) {
            $this->cleanupCreationFiles($stored);

            throw $exception;
        }
    }

    /** @param array<string, array{alt?: string|null, title?: string|null}> $translations */
    public function updateMetadata(int $mediaId, bool $isDecorative, array $translations): Media
    {
        return DB::transaction(function () use ($mediaId, $isDecorative, $translations) {
            $media = Media::query()->lockForUpdate()->findOrFail($mediaId);
            $settings = LanguageSetting::query()->findOrFail(1);
            $metadata = $this->collectTranslations($translations, $this->languages(), $isDecorative);
            $before = $this->state($media);

            if ($isDecorative) {
                MediaTranslation::query()->where('media_id', $media->id)->update(['alt' => '']);
            }

            foreach ($metadata as $languageId => $values) {
                MediaTranslation::query()->updateOrCreate(
                    ['media_id' => $media->id, 'language_id' => $languageId],
                    ['alt' => $values['alt'], 'title' => $values['title']],
                );
            }

            $this->requireDefaultAlt($metadata, (int) $settings->frontend_default_language_id, $isDecorative, $media->id);
            $media->update(['is_decorative' => $isDecorative]);

            $after = $this->state($media->fresh());

            if ($before !== $after) {
                $this->audit->record('media.update', 'media', $media->id, $before, $after);
            }

            return $media->fresh();
        }, attempts: 5);
    }

    public function replace(int $mediaId, UploadedFile $upload): MediaFile
    {
        $this->requireTopLevel();
        $this->cleanupPending = false;

        return MediaLock::run($mediaId, fn (MediaLock $lease) => $this->replaceLocked($mediaId, $upload, $lease));
    }

    public function replaceFile(int $mediaId, int $fileId, UploadedFile $upload): MediaFile
    {
        $this->requireTopLevel();
        $this->cleanupPending = false;

        return MediaLock::run($mediaId, fn (MediaLock $lease) => $this->replaceLocked($mediaId, $upload, $lease, $fileId));
    }

    private function replaceLocked(int $mediaId, UploadedFile $upload, MediaLock $lease, ?int $fileId = null): MediaFile
    {
        $validated = $this->validator->validate($upload);
        $media = Media::query()->findOrFail($mediaId);
        $existing = $fileId === null ? $this->slotFile($mediaId) : $this->findFileInMedia($mediaId, $fileId);

        if ($existing === null) {
            throw new MediaOperationException(MediaOperationException::INVALID_FILE, 'The media has no replaceable file.');
        }

        $source = $existing->source;
        $profile = MediaProfile::from($source->profile);
        $sourceKey = MediaSourceKey::from($source->key);
        $sameSlot = $existing->format === $validated->format->value;
        $targetKey = $sameSlot
            ? $existing->storage_key
            : $this->storage->key($media->public_id, $profile, $sourceKey, $validated->format);

        $this->assertReplaceSlot($source, $validated, $existing);
        $this->assertCapacity((int) $media->id, $validated->size, (int) $existing->id);

        $lease->renew();
        $staged = $this->storage->store(
            $upload, $media->public_id, $profile, $sourceKey, $validated->format,
            diskName: $existing->storage_disk, key: '.staging/'.bin2hex(random_bytes(24)),
        );
        $publicationStarted = false;
        $previousContents = null;
        try {
            $lease->renew();
            $file = DB::transaction(function () use ($mediaId, $fileId, $validated, $staged, $targetKey, $existing, $source, $lease, $sameSlot, &$publicationStarted, &$previousContents) {
                $media = Media::query()->lockForUpdate()->findOrFail($mediaId);
                $file = $this->findFileInMedia($mediaId, $existing->id, lock: true);
                $currentSource = MediaSource::query()->whereKey($file->source_id)->lockForUpdate()->firstOrFail();
                $lease->renew();

                if ($file->version !== $existing->version
                    || $file->storage_key !== $existing->storage_key
                    || $currentSource->key !== $source->key
                    || $currentSource->profile !== $source->profile) {
                    throw new MediaOperationException(MediaOperationException::STALE_FILE);
                }

                $this->assertCapacity((int) $media->id, $validated->size, (int) $file->id);
                $this->assertReplaceSlot($currentSource, $validated, $file);
                $before = $fileId === null ? $this->state($media) : $this->fileState($file, $currentSource);
                if ($sameSlot) {
                    $previousContents = $this->storage->get($existing->storage_disk, $targetKey);
                }
                $lease->renew();
                $publicationStarted = true;
                $this->storage->publish($staged, $targetKey);

                $file->update([
                    'format' => $validated->format->value,
                    'mime_type' => $validated->mimeType,
                    'width' => $validated->width,
                    'height' => $validated->height,
                    'size' => $validated->size,
                    'storage_disk' => $staged->disk,
                    'storage_key' => $targetKey,
                    'checksum' => $validated->checksum,
                    'version' => $file->version + 1,
                    'original_name' => $validated->originalName,
                ]);
                $file->setRelation('source', $currentSource);

                if ($fileId === null) {
                    $this->audit->record('media.replace', 'media', $media->id, $before, $this->state(Media::query()->findOrFail($mediaId)));
                } else {
                    $this->audit->record('media.file.replace', 'media', $media->id, $before, $this->fileState($file, $currentSource));
                }

                return $file->fresh(['source']);
            });
        } catch (Throwable $exception) {
            if ($publicationStarted) {
                try {
                    DB::transaction(function () use ($existing, $targetKey, $previousContents, $sameSlot, $lease) {
                        Media::query()->lockForUpdate()->find($existing->source?->media_id);
                        $current = MediaFile::query()->lockForUpdate()->find($existing->id);
                        if ($current?->version === $existing->version && $current->storage_key === $existing->storage_key
                            && ($sameSlot || ! MediaFile::query()->where('storage_disk', $existing->storage_disk)->where('storage_key', $targetKey)->exists())) {
                            $lease->renew();
                            $this->compensateReplacement($existing->storage_disk, $targetKey, $previousContents, $sameSlot);
                        }
                    });
                } catch (Throwable) {
                    $this->markCleanupPending();
                }
            }

            throw $exception;
        } finally {
            $this->storage->delete($staged->disk, $staged->key);
        }

        if (! $sameSlot) {
            $this->deletePreviousFile($mediaId, $existing, $lease);
        }

        return $file;
    }

    private function deletePreviousFile(int $mediaId, MediaFile $existing, MediaLock $lease): void
    {
        if (! $lease->tryRenew()) {
            $this->markCleanupPending();

            return;
        }

        try {
            DB::transaction(function () use ($mediaId, $existing) {
                Media::query()->lockForUpdate()->find($mediaId);

                if (MediaFile::query()->where('storage_disk', $existing->storage_disk)->where('storage_key', $existing->storage_key)->exists()) {
                    return;
                }

                if (! $this->storage->delete($existing->storage_disk, $existing->storage_key)) {
                    $this->markCleanupPending();
                }
            });
        } catch (Throwable) {
            $this->markCleanupPending();
        }
    }

    private function markCleanupPending(): void
    {
        $this->cleanupPending = true;
        Log::warning('Media post-commit cleanup pending.');
    }

    private function assertReplaceSlot(MediaSource $source, ValidatedMediaFile $upload, MediaFile $existing): void
    {
        $occupied = MediaFile::query()
            ->where('source_id', $source->id)
            ->where('id', '!=', $existing->id)
            ->where('format', $upload->format->value)
            ->exists();

        if ($occupied) {
            throw new MediaOperationException(MediaOperationException::SLOT_OCCUPIED, 'This format is already present in the source.');
        }
    }

    private function validateCreateFile(UploadedFile $upload, string $field): ValidatedMediaFile
    {
        try {
            return $this->validator->validate($upload);
        } catch (MediaOperationException $exception) {
            throw $exception->field() === null ? $exception->forField($field) : $exception;
        }
    }

    /** @param array<int, StoredMediaFile> $stored */
    private function cleanupCreationFiles(array $stored): void
    {
        foreach ($stored as $file) {
            if (! $this->storage->delete($file->disk, $file->key)) {
                Log::warning('Media creation cleanup failed.', ['disk' => $file->disk]);
            }
        }
    }

    public function addFile(
        int $mediaId,
        MediaProfile $profile,
        UploadedFile $upload,
        MediaSourceKey|string|null $breakpoint = null,
        mixed $priority = null,
    ): MediaFile {
        $this->requireTopLevel();
        $this->cleanupPending = false;

        return MediaLock::run($mediaId, function (MediaLock $lease) use ($mediaId, $profile, $upload, $breakpoint) {
            $media = Media::query()->findOrFail($mediaId);
            $key = $this->resolveSourceKey($profile, $breakpoint);
            $validated = $this->validator->validate($upload);
            $planned = $this->planAddFileTarget($media, $profile, $key, $validated);
            $this->assertCapacity($mediaId, $validated->size);
            $targetKey = $this->storage->key($media->public_id, $profile, $key, $validated->format);
            $lease->renew();
            $stage = $this->storage->store(
                $upload,
                $media->public_id,
                $profile,
                $key,
                $validated->format,
                key: '.staging/'.bin2hex(random_bytes(24)),
            );
            $publishing = false;
            try {
                return DB::transaction(function () use ($mediaId, $profile, $key, $validated, $stage, $targetKey, $planned, $lease, &$publishing) {
                    $media = Media::query()->lockForUpdate()->findOrFail($mediaId);
                    $lease->renew();
                    $current = $this->planAddFileTarget($media, $profile, $key, $validated);
                    if ($current['source_id'] !== $planned['source_id'] || $current['priority'] !== $planned['priority']) {
                        throw new MediaOperationException(MediaOperationException::STALE_FILE);
                    }
                    $this->assertCapacity($mediaId, $validated->size);
                    $source = $current['source_id'] !== null
                        ? MediaSource::query()->findOrFail($current['source_id'])
                        : MediaSource::query()->create([
                            'media_id' => $media->id,
                            'profile' => $profile->value,
                            'key' => $key->value,
                            'priority' => $current['priority'],
                        ]);
                    $publishing = true;
                    $this->storage->publish($stage, $targetKey);
                    $file = $this->createFile($source, $validated, new StoredMediaFile($stage->disk, $targetKey));
                    $this->audit->record('media.file.add', 'media', $mediaId, null, $this->fileState($file, $source));

                    return $file;
                });
            } catch (Throwable $exception) {
                if ($publishing) {
                    $this->cleanUnused($mediaId, $stage->disk, $targetKey, $lease);
                }
                throw $exception;
            } finally {
                $this->storage->delete($stage->disk, $stage->key);
            }
        });
    }

    /**
     * @return array{source_id: int|null, priority: int|null}
     */
    private function planAddFileTarget(
        Media $media,
        MediaProfile $profile,
        MediaSourceKey $key,
        ValidatedMediaFile $validated,
    ): array {
        $source = MediaSource::query()
            ->where('media_id', $media->id)
            ->where('profile', $profile->value)
            ->where('key', $key->value)
            ->first();

        if ($key === MediaSourceKey::Default) {
            if ($source !== null && $source->files()->exists()) {
                throw new MediaOperationException(MediaOperationException::SLOT_OCCUPIED, 'The default source already has its file.');
            }

            return ['source_id' => $source?->id, 'priority' => null];
        }

        if ($source !== null) {
            if ($source->files()->where('format', $validated->format->value)->exists()) {
                throw new MediaOperationException(MediaOperationException::SLOT_OCCUPIED, 'This format is already present in the source.');
            }

            return ['source_id' => $source->id, 'priority' => $source->priority];
        }

        return ['source_id' => null, 'priority' => $key->defaultPriority()];
    }

    public function updateSource(
        int $mediaId,
        int $sourceId,
        MediaSourceKey|string $breakpoint,
        mixed $priority = null,
    ): MediaSource {
        $this->requireTopLevel();
        $this->cleanupPending = false;

        $newKey = $breakpoint instanceof MediaSourceKey ? $breakpoint : MediaSourceKey::tryFrom($breakpoint);
        if ($newKey === null || $newKey->isDefault() || ! ($newKey->isBreakpoint() || $newKey->isNone())) {
            throw (new MediaOperationException(MediaOperationException::INVALID_BREAKPOINT, 'The source breakpoint is not supported.'))
                ->forField('breakpoint');
        }

        return MediaLock::run($mediaId, function (MediaLock $lease) use ($mediaId, $sourceId, $newKey) {
            $copied = [];
            $originals = [];
            try {
                $source = DB::transaction(function () use ($mediaId, $sourceId, $newKey, $lease, &$copied, &$originals) {
                    $media = Media::query()->lockForUpdate()->findOrFail($mediaId);
                    $source = MediaSource::query()->where('media_id', $mediaId)->lockForUpdate()->findOrFail($sourceId);
                    $lease->renew();

                    if ($source->isDefault()) {
                        throw new MediaOperationException(MediaOperationException::DEFAULT_REQUIRED, 'The default source can only be replaced.');
                    }
                    if ($source->profile !== MediaProfile::Content->value) {
                        throw new MediaOperationException(MediaOperationException::INVALID_BREAKPOINT, 'The profile does not admit this source.');
                    }

                    $resolvedPriority = $newKey->defaultPriority();
                    $before = $this->sourceState($source);
                    $changingKey = $newKey->value !== $source->key;

                    if ($changingKey) {
                        $occupied = MediaSource::query()
                            ->where('media_id', $mediaId)
                            ->where('profile', $source->profile)
                            ->where('key', $newKey->value)
                            ->whereKeyNot($source->id)
                            ->exists();
                        if ($occupied) {
                            throw new MediaOperationException(MediaOperationException::SOURCE_OCCUPIED, 'The breakpoint already has a source.');
                        }
                    }

                    if ($changingKey) {
                        $source->load('files');
                        $profile = MediaProfile::from($source->profile);
                        $newStorageKeys = [];
                        foreach ($source->files->sortBy('id') as $file) {
                            $newStorageKey = $this->storage->key($media->public_id, $profile, $newKey, MediaFormat::from($file->format));
                            if ($newStorageKey === $file->storage_key) {
                                continue;
                            }
                            $copied[] = ['disk' => $file->storage_disk, 'key' => $newStorageKey];
                            if (! $this->storage->copy($file->storage_disk, $file->storage_key, $newStorageKey)) {
                                throw new MediaOperationException(MediaOperationException::GENERIC, 'The source files could not be copied.');
                            }
                            $originals[] = ['disk' => $file->storage_disk, 'key' => $file->storage_key];
                            $newStorageKeys[$file->id] = $newStorageKey;
                        }
                        foreach ($newStorageKeys as $fileId => $storageKey) {
                            MediaFile::query()->whereKey($fileId)->update(['storage_key' => $storageKey]);
                        }
                    }

                    $source->update(['key' => $newKey->value, 'priority' => $resolvedPriority]);
                    $source->refresh();
                    $after = $this->sourceState($source);

                    if ($before !== $after) {
                        $this->audit->record('media.source.update', 'media', $mediaId, $before, $after);
                    }

                    return $source;
                });
            } catch (Throwable $exception) {
                $persisted = MediaSource::query()
                    ->where('media_id', $mediaId)
                    ->whereKey($sourceId)
                    ->where('key', $newKey->value)
                    ->exists();

                if ($persisted) {
                    $this->cleanupSourceFiles($originals, $lease);
                } else {
                    $this->cleanupSourceFiles(array_reverse($copied), $lease);
                }

                throw $exception;
            }

            $this->cleanupSourceFiles($originals, $lease);

            return $source;
        });
    }

    /** @param array<int, array{disk: string, key: string}> $files */
    private function cleanupSourceFiles(array $files, MediaLock $lease): void
    {
        foreach ($files as $file) {
            if (! $lease->tryRenew()) {
                $this->markCleanupPending();

                break;
            }
            if (! $this->storage->delete($file['disk'], $file['key'])) {
                $this->markCleanupPending();

                break;
            }
        }
    }

    public function deleteSource(int $mediaId, int $sourceId): bool
    {
        $this->requireTopLevel();
        $this->cleanupPending = false;

        return MediaLock::run($mediaId, function (MediaLock $lease) use ($mediaId, $sourceId) {
            $initial = MediaSource::query()->where('media_id', $mediaId)->findOrFail($sourceId);
            if ($initial->isDefault()) {
                throw new MediaOperationException(MediaOperationException::DEFAULT_REQUIRED, 'The default source can only be replaced.');
            }

            $files = DB::transaction(function () use ($mediaId, $sourceId, $lease) {
                $media = Media::query()->lockForUpdate()->findOrFail($mediaId);
                $source = MediaSource::query()->where('media_id', $mediaId)->whereKey($sourceId)->lockForUpdate()->firstOrFail();
                $lease->renew();

                if ($source->isDefault()) {
                    throw new MediaOperationException(MediaOperationException::DEFAULT_REQUIRED, 'The default source can only be replaced.');
                }

                $before = $this->sourceState($source);
                $files = $source->files->map(fn (MediaFile $file) => ['disk' => $file->storage_disk, 'key' => $file->storage_key])->all();
                MediaFile::query()->where('source_id', $source->id)->delete();
                $source->delete();
                $this->audit->record('media.source.delete', 'media', $mediaId, $before, null);

                return $files;
            }, attempts: 5);

            $cleaned = true;
            foreach ($files as $file) {
                if (! $lease->tryRenew()) {
                    $this->markCleanupPending();
                    $cleaned = false;

                    break;
                }

                $deleted = $this->storage->delete($file['disk'], $file['key']);
                if (! $deleted) {
                    Log::warning('Media deletion compensation failed.', ['disk' => $file['disk']]);
                }
                $cleaned = $deleted && $cleaned;
            }

            return $cleaned;
        });
    }

    private function cleanUnused(int $mediaId, string $disk, string $key, MediaLock $lease): bool
    {
        if (! $lease->tryRenew()) {
            $this->markCleanupPending();

            return false;
        }

        try {
            return DB::transaction(function () use ($mediaId, $disk, $key) {
                Media::query()->lockForUpdate()->find($mediaId);

                if (MediaFile::query()->where('storage_disk', $disk)->where('storage_key', $key)->exists()) {
                    return true;
                }

                if (! $this->storage->delete($disk, $key)) {
                    $this->markCleanupPending();

                    return false;
                }

                return true;
            });
        } catch (Throwable) {
            $this->markCleanupPending();

            return false;
        }
    }

    public function deleteFile(int $mediaId, int $fileId): bool
    {
        $this->requireTopLevel();
        $this->cleanupPending = false;

        return MediaLock::run($mediaId, function (MediaLock $lease) use ($mediaId, $fileId) {
            $initial = $this->findFileInMedia($mediaId, $fileId);
            DB::transaction(function () use ($initial, $mediaId, $lease) {
                $media = Media::query()->lockForUpdate()->findOrFail($mediaId);
                $file = $this->findFileInMedia($mediaId, $initial->id, lock: true);
                $source = MediaSource::query()->whereKey($file->source_id)->lockForUpdate()->firstOrFail();
                $lease->renew();

                if ($file->version !== $initial->version || $file->storage_key !== $initial->storage_key) {
                    throw new MediaOperationException(MediaOperationException::STALE_FILE);
                }
                if ($source->profile === MediaProfile::Content->value && $source->isDefault()) {
                    throw new MediaOperationException(MediaOperationException::DEFAULT_REQUIRED, 'The default content file can only be replaced.');
                }

                $before = $this->fileState($file, $source);
                $file->delete();
                if (! MediaFile::query()->where('source_id', $source->id)->exists()) {
                    $source->delete();
                }
                $this->audit->record('media.file.delete', 'media', $mediaId, $before, null);
            });

            return $this->cleanUnused($mediaId, $initial->storage_disk, $initial->storage_key, $lease);
        });
    }

    public function delete(int $mediaId): bool
    {
        $this->requireTopLevel();
        $this->cleanupPending = false;

        return MediaLock::run($mediaId, fn (MediaLock $lease) => $this->deleteLocked($mediaId, $lease));
    }

    private function deleteLocked(int $mediaId, MediaLock $lease): bool
    {
        $initial = $this->state(Media::query()->findOrFail($mediaId));
        $lease->renew();
        $files = DB::transaction(function () use ($mediaId, $initial, $lease) {
            $media = Media::query()->lockForUpdate()->findOrFail($mediaId);
            $before = $this->state($media);
            $lease->renew();
            if ($before !== $initial) {
                throw new MediaOperationException(MediaOperationException::STALE_FILE);
            }
            $media->load(['sources.files']);
            $files = $media->sources
                ->flatMap(fn (MediaSource $source) => $source->files)
                ->map(fn (MediaFile $file) => ['disk' => $file->storage_disk, 'key' => $file->storage_key])
                ->all();
            $sourceIds = $media->sources->pluck('id')->all();

            MediaFile::query()->whereIn('source_id', $sourceIds)->delete();
            MediaSource::query()->where('media_id', $media->id)->delete();
            MediaTranslation::query()->where('media_id', $media->id)->delete();
            $media->delete();

            $this->audit->record('media.delete', 'media', $mediaId, $before, null);

            return $files;
        }, attempts: 5);

        $cleaned = true;
        foreach ($files as $file) {
            if (! $lease->tryRenew()) {
                $this->markCleanupPending();
                $cleaned = false;

                break;
            }

            $deleted = $this->storage->delete($file['disk'], $file['key']);
            if (! $deleted) {
                Log::warning('Media deletion compensation failed.', ['disk' => $file['disk']]);
            }
            $cleaned = $deleted && $cleaned;
        }

        return $cleaned;
    }

    private function requireTopLevel(): void
    {
        if (DB::transactionLevel() > 0) {
            throw new MediaOperationException('nested-transaction');
        }
    }

    private function resolveSourceKey(MediaProfile $profile, MediaSourceKey|string|null $sourceKey): MediaSourceKey
    {
        if ($sourceKey instanceof MediaSourceKey) {
            $key = $sourceKey;
        } elseif ($sourceKey === null || $sourceKey === '') {
            $key = MediaSourceKey::Default;
        } elseif (is_string($sourceKey)) {
            $key = MediaSourceKey::tryFrom($sourceKey);
            if ($key === null) {
                throw new MediaOperationException(MediaOperationException::INVALID_BREAKPOINT, 'The source breakpoint is not supported.');
            }
        } else {
            throw new MediaOperationException(MediaOperationException::INVALID_BREAKPOINT, 'The source breakpoint is not supported.');
        }

        if ($key === MediaSourceKey::Default) {
            return $key;
        }

        if ($profile !== MediaProfile::Content || ! ($key->isBreakpoint() || $key->isNone())) {
            throw new MediaOperationException(MediaOperationException::INVALID_BREAKPOINT, 'The profile does not admit this source.');
        }

        return $key;
    }

    private function createFile(MediaSource $source, ValidatedMediaFile $validated, StoredMediaFile $stored): MediaFile
    {
        return MediaFile::query()->create([
            'source_id' => $source->id,
            'format' => $validated->format->value,
            'mime_type' => $validated->mimeType,
            'width' => $validated->width,
            'height' => $validated->height,
            'size' => $validated->size,
            'storage_disk' => $stored->disk,
            'storage_key' => $stored->key,
            'checksum' => $validated->checksum,
            'version' => 1,
            'original_name' => $validated->originalName,
            'is_original' => $source->isDefault(),
        ]);
    }

    private function findFileInMedia(int $mediaId, int $fileId, bool $lock = false): MediaFile
    {
        $query = MediaFile::query()
            ->whereKey($fileId)
            ->whereHas('source', fn ($source) => $source->where('media_id', $mediaId))
            ->with('source');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    private function slotFile(int $mediaId, bool $lock = false): ?MediaFile
    {
        $query = MediaFile::query()
            ->whereHas('source', fn ($source) => $source
                ->where('media_id', $mediaId)
                ->where('profile', MediaProfile::Content->value)
                ->where('key', MediaSourceKey::Default->value))
            ->with('source')
            ->orderBy('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    /** @return Collection<int, Language> */
    private function languages(): Collection
    {
        return Language::query()->orderBy('id')->get();
    }

    /**
     * @param  array<string, array{alt?: string|null, title?: string|null}>  $translations
     * @param  Collection<int, Language>  $languages
     * @return array<int, array{alt: string|null, title: string|null}>
     */
    private function collectTranslations(array $translations, Collection $languages, bool $isDecorative): array
    {
        $installed = $languages->pluck('id', 'locale');
        $metadata = [];

        foreach ($translations as $locale => $values) {
            if (! is_string($locale) || ! is_array($values) || ! $installed->has($locale)) {
                continue;
            }

            $alt = $this->metadataValue($values['alt'] ?? null);
            $title = $this->metadataValue($values['title'] ?? null);

            if ($alt !== null && $this->isBlankAlt($alt)) {
                $alt = '';
            }

            if ($isDecorative && $alt !== null && $alt !== '') {
                throw new MediaOperationException(MediaOperationException::ALT_MUST_BE_EMPTY, 'Decorative media cannot have alternative text.');
            }

            $metadata[(int) $installed->get($locale)] = [
                'alt' => $isDecorative ? '' : $alt,
                'title' => $title,
            ];
        }

        return $metadata;
    }

    private function metadataValue(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! mb_check_encoding($value, 'UTF-8')) {
            throw new MediaOperationException(MediaOperationException::GENERIC, 'The media metadata is not valid UTF-8.');
        }

        $value = trim($value);

        if (mb_strlen($value, 'UTF-8') > 255
            || str_contains($value, '<')
            || str_contains($value, '>')
            || preg_match('/[\p{Cc}\x{2028}\x{2029}]/u', $value) === 1) {
            throw new MediaOperationException(MediaOperationException::GENERIC, 'The media metadata contains unsupported content.');
        }

        $withoutAllowedFormatCharacters = preg_replace('/[\x{200D}\x{FE00}-\x{FE0F}\x{E0100}-\x{E01EF}]/u', '', $value);

        if ($withoutAllowedFormatCharacters === null || preg_match('/\p{Cf}/u', $withoutAllowedFormatCharacters) === 1) {
            throw new MediaOperationException(MediaOperationException::GENERIC, 'The media metadata contains unsupported content.');
        }

        return $value;
    }

    /** @param array<int, array{alt: string|null, title: string|null}> $metadata */
    private function requireDefaultAlt(array $metadata, int $defaultLanguageId, bool $isDecorative, ?int $mediaId = null): void
    {
        if ($isDecorative) {
            return;
        }

        $alt = $metadata[$defaultLanguageId]['alt'] ?? null;

        if ($mediaId !== null) {
            $alt = MediaTranslation::query()
                ->where('media_id', $mediaId)
                ->where('language_id', $defaultLanguageId)
                ->value('alt');
        }

        if (! is_string($alt) || $this->isBlankAlt($alt)) {
            throw new MediaOperationException(MediaOperationException::ALT_REQUIRED, 'Alternative text is required for the frontend default language.');
        }
    }

    private function isBlankAlt(string $alt): bool
    {
        return preg_match('/^[\s\p{Z}\p{Cf}\p{Default_Ignorable_Code_Point}\x{2800}\x{3164}\x{115F}\x{1160}\x{FFA0}\x{FE00}-\x{FE0F}\x{E0100}-\x{E01EF}]*$/u', $alt) === 1;
    }

    private function compensateReplacement(string $disk, string $key, ?string $contents, bool $sameSlot): void
    {
        if ($sameSlot) {
            if (! $this->storage->restore($disk, $key, $contents)) {
                Log::warning('Media replacement compensation failed.', ['disk' => $disk]);
            }

            return;
        }

        if (! $this->storage->delete($disk, $key)) {
            Log::warning('Media replacement compensation failed.', ['disk' => $disk]);
        }
    }

    private function assertStaticCapacity(int $count, int $totalBytes, ?string $field = null): void
    {
        if ($count > (int) config('media.limits.files') || $totalBytes > (int) config('media.limits.total_bytes')) {
            $exception = new MediaOperationException(MediaOperationException::LIMIT_EXCEEDED, 'The media total storage limits have been exceeded.');

            throw $field === null ? $exception : $exception->forField($field);
        }
    }

    private function assertCapacity(int $mediaId, int $size, ?int $exceptFileId = null, int $additionalCount = 1): void
    {
        $query = MediaFile::query()
            ->whereHas('source', fn ($source) => $source->where('media_id', $mediaId));

        if ($exceptFileId !== null) {
            $query->where('id', '!=', $exceptFileId);
        }

        $count = (int) $query->count();
        $total = (int) (clone $query)->sum('size');

        if (($count + $additionalCount) > (int) config('media.limits.files') || ($total + $size) > (int) config('media.limits.total_bytes')) {
            throw new MediaOperationException(MediaOperationException::LIMIT_EXCEEDED, 'The media total storage limits have been exceeded.');
        }
    }

    /** @return array<string, mixed> */
    private function sourceState(MediaSource $source): array
    {
        $source->load('files');

        return [
            'profile' => $source->profile,
            'source_key' => $source->key,
            'priority' => $source->priority,
            'files' => $source->files->sortBy('id')->values()
                ->map(fn (MediaFile $file) => $this->fileState($file, $source))
                ->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function fileState(MediaFile $file, ?MediaSource $source = null): array
    {
        $source ??= $file->source;

        return [
            'profile' => $source?->profile,
            'source_key' => $source?->key,
            'priority' => $source?->priority,
            'format' => $file->format,
            'mime_type' => $file->mime_type,
            'width' => $file->width,
            'height' => $file->height,
            'size' => $file->size,
            'checksum' => $file->checksum,
            'version' => $file->version,
            'original_name' => $file->original_name,
            'is_original' => (bool) $file->is_original,
        ];
    }

    /** @return array<string, mixed> */
    private function state(Media $media): array
    {
        $media->load(['translations.language', 'sources.files']);

        $translations = [];
        foreach ($media->translations->sortBy('language_id') as $translation) {
            $locale = $translation->language?->locale;
            if ($locale === null) {
                continue;
            }
            $translations[$locale] = ['alt' => $translation->alt, 'title' => $translation->title];
        }
        ksort($translations);

        $sources = $media->sources->sortBy(fn (MediaSource $source) => sprintf(
            '%d-%d-%010d-%010d',
            $source->profile === MediaProfile::Content->value ? 0 : 1,
            $source->isDefault() ? 0 : 1,
            (int) ($source->priority ?? 0),
            $source->id,
        ))->values();

        $files = $sources->flatMap(fn (MediaSource $source) => $source->files->sortBy('id')
            ->map(fn (MediaFile $file) => $this->fileState($file, $source)))
            ->values()
            ->all();

        return [
            'media_id' => $media->id,
            'public_id' => $media->public_id,
            'is_decorative' => $media->is_decorative,
            'translations' => $translations,
            'sources' => $sources->map(fn (MediaSource $source) => [
                'profile' => $source->profile,
                'source_key' => $source->key,
                'priority' => $source->priority,
            ])->all(),
            'files' => $files,
        ];
    }
}
