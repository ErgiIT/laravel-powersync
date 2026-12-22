<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync;

use ErgiAliko\PowerSync\Console\InstallCommand;
use ErgiAliko\PowerSync\Console\KeysCommand;
use ErgiAliko\PowerSync\Upload\TableRegistry;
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

        // After every provider has booted, because the app may register its policies in one.
        // Not in the console: the error would also stop `php artisan make:policy`.
        $this->app->booted(function (): void {
            if (! $this->app->runningInConsole()) {
                $this->app->make(TableRegistry::class)->verify();
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([InstallCommand::class, KeysCommand::class]);

            $this->publishes([
                __DIR__.'/../config/powersync.php' => config_path('powersync.php'),
            ], 'powersync-config');

            $this->publishesMigrations([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'powersync-migrations');
        }
    }
}
