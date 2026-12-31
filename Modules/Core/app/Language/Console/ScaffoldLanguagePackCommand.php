<?php

namespace Modules\Core\Language\Console;

use Modules\Core\Language\Exceptions\LanguageOperationException;
use Modules\Core\Language\Services\LanguagePackManager;

class ScaffoldLanguagePackCommand extends LanguageCommand
{
    protected $signature = 'cms:language:pack:scaffold
        {locale : CMS locale}
        {directory : Destination directory for the new pack}
        {--url-prefix= : Required URL prefix (xx or xx-xx)}
        {--name= : Required display name}
        {--native-name= : Required native display name}
        {--text-direction=ltr : Text direction (ltr or rtl)}';

    protected $description = 'Create a new manual CMS language pack from the current English catalogs';

    public function handle(LanguagePackManager $packs): int
    {
        return $this->runSafely(function () use ($packs) {
            foreach (['url-prefix', 'name', 'native-name'] as $option) {
                $value = $this->option($option);

                if (! is_string($value) || trim($value) === '') {
                    throw new LanguageOperationException("Option [--{$option}] is required.");
                }
            }

            $pack = $packs->scaffold(
                (string) $this->argument('locale'),
                (string) $this->argument('directory'),
                (string) $this->option('url-prefix'),
                (string) $this->option('name'),
                (string) $this->option('native-name'),
                (string) ($this->option('text-direction') ?? 'ltr'),
            );

            $this->components->info("Language pack scaffolded at [{$this->argument('directory')}] for locale [{$pack->locale}].");
        });
    }
}
