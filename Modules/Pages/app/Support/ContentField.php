<?php

namespace Modules\Pages\Support;

use Modules\Pages\Enums\ContentFieldType;

final readonly class ContentField
{
    public function __construct(
        public string $key,
        public ContentFieldType $type,
        public bool $required,
        public string $labelKey,
        public bool $multiline = false,
    ) {}
}
