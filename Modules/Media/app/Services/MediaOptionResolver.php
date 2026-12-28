<?php

namespace Modules\Media\Services;

use Modules\Media\Models\Media;
use Modules\Media\Models\MediaSource;

/**
 * Builds the read-only option shape exposed by the administrative Media picker
 * and reused by the typed media fields to render their current selection. The
 * shape never exposes internal storage keys, checksums or private data.
 */
class MediaOptionResolver
{
    public function __construct(private readonly MediaUrlGenerator $urls) {}

    /** @return array{public_id: string, name: string, alt: string, title: string|null, width: int, height: int, url: string}|null */
    public function option(Media $media, string $locale): ?array
    {
        $media->loadMissing(['sources.files', 'translations.language']);

        $default = $media->sources->first(
            fn (MediaSource $source) => $source->profile === 'content' && $source->key === 'default',
        );
        $file = $default?->files->sortBy('id')->first();
        if ($file === null) {
            return null;
        }

        $localized = $media->localizedDetails($locale, $locale);

        return [
            'public_id' => $media->public_id,
            'name' => $file->original_name ?? $media->public_id,
            'alt' => $localized['alt'],
            'title' => $localized['title'],
            'width' => $file->width,
            'height' => $file->height,
            'url' => $this->urls->url($file),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function options(string $locale): array
    {
        return Media::query()
            ->with(['sources.files' => fn ($query) => $query->orderBy('id'), 'translations.language'])
            ->get()
            ->map(fn (Media $media) => $this->option($media, $locale))
            ->filter()
            ->values()
            ->all();
    }
}
