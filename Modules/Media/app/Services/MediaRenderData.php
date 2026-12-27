<?php

namespace Modules\Media\Services;

use Modules\Media\Enums\MediaSourceKey;
use Modules\Media\Models\Media;
use Modules\Media\Models\MediaFile;
use Modules\Media\Models\MediaSource;

final class MediaRenderData
{
    private const FORMAT_ORDER = ['webp', 'jpg', 'png', 'gif'];

    public function __construct(private readonly MediaUrlGenerator $urls) {}

    public function content(Media $media, string $locale, ?string $defaultLocale): ?array
    {
        $media->loadMissing(['sources.files', 'translations.language']);

        $contentSources = $media->sources
            ->where('profile', 'content')
            ->filter(fn (MediaSource $source) => $source->sourceKey() !== null);

        $defaultSource = $contentSources->first(fn (MediaSource $source) => $source->sourceKey() === MediaSourceKey::Default);
        $fallbackFile = $defaultSource?->files->sortBy('id')->first();

        if (! $fallbackFile instanceof MediaFile) {
            return null;
        }

        $ordered = $contentSources
            ->filter(fn (MediaSource $source) => $source->sourceKey()->isBreakpoint())
            ->sortBy(fn (MediaSource $source) => $source->priority ?? PHP_INT_MAX)
            ->values();

        $noneSource = $contentSources->first(fn (MediaSource $source) => $source->sourceKey() === MediaSourceKey::None);
        if ($noneSource !== null) {
            $ordered->push($noneSource);
        }

        $formatOrder = array_flip(self::FORMAT_ORDER);
        $sources = [];

        foreach ($ordered as $source) {
            $files = $source->files
                ->sortBy(fn (MediaFile $file) => $formatOrder[$file->format] ?? PHP_INT_MAX)
                ->values();

            foreach ($files as $file) {
                $sources[] = [
                    'key' => $source->key,
                    'media' => $source->mediaQuery(),
                    'format' => $file->format,
                    'type' => $file->mime_type,
                    'srcset' => $this->urls->url($file),
                ];
            }
        }

        $localized = $media->localizedDetails($locale, $defaultLocale);
        $title = $localized['title'];
        $title = is_string($title) && trim($title) !== '' ? $title : null;

        return [
            'alt' => $localized['alt'],
            'title' => $media->is_decorative ? null : $title,
            'sources' => $sources,
            'fallback' => [
                'src' => $this->urls->url($fallbackFile),
                'width' => $fallbackFile->width,
                'height' => $fallbackFile->height,
            ],
        ];
    }

    public function openGraph(Media $media): ?array
    {
        $media->loadMissing(['sources.files', 'translations.language']);

        $source = $media->sources->first(
            fn (MediaSource $candidate) => $candidate->profile === 'opengraph'
                && $candidate->sourceKey() === MediaSourceKey::Default,
        );
        $file = $source?->files->sortBy('id')->first();

        if (! $file instanceof MediaFile) {
            return null;
        }

        return [
            'url' => $this->urls->url($file),
            'type' => $file->mime_type,
            'width' => $file->width,
            'height' => $file->height,
            'alt' => $media->localized()['alt'],
        ];
    }
}
