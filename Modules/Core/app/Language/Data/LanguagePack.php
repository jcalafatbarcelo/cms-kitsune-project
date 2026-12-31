<?php

namespace Modules\Core\Language\Data;

final readonly class LanguagePack
{
    public function __construct(
        public string $locale,
        public string $urlPrefix,
        public bool $isUrlGeneral,
        public string $name,
        public string $nativeName,
        public string $textDirection,
        public string $version,
        public string $requiresCms,
        public string $coreCatalog,
        public string $baseCatalog,
    ) {}
}
