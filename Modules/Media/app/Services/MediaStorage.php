<?php

namespace Modules\Media\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Enums\MediaFormat;
use Modules\Media\Enums\MediaProfile;
use Modules\Media\Enums\MediaSourceKey;
use Modules\Media\Support\StoredMediaFile;
use RuntimeException;
use Throwable;

class MediaStorage
{
    public function diskName(): string
    {
        return (string) config('media.disk');
    }

    public function store(
        UploadedFile $file,
        string $publicId,
        MediaProfile $profile,
        MediaSourceKey $sourceKey,
        MediaFormat $format,
        bool $replace = false,
        ?string $diskName = null,
        ?string $key = null,
    ): StoredMediaFile {
        $diskName ??= $this->diskName();
        $key ??= $this->key($publicId, $profile, $sourceKey, $format);
        $path = $file->getRealPath();
        $stream = $path === false ? false : fopen($path, 'rb');

        if ($stream === false) {
            throw new RuntimeException('The media file could not be read.');
        }

        try {
            try {
                $stored = $this->disk($diskName)->put($key, $stream);
            } catch (Throwable $exception) {
                if (! $replace) {
                    $this->delete($diskName, $key);
                }

                throw $exception;
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($stored === false) {
            if (! $replace) {
                $this->delete($diskName, $key);
            }

            throw new RuntimeException('The media file could not be stored.');
        }

        return new StoredMediaFile($diskName, $key);
    }

    public function key(string $publicId, MediaProfile $profile, MediaSourceKey $sourceKey, MediaFormat $format): string
    {
        return sprintf('%s/%s/%s.%s', $publicId, $profile->value, $sourceKey->value, $format->value);
    }

    public function publish(StoredMediaFile $staged, string $key): void
    {
        if (! $this->disk($staged->disk)->move($staged->key, $key)) {
            throw new RuntimeException('The staged file could not be published.');
        }
    }

    public function copy(string $diskName, string $fromKey, string $toKey): bool
    {
        try {
            $copied = $this->disk($diskName)->copy($fromKey, $toKey);
        } catch (Throwable) {
            $this->discardFailedCopy($diskName, $toKey);
            Log::warning('Media storage copy failed.', ['disk' => $diskName]);

            return false;
        }

        if (! $copied) {
            $this->discardFailedCopy($diskName, $toKey);
            Log::warning('Media storage copy failed.', ['disk' => $diskName]);
        }

        return (bool) $copied;
    }

    private function discardFailedCopy(string $diskName, string $key): void
    {
        try {
            if (! $this->disk($diskName)->delete($key)) {
                Log::warning('Media storage copy cleanup failed.', ['disk' => $diskName]);
            }
        } catch (Throwable) {
            Log::warning('Media storage copy cleanup failed.', ['disk' => $diskName]);
        }
    }

    public function move(string $diskName, string $fromKey, string $toKey): bool
    {
        try {
            $moved = $this->disk($diskName)->move($fromKey, $toKey);
        } catch (Throwable) {
            Log::warning('Media storage move failed.', ['disk' => $diskName]);

            return false;
        }

        if (! $moved) {
            Log::warning('Media storage move failed.', ['disk' => $diskName]);
        }

        return (bool) $moved;
    }

    public function get(string $diskName, string $key): ?string
    {
        if (! $this->disk($diskName)->exists($key)) {
            return null;
        }

        return $this->disk($diskName)->get($key);
    }

    public function restore(string $diskName, string $key, ?string $contents): bool
    {
        if ($contents === null) {
            return $this->delete($diskName, $key);
        }

        try {
            $restored = $this->disk($diskName)->put($key, $contents);
        } catch (Throwable) {
            Log::warning('Media storage restore failed.', ['disk' => $diskName]);

            return false;
        }

        if ($restored === false) {
            Log::warning('Media storage restore failed.', ['disk' => $diskName]);
        }

        return (bool) $restored;
    }

    public function delete(string $diskName, string $key): bool
    {
        try {
            $deleted = $this->disk($diskName)->delete($key);
        } catch (Throwable) {
            Log::warning('Media storage deletion failed.', ['disk' => $diskName]);

            return false;
        }

        if (! $deleted) {
            Log::warning('Media storage deletion failed.', ['disk' => $diskName]);
        }

        return (bool) $deleted;
    }

    private function disk(string $diskName): Filesystem
    {
        return Storage::disk($diskName);
    }
}
