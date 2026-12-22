<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Tests;

use ErgiAliko\PowerSync\PowerSyncServiceProvider;
use ErgiAliko\PowerSync\Tests\Fixtures\Todo;
use ErgiAliko\PowerSync\Tests\Fixtures\TodoPolicy;
use ErgiAliko\PowerSync\Tests\Fixtures\TodosTable;
use ErgiAliko\PowerSync\Testing\InteractsWithPowerSync;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Orchestra\Testbench\TestCase as Testbench;

abstract class TestCase extends Testbench
{
    use InteractsWithPowerSync;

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

        $app['config']->set('database.default', env('DB_CONNECTION', 'testing'));
        $app['config']->set('powersync.url', 'https://test.powersync.journeyapps.com');
        $app['config']->set('powersync.tables', ['todos' => TodosTable::class]);
        $app['config']->set('powersync.routes.middleware', ['api', 'auth']);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Gate::policy(Todo::class, TodoPolicy::class);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        Schema::dropIfExists('todos');
        Schema::dropIfExists('lists');
        Schema::create('lists', function (Blueprint $table) {
            $table->uuid('id')->primary();
        });
        Schema::create('todos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('description');
            $table->boolean('completed')->default(false);
            $table->dateTime('completed_at')->nullable();
            $table->decimal('price')->nullable();
            $table->date('due_on')->nullable();
            $table->string('priority')->nullable();
            $table->string('slug')->nullable()->unique();
            $table->uuid('list_id')->nullable();
            $table->uuid('parent_id')->nullable();
            $table->string('owner')->default('server');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /** Public, because the functions in Pest.php call it from outside the class. */
    public function uploadBatch(array $batch): TestResponse
    {
        return $this->postPowerSyncBatch($batch);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        (new Filesystem)->deleteDirectory($this->storage);
    }
}
