<?php

namespace Modules\Pages\Contracts;

use Modules\Pages\Support\ContentField;

interface ContentType
{
    public function identifier(): string;

    public function name(): string;

    public function editor(): ?string;

    public function contentKey(): ?string;

    public function isSystem(): bool;

    public function policy(): SanitizationPolicy;

    /** @return list<ContentField> */
    public function fields(): array;

    public function field(string $key): ?ContentField;
}
