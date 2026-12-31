<?php

namespace Tests\Support;

use Modules\Core\Language\Services\LanguagePackCatalogWriter;
use RuntimeException;

final class FailingLanguagePackCatalogWriter extends LanguagePackCatalogWriter
{
    public int $writes = 0;

    public function __construct(private readonly int $failAt = 2) {}

    protected function writeFile(string $path, string $contents, ?array $allowedDirectories = null): void
    {
        $this->writes++;

        if ($this->writes === $this->failAt) {
            throw new RuntimeException('Simulated catalog write failure.');
        }

        parent::writeFile($path, $contents, $allowedDirectories);
    }
}
