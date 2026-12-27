<?php

namespace Modules\Media\Services;

use App\Services\Admin\AdminAuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Core\Language\Models\Language;
use Modules\Core\Language\Models\LanguageSetting;
use Modules\Media\Enums\MediaProfile;
use Modules\Media\Enums\MediaVariant;
use Modules\Media\Exceptions\MediaOperationException;
use Modules\Media\Models\Media;
use Modules\Media\Models\MediaFile;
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

    /** @param array<string, array{alt?: string|null, title?: string|null}> $translations */
    public function create(UploadedFile $upload, bool $isDecorative, array $translations): Media
    {
        $this->requireTopLevel();
        $validated = $this->validator->validate($upload);
        $this->assertStaticCapacity($validated->size);
        $publicId = strtolower((string) Str::ulid());
        $stored = $this->storage->store($upload, $publicId, MediaProfile::Content, MediaVariant::Default, $validated->format);

        try {
            return DB::transaction(function () use ($isDecorative, $translations, $validated, $publicId, $stored) {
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

                $this->assertCapacity((int) $media->id, $validated->size);
                $this->createFile($media, $validated, $stored);

                $this->audit->record('media.create', 'media', $media->id, null, $this->state($media->fresh()));

                return $media;
            }, attempts: 5);
        } catch (Throwable $exception) {
            $this->storage->delete($stored->disk, $stored->key);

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

            $media = $media->fresh(['translations.language', 'files']);
            $after = $this->state($media);

            if ($before !== $after) {
                $this->audit->record('media.update', 'media', $media->id, $before, $after);
            }

            return $media;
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
        $existing = $fileId === null ? $this->slotFile($mediaId) : $media->files()->findOrFail($fileId);

        if ($existing === null) {
            throw new MediaOperationException(MediaOperationException::INVALID_FILE, 'The media has no replaceable file.');
        }

        $sameSlot = $existing->format === $validated->format->value;
        $targetKey = $sameSlot
            ? $existing->storage_key
            : $this->storage->key($media->public_id, MediaProfile::from($existing->profile), $existing->variant_key, $validated->format);

        $this->checkSlot($media, MediaProfile::from($existing->profile), $validated, $existing);
        $this->assertCapacity((int) $media->id, $validated->size, (int) $existing->id);

        $lease->renew();
        $staged = $this->storage->store(
            $upload, $media->public_id, MediaProfile::Content, MediaVariant::Default, $validated->format,
            diskName: $existing->storage_disk, key: '.staging/'.bin2hex(random_bytes(24)),
        );
        $publicationStarted = false;
        $previousContents = null;
        try {
            $lease->renew();
            $file = DB::transaction(function () use ($mediaId, $fileId, $validated, $staged, $targetKey, $existing, $lease, $sameSlot, &$publicationStarted, &$previousContents) {
                $media = Media::query()->lockForUpdate()->findOrFail($mediaId);
                $file = $media->files()->lockForUpdate()->find($existing->id);
                $lease->renew();

                if ($file?->id !== $existing->id || $file->version !== $existing->version || $file->storage_key !== $existing->storage_key) {
                    throw new MediaOperationException('stale-file');
                }

                $this->assertCapacity((int) $media->id, $validated->size, (int) $file->id);
                $this->checkSlot($media, MediaProfile::from($existing->profile), $validated, $file);
                $before = $fileId === null ? $this->state($media) : $this->fileState($file);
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

                if ($fileId === null) {
                    $this->audit->record('media.replace', 'media', $media->id, $before, $this->state($media->fresh()));
                } else {
                    $this->audit->record('media.file.replace', 'media', $media->id, $before, $this->fileState($file));
                }

                return $file->fresh();
            });
        } catch (Throwable $exception) {
            if ($publicationStarted) {
                try {
                    DB::transaction(function () use ($existing, $targetKey, $previousContents, $sameSlot, $lease) {
                        Media::query()->lockForUpdate()->find($existing->media_id);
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

    private function checkSlot(Media $media, MediaProfile $profile, ValidatedMediaFile $upload, ?MediaFile $existing = null): string
    {
        $files = $media->files->where('profile', $profile->value);
        $variant = $existing?->variant_key ?? 'default';
        if ($profile === MediaProfile::Content) {
            $default = $files->firstWhere('variant_key', 'default');
            if ($default === null) {
                throw new MediaOperationException('default-required');
            }
            if ($existing === null && $upload->width !== $default->width) {
                $variant = 'w'.$upload->width;
            }
            if ($variant !== 'default' && $variant !== 'w'.$upload->width) {
                throw new MediaOperationException('dimensions');
            }
        }
        foreach ($files as $peer) {
            if ($peer->id === $existing?->id) {
                continue;
            }
            $sameVariant = $peer->variant_key === $variant;
            $sameWidth = $peer->width === $upload->width;
            if (($sameVariant && ($peer->height !== $upload->height || $peer->width !== $upload->width))
                || (! $sameVariant && $sameWidth)) {
                throw new MediaOperationException('dimensions');
            }
            if ($sameWidth && $peer->format === $upload->format->value) {
                throw new MediaOperationException('slot-occupied');
            }
        }

        return $variant;
    }

    private function fileState(MediaFile $file): array
    {
        return $file->only(['profile', 'variant_key', 'format', 'mime_type', 'width', 'height', 'size', 'checksum', 'version', 'original_name']);
    }

    public function addFile(int $mediaId, MediaProfile $profile, UploadedFile $upload): MediaFile
    {
        $this->requireTopLevel();

        return MediaLock::run($mediaId, function (MediaLock $lease) use ($mediaId, $profile, $upload) {
            $media = Media::query()->findOrFail($mediaId);
            $validated = $this->validator->validate($upload);
            $variant = $this->checkSlot($media, $profile, $validated);
            $this->assertCapacity($mediaId, $validated->size);
            $key = $this->storage->key($media->public_id, $profile, $variant, $validated->format);
            $lease->renew();
            $stage = $this->storage->store($upload, $media->public_id, $profile, MediaVariant::Default, $validated->format, key: '.staging/'.bin2hex(random_bytes(24)));
            $publishing = false;
            try {
                return DB::transaction(function () use ($mediaId, $profile, $validated, $stage, $variant, $key, $lease, &$publishing) {
                    $media = Media::query()->lockForUpdate()->findOrFail($mediaId);
                    $lease->renew();
                    if ($this->checkSlot($media, $profile, $validated) !== $variant) {
                        throw new MediaOperationException('stale-file');
                    }
                    $this->assertCapacity($mediaId, $validated->size);
                    $publishing = true;
                    $this->storage->publish($stage, $key);
                    $file = $this->createFile($media, $validated, new StoredMediaFile($stage->disk, $key), $profile, $variant);
                    $this->audit->record('media.file.add', 'media', $mediaId, null, $this->fileState($file));

                    return $file;
                });
            } catch (Throwable $exception) {
                if ($publishing) {
                    $this->cleanUnused($mediaId, $stage->disk, $key, $lease);
                }
                throw $exception;
            } finally {
                $this->storage->delete($stage->disk, $stage->key);
            }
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
            $initial = MediaFile::query()->where('media_id', $mediaId)->findOrFail($fileId);
            DB::transaction(function () use ($initial, $mediaId, $lease) {
                $media = Media::query()->lockForUpdate()->findOrFail($mediaId);
                $file = $media->files()->lockForUpdate()->findOrFail($initial->id);
                $lease->renew();
                if ($file->version !== $initial->version || $file->storage_key !== $initial->storage_key) {
                    throw new MediaOperationException('stale-file');
                }
                if ($file->profile === 'content' && $file->variant_key === 'default') {
                    throw new MediaOperationException('default-required');
                }
                $file->delete();
                $this->audit->record('media.file.delete', 'media', $mediaId, $this->fileState($file), null);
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
            $media->loadMissing(['translations.language', 'files']);
            $before = $this->state($media);
            $lease->renew();
            if ($before !== $initial) {
                throw new MediaOperationException('stale-file');
            }
            $files = $media->files
                ->map(fn (MediaFile $file) => ['disk' => $file->storage_disk, 'key' => $file->storage_key])
                ->all();

            MediaTranslation::query()->where('media_id', $media->id)->delete();
            MediaFile::query()->where('media_id', $media->id)->delete();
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

    private function createFile(Media $media, ValidatedMediaFile $validated, StoredMediaFile $stored, MediaProfile $profile = MediaProfile::Content, string $variant = 'default'): MediaFile
    {
        return MediaFile::query()->create([
            'media_id' => $media->id,
            'profile' => $profile->value,
            'variant_key' => $variant,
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
        ]);
    }

    private function slotFile(int $mediaId, bool $lock = false): ?MediaFile
    {
        $query = MediaFile::query()
            ->where('media_id', $mediaId)
            ->where('profile', MediaProfile::Content->value)
            ->where('variant_key', MediaVariant::Default->value)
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

    private function assertStaticCapacity(int $size): void
    {
        if ((int) config('media.limits.files') < 1 || $size > (int) config('media.limits.total_bytes')) {
            throw new MediaOperationException(MediaOperationException::TOO_LARGE, 'The media storage limits have been exceeded.');
        }
    }

    private function assertCapacity(int $mediaId, int $size, ?int $exceptFileId = null): void
    {
        $query = MediaFile::query()->where('media_id', $mediaId);
        if ($exceptFileId !== null) {
            $query->where('id', '!=', $exceptFileId);
        }

        $count = (int) $query->count();
        $total = (int) (clone $query)->sum('size');

        if ($count >= (int) config('media.limits.files') || ($total + $size) > (int) config('media.limits.total_bytes')) {
            throw new MediaOperationException(MediaOperationException::TOO_LARGE, 'The media storage limits have been exceeded.');
        }
    }

    /** @return array<string, mixed> */
    private function state(Media $media): array
    {
        $media->loadMissing(['translations.language', 'files']);

        $translations = [];
        foreach ($media->translations->sortBy('language_id') as $translation) {
            $locale = $translation->language?->locale;
            if ($locale === null) {
                continue;
            }
            $translations[$locale] = ['alt' => $translation->alt, 'title' => $translation->title];
        }
        ksort($translations);

        $files = $media->files->sortBy('id')->values()->map(fn (MediaFile $file) => [
            'profile' => $file->profile,
            'variant_key' => $file->variant_key,
            'format' => $file->format,
            'mime_type' => $file->mime_type,
            'width' => $file->width,
            'height' => $file->height,
            'size' => $file->size,
            'checksum' => $file->checksum,
            'version' => $file->version,
            'original_name' => $file->original_name,
        ])->all();

        return [
            'media_id' => $media->id,
            'public_id' => $media->public_id,
            'is_decorative' => $media->is_decorative,
            'translations' => $translations,
            'files' => $files,
        ];
    }
}
