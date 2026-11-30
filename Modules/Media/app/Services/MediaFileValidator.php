<?php

namespace Modules\Media\Services;

use Illuminate\Http\UploadedFile;
use Modules\Media\Enums\MediaFormat;
use Modules\Media\Exceptions\MediaOperationException;
use Modules\Media\Support\ValidatedMediaFile;

class MediaFileValidator
{
    public function validate(UploadedFile $file): ValidatedMediaFile
    {
        if (! $file->isValid()) {
            throw new MediaOperationException(MediaOperationException::INVALID_FILE, 'The uploaded file is not valid.');
        }

        $size = $file->getSize();
        if (! is_int($size) || $size < 1) {
            throw new MediaOperationException(MediaOperationException::INVALID_FILE, 'The uploaded file is empty.');
        }

        if ($size > (int) config('media.limits.file_bytes')) {
            throw new MediaOperationException(MediaOperationException::TOO_LARGE, 'The uploaded file exceeds the size limit.');
        }

        $path = $file->getRealPath();
        $mimeType = $path === false ? null : $this->detectMimeType($path);
        $format = is_string($mimeType) ? MediaFormat::fromMimeType($mimeType) : null;

        if ($format === null || ! in_array($format->value, (array) config('media.formats'), true)) {
            throw new MediaOperationException(MediaOperationException::INVALID_FILE, 'The uploaded file type is not allowed.');
        }

        $originalName = $this->sanitizedOriginalName($file, $format);
        $extension = strtolower(pathinfo((string) $file->getClientOriginalName(), PATHINFO_EXTENSION));

        if ($extension !== '' && ! in_array($extension, $format->extensions(), true)) {
            throw new MediaOperationException(MediaOperationException::INVALID_FILE, 'The file name extension does not match its content.');
        }

        $dimensions = $path === false ? false : @getimagesize($path);

        if ($dimensions === false || ! isset($dimensions[0], $dimensions[1]) || ($dimensions['mime'] ?? null) !== $mimeType) {
            throw new MediaOperationException(MediaOperationException::INVALID_FILE, 'The uploaded file is not a readable image.');
        }

        $width = (int) $dimensions[0];
        $height = (int) $dimensions[1];

        if ($width < (int) config('media.limits.min_width')
            || $height < (int) config('media.limits.min_height')
            || $width > (int) config('media.limits.max_width')
            || $height > (int) config('media.limits.max_height')
            || ($width * $height) > (int) config('media.limits.max_pixels')) {
            throw new MediaOperationException(MediaOperationException::DIMENSIONS, 'The image dimensions are not supported.');
        }

        $checksum = $path === false ? false : hash_file('sha256', $path);
        if ($checksum === false) {
            throw new MediaOperationException(MediaOperationException::INVALID_FILE, 'The uploaded file could not be read.');
        }

        return new ValidatedMediaFile(
            format: $format,
            mimeType: $mimeType,
            width: $width,
            height: $height,
            size: $size,
            originalName: $originalName,
            checksum: $checksum,
        );
    }

    private function detectMimeType(string $path): ?string
    {
        if (! class_exists(\finfo::class)) {
            return null;
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        return is_string($mimeType) && $mimeType !== '' ? $mimeType : null;
    }

    private function sanitizedOriginalName(UploadedFile $file, MediaFormat $format): string
    {
        $name = str_replace('\\', '/', (string) $file->getClientOriginalName());
        $name = basename($name);

        if (! mb_check_encoding($name, 'UTF-8')) {
            return 'image.'.$format->value;
        }

        $name = preg_replace('/[\p{Cc}\p{Zl}\p{Zp}\x{2800}\x{3164}\x{115F}\x{1160}\x{FFA0}]/u', '', $name) ?? '';
        $name = preg_replace_callback(
            '/\p{Cf}/u',
            fn (array $match): string => $match[0] === "\u{200D}" ? $match[0] : '',
            $name,
        ) ?? '';
        $name = trim($name);

        if ($name === '') {
            $name = 'image.'.$format->value;
        }

        return mb_substr($name, 0, 255, 'UTF-8');
    }
}
