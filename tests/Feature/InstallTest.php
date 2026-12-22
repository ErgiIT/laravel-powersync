<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;

beforeEach(function () {
    $this->base = storage_path('app-copy');
    (new Filesystem)->makeDirectory($this->base.'/database/migrations', recursive: true);
    (new Filesystem)->makeDirectory($this->base.'/config');
    $this->app->useDatabasePath($this->base.'/database');
    $this->app->useConfigPath($this->base.'/config');

    // The publish targets were worked out at boot, before the paths above were set.
    (new ErgiAliko\PowerSync\PowerSyncServiceProvider($this->app))->boot();
});

it('publishes the config and one migration, even when run twice', function () {
    $this->artisan('powersync:install')->assertSuccessful();
    file_put_contents($this->base.'/config/powersync.php', '<?php // edited');
    $this->travel(1)->hours();
    $this->artisan('powersync:install')->assertSuccessful();

    expect(glob($this->base.'/database/migrations/*'))->toHaveCount(1)
        ->and(file_get_contents($this->base.'/config/powersync.php'))->toBe('<?php // edited');
});
