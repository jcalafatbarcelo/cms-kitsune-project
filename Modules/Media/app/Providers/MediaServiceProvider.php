<?php

namespace Modules\Media\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Media\Services\MediaFileValidator;
use Modules\Media\Services\MediaManager;
use Modules\Media\Services\MediaOptionResolver;
use Modules\Media\Services\MediaStorage;
use Modules\Media\Services\MediaUrlGenerator;

class MediaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/media.php', 'media');

        $this->app->singleton(MediaFileValidator::class);
        $this->app->singleton(MediaStorage::class);
        $this->app->singleton(MediaUrlGenerator::class);
        $this->app->singleton(MediaOptionResolver::class);
        $this->app->singleton(MediaManager::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../../routes/admin.php');
    }
}
