<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Upload;

use ErgiAliko\PowerSync\SyncTable;
use Illuminate\Contracts\Container\Container;
use LogicException;

class TableRegistry
{
    public function __construct(private readonly Container $container) {}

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

        return $this->container->make($class);
    }
}
