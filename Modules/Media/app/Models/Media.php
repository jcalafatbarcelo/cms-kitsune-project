<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Language\Models\LanguageSetting;
use Modules\Media\Enums\MediaFormat;
use Modules\Media\Enums\MediaProfile;
use Modules\Media\Enums\MediaVariant;

class Media extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_decorative' => 'boolean'];
    }

    public function translations(): HasMany
    {
        return $this->hasMany(MediaTranslation::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(MediaFile::class);
    }

    public function fileFor(MediaProfile $profile, MediaVariant $variant, MediaFormat $format): ?MediaFile
    {
        return $this->files
            ->first(fn (MediaFile $file) => $file->profile === $profile->value
                && $file->variant_key === $variant->value
                && $file->format === $format->value);
    }

    /** @return array{alt: string, title: string|null} */
    public function localized(?string $locale = null, ?string $defaultLocale = null): array
    {
        $details = $this->localizedDetails($locale, $defaultLocale);

        return ['alt' => $details['alt'], 'title' => $details['title']];
    }

    /** @return array{alt: string, title: string|null, alt_fallback: bool, title_fallback: bool} */
    public function localizedDetails(?string $locale = null, ?string $defaultLocale = null): array
    {
        $this->loadMissing('translations.language');

        if ($defaultLocale === null) {
            $settings = LanguageSetting::query()->find(1);
            $defaultLocale = $settings?->frontendDefaultLanguage?->locale;
        }

        $requestedLocale = $locale ?? $defaultLocale;
        $translations = $this->translations->keyBy(fn (MediaTranslation $translation) => $translation->language?->locale);

        $preferred = $requestedLocale === null ? null : $translations->get($requestedLocale);
        $fallback = $defaultLocale === null ? null : $translations->get($defaultLocale);

        $alt = $preferred?->alt;
        $altFallback = false;
        if (! is_string($alt) || trim($alt) === '') {
            $alt = $fallback?->alt;
            $altFallback = $requestedLocale !== $defaultLocale && is_string($alt) && trim($alt) !== '';
        }

        $title = $preferred?->title;
        $titleFallback = false;
        if (! is_string($title) || trim($title) === '') {
            $title = $fallback?->title;
            $titleFallback = $requestedLocale !== $defaultLocale && is_string($title) && trim($title) !== '';
        }

        return [
            'alt' => $this->is_decorative ? '' : ($alt ?? ''),
            'title' => $title,
            'alt_fallback' => $this->is_decorative ? false : $altFallback,
            'title_fallback' => $titleFallback,
        ];
    }
}
