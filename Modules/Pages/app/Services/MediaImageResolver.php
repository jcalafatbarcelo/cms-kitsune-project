<?php

namespace Modules\Pages\Services;

use Modules\Media\Models\Media;
use Modules\Media\Services\MediaRenderData;

/**
 * Read-only adapter from Pages to Media. Media never depends on Pages: this
 * service resolves a Media public_id into the typed payload used by the
 * media.image embed and by typed media fields.
 */
class MediaImageResolver
{
    public function __construct(private readonly MediaRenderData $renderData) {}

    /**
     * @return array{public_id: string, alt: string, title: string|null, sources: array<int, array<string, mixed>>, fallback: array{src: string, width: int, height: int}}|null
     */
    public function resolve(string $publicId, string $locale, ?string $defaultLocale = null): ?array
    {
        $media = Media::query()->where('public_id', $publicId)->first();
        if ($media === null) {
            return null;
        }

        $content = $this->renderData->content($media, $locale, $defaultLocale);
        if ($content === null) {
            return null;
        }

        return ['public_id' => $media->public_id, ...$content];
    }
}
