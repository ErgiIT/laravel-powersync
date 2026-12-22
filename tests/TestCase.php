<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Tests;

use ErgiAliko\PowerSync\PowerSyncServiceProvider;
use Illuminate\Filesystem\Filesystem;
use Orchestra\Testbench\TestCase as Testbench;

abstract class TestCase extends Testbench
{
    private string $storage;

    protected function getPackageProviders($app): array
    {
        return [PowerSyncServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        // A temporary storage folder, so tests never touch a real key file.
        $this->storage = sys_get_temp_dir().'/powersync-'.bin2hex(random_bytes(6));
        (new Filesystem)->makeDirectory($this->storage.'/framework/views', recursive: true);
        $app->useStoragePath($this->storage);

        $app['config']->set('database.default', 'testing');
        $app['config']->set('powersync.url', 'https://test.powersync.journeyapps.com');
        $app['config']->set('powersync.routes.middleware', ['api', 'auth']);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        (new Filesystem)->deleteDirectory($this->storage);
    }
}
