<?php

namespace Modules\Media\Support;

use Modules\Media\Enums\MediaFormat;

final readonly class ValidatedMediaFile
{
    public function __construct(
        public MediaFormat $format,
        public string $mimeType,
        public int $width,
        public int $height,
        public int $size,
        public string $originalName,
        public string $checksum,
    ) {}
}
