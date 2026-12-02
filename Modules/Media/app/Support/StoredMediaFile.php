<?php

namespace Modules\Media\Support;

final readonly class StoredMediaFile
{
    public function __construct(public string $disk, public string $key) {}
}
