<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Tests\Fixtures;

use ErgiAliko\PowerSync\SyncTable;

class TodosTable extends SyncTable
{
    public string $model = Todo::class;

    public array $writable = ['description', 'completed'];
}
