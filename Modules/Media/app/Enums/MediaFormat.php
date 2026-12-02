<?php

namespace Modules\Media\Enums;

enum MediaFormat: string
{
    case Jpg = 'jpg';
    case Png = 'png';
    case Webp = 'webp';
    case Gif = 'gif';

    public function mimeType(): string
    {
        return match ($this) {
            self::Jpg => 'image/jpeg',
            self::Png => 'image/png',
            self::Webp => 'image/webp',
            self::Gif => 'image/gif',
        };
    }

    public static function fromMimeType(string $mimeType): ?self
    {
        foreach (self::cases() as $format) {
            if ($format->mimeType() === $mimeType) {
                return $format;
            }
        }

        return null;
    }

    /** @return array<int, string> */
    public function extensions(): array
    {
        return match ($this) {
            self::Jpg => ['jpg', 'jpeg'],
            self::Png => ['png'],
            self::Webp => ['webp'],
            self::Gif => ['gif'],
        };
    }
}
