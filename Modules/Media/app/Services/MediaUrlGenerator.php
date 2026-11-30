<?php

namespace Modules\Media\Services;

use Illuminate\Support\Facades\Storage;
use Modules\Media\Models\MediaFile;
use RuntimeException;
use Throwable;

class MediaUrlGenerator
{
    public function url(MediaFile $file): string
    {
        $diskConfig = config('filesystems.disks.'.$file->storage_disk);

        if (! is_array($diskConfig) || ! isset($diskConfig['url']) || ! is_string($diskConfig['url']) || trim($diskConfig['url']) === '') {
            throw new RuntimeException('The media storage disk does not declare a public URL.');
        }

        try {
            $url = Storage::disk($file->storage_disk)->url($file->storage_key);
        } catch (Throwable $exception) {
            throw new RuntimeException('The media storage disk is unavailable.', previous: $exception);
        }

        if (! is_string($url) || $url === '') {
            throw new RuntimeException('The media storage disk does not expose a public URL.');
        }

        return $url.(str_contains($url, '?') ? '&' : '?').'v='.$file->version;
    }
}
