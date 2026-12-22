<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Tests\Fixtures;

use ErgiAliko\PowerSync\SyncTable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

class TodosTable extends SyncTable
{
    public string $model = Todo::class;

    public array $writable = ['description', 'completed', 'due_on', 'priority', 'slug', 'list_id', 'parent_id'];

    public array $references = ['list_id', 'parent_id'];

    public function rules(): array
    {
        // No rule for priority, slug and parent_id, so tests can reach the cast and the database.
        return [
            'description' => ['string', 'max:20'],
            'completed' => ['required', 'boolean'],
            'due_on' => ['nullable', 'date'],
            'list_id' => ['nullable', 'uuid', 'exists:lists,id'],
        ];
    }

    public function creating(Model $model, Authenticatable $user): void
    {
        $model->owner = (string) $user->getAuthIdentifier();
    }
}
