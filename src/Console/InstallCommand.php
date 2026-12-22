<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Console;

use Illuminate\Console\Command;

class InstallCommand extends Command
{
    protected $signature = 'powersync:install';

    protected $description = 'Publish the PowerSync config and the sync_errors migration';

    public function handle(): int
    {
        $this->callSilently('vendor:publish', ['--tag' => 'powersync-config']);
        $this->info('Config: config/powersync.php');

        // Laravel gives a published migration a new date, so publishing again would add a second copy.
        if (glob(database_path('migrations/*_create_sync_errors_table.php')) === []) {
            $this->callSilently('vendor:publish', ['--tag' => 'powersync-migrations']);
        }

        $this->info('Migration: create_sync_errors_table');

        $this->newLine();
        $this->line('Next:');
        $this->line('  1. php artisan migrate');
        $this->line('  2. php artisan powersync:keys');
        $this->line('  3. Set POWERSYNC_URL in .env');

        return self::SUCCESS;
    }
}
