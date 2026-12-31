<?php

namespace Modules\Core\Language\Console;

use Modules\Core\Language\Services\LanguagePackManager;

class UpdateLanguagePackCommand extends LanguageCommand
{
    protected $signature = 'cms:language:pack:update {path : Language pack directory}';

    protected $description = 'Validate and atomically update the UI catalogs of an installed language pack';

    public function handle(LanguagePackManager $packs): int
    {
        return $this->runSafely(function () use ($packs) {
            $language = $packs->update((string) $this->argument('path'));
            $this->components->info("Language [{$language->locale}] UI catalogs updated.");
        });
    }
}
