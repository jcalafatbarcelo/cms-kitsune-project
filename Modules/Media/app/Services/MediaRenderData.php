<?php

namespace Modules\Media\Services;

use Modules\Media\Models\Media;
use Modules\Media\Models\MediaFile;

final class MediaRenderData
{
    private const FALLBACK_ORDER = ['jpg', 'png', 'gif', 'webp'];

    public function __construct(private readonly MediaUrlGenerator $urls) {}

    public function content(Media $media, string $locale, ?string $defaultLocale): ?array
    {
        $files = $media->files->where('profile', 'content')->sortBy('width');
        $defaults = $files->where('variant_key', 'default')->keyBy('format');
        foreach (self::FALLBACK_ORDER as $format) {
            if ($defaults->has($format)) {
                $fallback = $defaults->get($format);
                break;
            }
        }
        if (! isset($fallback)) {
            return null;
        }

        $formats = [];
        foreach (['webp', 'jpg', 'png', 'gif'] as $format) {
            $group = $files->where('format', $format);
            if ($group->isNotEmpty()) {
                $formats[$format] = [
                    'type' => $group->first()->mime_type,
                    'srcset' => $group->map(fn (MediaFile $file) => $this->urls->url($file).' '.$file->width.'w')->implode(', '),
                ];
            }
        }
        $image = $formats[$fallback->format] + [
            'src' => $this->urls->url($fallback), 'width' => $fallback->width, 'height' => $fallback->height,
        ];
        unset($formats[$fallback->format]);
        $localized = $media->localizedDetails($locale, $defaultLocale);
        $title = $localized['title'];
        $title = is_string($title) && trim($title) !== '' ? $title : null;

        return [
            'alt' => $localized['alt'], 'title' => $media->is_decorative ? null : $title,
            'sources' => array_values($formats), 'fallback' => $image,
        ];
    }

    public function openGraph(Media $media): ?array
    {
        $files = $media->files->where('profile', 'opengraph')->where('variant_key', 'default')->keyBy('format');
        foreach (self::FALLBACK_ORDER as $format) {
            if ($file = $files->get($format)) {
                return [
                    'url' => $this->urls->url($file), 'type' => $file->mime_type,
                    'width' => $file->width, 'height' => $file->height, 'alt' => $media->localized()['alt'],
                ];
            }
        }

        return null;
    }
}
