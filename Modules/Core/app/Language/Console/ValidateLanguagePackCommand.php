<?php

namespace Modules\Core\Language\Console;

use Modules\Core\Language\Services\LanguagePackManager;

class ValidateLanguagePackCommand extends LanguageCommand
{
    protected $signature = 'cms:language:pack:validate {path : Language pack directory}';

    protected $description = 'Validate a manual CMS language pack without writing files or database records';

    public function handle(LanguagePackManager $packs): int
    {
        return $this->runSafely(function () use ($packs) {
            $pack = $packs->validate((string) $this->argument('path'));
            $this->components->info("Language pack [{$pack->locale}] version [{$pack->version}] is valid.");
        });
    }
}
