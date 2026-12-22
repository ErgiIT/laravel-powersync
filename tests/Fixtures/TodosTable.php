<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Tests\Fixtures;

use ErgiAliko\PowerSync\SyncTable;

class TodosTable extends SyncTable
{
    public string $model = Todo::class;

    public array $writable = ['description', 'completed', 'due_on', 'priority', 'slug'];

    public function rules(): array
    {
        // No rule for priority and slug, so tests can reach the cast and the database.
        return [
            'description' => ['string', 'max:20'],
            'completed' => ['required', 'boolean'],
            'due_on' => ['nullable', 'date'],
        ];
    }
}
