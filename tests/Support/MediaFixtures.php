<?php

namespace Tests\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Language\Models\Language;
use Modules\Media\Models\Media;
use Modules\Media\Models\MediaFile;
use Modules\Media\Models\MediaSource;
use Modules\Media\Models\MediaTranslation;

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

    /**
     * Seed a Media with a default content source and file directly through
     * Eloquent, bypassing MediaManager's top-level transaction requirement so it
     * can run inside RefreshDatabase (transaction) tests.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function seedMedia(array $attributes = []): Media
    {
        $publicId = $attributes['public_id'] ?? strtolower((string) Str::ulid());
        $languageId = DB::table('languages')->where('locale', 'en')->value('id');

        $media = Media::query()->create([
            'public_id' => $publicId,
            'is_decorative' => $attributes['is_decorative'] ?? false,
        ]);
        MediaTranslation::query()->create([
            'media_id' => $media->id,
            'language_id' => $languageId,
            'alt' => $attributes['alt'] ?? 'A cat',
            'title' => $attributes['title'] ?? null,
        ]);
        $source = MediaSource::query()->create([
            'media_id' => $media->id,
            'profile' => 'content',
            'key' => 'default',
            'priority' => null,
        ]);
        MediaFile::query()->create([
            'source_id' => $source->id,
            'format' => $attributes['format'] ?? 'png',
            'mime_type' => $attributes['mime_type'] ?? 'image/png',
            'width' => $attributes['width'] ?? 1,
            'height' => $attributes['height'] ?? 1,
            'size' => 100,
            'storage_disk' => 'media',
            'storage_key' => $publicId.'/content/default.png',
            'checksum' => str_repeat('0', 64),
            'version' => 1,
            'original_name' => $attributes['original_name'] ?? 'image.png',
            'is_original' => true,
        ]);

        return $media;
    }

    public static function removeMedia(Media $media): void
    {
        MediaTranslation::query()->where('media_id', $media->id)->delete();
        $media->delete();
    }
}
