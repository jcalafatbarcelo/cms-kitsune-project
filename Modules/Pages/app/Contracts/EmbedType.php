<?php

namespace Modules\Pages\Contracts;

interface EmbedType
{
    public function identifier(): string;

    /** @return list<string> */
    public function variants(): array;

    public function defaultVariant(): string;

    /**
     * Resolve the reference into a typed payload, or return null when it is
     * unresolvable (for example a missing Media). The locale is the language of
     * the current public render and the default locale is the frontend default
     * used to localize fallback metadata.
     *
     * @return array<string, mixed>|null typed payload, or null when the reference is unresolvable
     */
    public function resolve(string $reference, string $locale, ?string $defaultLocale = null): ?array;
}
