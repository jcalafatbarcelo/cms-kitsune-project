<?php

namespace Modules\Pages\EmbedTypes;

use Modules\Pages\Contracts\EmbedType;
use Modules\Pages\Services\MediaImageResolver;

final class MediaImageEmbedType implements EmbedType
{
    public function __construct(private readonly MediaImageResolver $resolver) {}

    public function identifier(): string
    {
        return 'media.image';
    }

    public function variants(): array
    {
        return ['default'];
    }

    public function defaultVariant(): string
    {
        return 'default';
    }

    public function resolve(string $reference, string $locale, ?string $defaultLocale = null): ?array
    {
        return $this->resolver->resolve($reference, $locale, $defaultLocale);
    }
}
