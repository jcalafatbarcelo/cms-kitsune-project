<?php

namespace Modules\Core\Language\Console;

use Modules\Core\Language\Services\LanguagePackManager;

class InstallLanguagePackCommand extends LanguageCommand
{
    protected $signature = 'cms:language:pack:install {path : Language pack directory}';

    protected $description = 'Validate and install a manual CMS language pack atomically';

    public function handle(LanguagePackManager $packs): int
    {
        return $this->runSafely(function () use ($packs) {
            $language = $packs->install((string) $this->argument('path'));
            $this->components->info("Language [{$language->locale}] installed as inactive.");
        });
    }
}
