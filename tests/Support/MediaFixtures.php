<?php

namespace Tests\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Core\Language\Models\Language;

final class MediaFixtures
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private const GIF = 'R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==';

    private const JPEG = '/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AKp//2Q==';

    private const WEBP = 'UklGRiIAAABXRUJQVlA4IBYAAAAwAQCdASoBAAEADsD+JaQAA3AAAAAA';

    public static function png(int $width = 1, int $height = 1): string
    {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $scanline = "\0".str_repeat("\x20\x60\xa0", $width);

        return "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
            .$chunk('IDAT', gzcompress(str_repeat($scanline, $height)))
            .$chunk('IEND', '');
    }

    public static function pngWithHeader(int $width, int $height): string
    {
        $png = base64_decode(self::PNG, true);
        $png = substr_replace($png, pack('N', $width).pack('N', $height), 16, 8);
        $crc = pack('N', crc32(substr($png, 12, 17)));

        return substr_replace($png, $crc, 29, 4);
    }

    public static function gif(): string
    {
        return base64_decode(self::GIF, true);
    }

    public static function jpeg(): string
    {
        return base64_decode(self::JPEG, true);
    }

    public static function webp(): string
    {
        return base64_decode(self::WEBP, true);
    }

    public static function upload(string $name, string $contents): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    public static function pngUpload(string $name = 'image.png', int $width = 1, int $height = 1): UploadedFile
    {
        return self::upload($name, self::png($width, $height));
    }

    public static function jpegUpload(string $name = 'image.jpg'): UploadedFile
    {
        return self::upload($name, self::jpeg());
    }

    public static function gifUpload(string $name = 'image.gif'): UploadedFile
    {
        return self::upload($name, self::gif());
    }

    public static function webpUpload(string $name = 'image.webp'): UploadedFile
    {
        return self::upload($name, self::webp());
    }

    public static function installLanguage(string $locale = 'es_ES', string $urlPrefix = 'es-es'): Language
    {
        $now = now();
        $id = DB::table('languages')->insertGetId([
            'locale' => $locale,
            'url_prefix' => $urlPrefix,
            'name' => ucfirst($locale),
            'native_name' => ucfirst($locale),
            'text_direction' => 'ltr',
            'is_active' => true,
            'installed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return Language::query()->findOrFail($id);
    }
}
