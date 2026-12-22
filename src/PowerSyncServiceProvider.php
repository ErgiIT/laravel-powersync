<?php

declare(strict_types=1);

namespace YourVendor\PowerSync;

use Illuminate\Support\ServiceProvider;

class PowerSyncServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/powersync.php', 'powersync');
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/powersync.php');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/powersync.php' => config_path('powersync.php'),
            ], 'powersync-config');
        }
    }
}
