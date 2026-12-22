<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Upload;

use ErgiAliko\PowerSync\SyncTable;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Container\Container;
use LogicException;

class TableRegistry
{
    public function __construct(
        private readonly Container $container,
        private readonly Gate $gate,
    ) {}

    /** Throws when a listed table is not set up correctly. */
    public function verify(): void
    {
        foreach (array_keys(config('powersync.tables')) as $table) {
            $this->find((string) $table);
        }
    }

    public function find(string $table): ?SyncTable
    {
        // Not config("powersync.tables.{$table}"): a dot in a device-sent name would be read as a path.
        $class = config('powersync.tables')[$table] ?? null;

        if ($class === null) {
            return null;
        }

        if (! is_subclass_of($class, SyncTable::class)) {
            throw new LogicException("The powersync table [{$table}] must point to a class that extends ".SyncTable::class.'.');
        }

        $syncTable = $this->container->make($class);

        if ($this->gate->getPolicyFor($syncTable->model) === null) {
            throw new LogicException("The model [{$syncTable->model}] needs a policy before devices can upload to [{$table}].");
        }

        return $syncTable;
    }
}
