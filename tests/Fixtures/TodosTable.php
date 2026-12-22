<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Tests\Fixtures;

use ErgiAliko\PowerSync\PartialPayload;
use ErgiAliko\PowerSync\SyncTable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

class TodosTable extends SyncTable
{
    public string $model = Todo::class;

    public array $writable = ['description', 'completed', 'completed_at', 'due_on', 'price', 'priority', 'slug', 'list_id', 'parent_id'];

    public array $references = ['list_id', 'parent_id'];

    public function rules(): array
    {
        // No rule for price, priority, slug and parent_id, so tests can reach the cast and the database.
        return [
            'description' => ['string', 'max:20'],
            'completed' => ['required', 'boolean'],
            'completed_at' => ['nullable', 'date'],
            'due_on' => ['nullable', 'date'],
            'list_id' => ['nullable', 'uuid', 'exists:lists,id'],
        ];
    }

    public function validateWithExisting(PartialPayload $payload, ?Model $existing): void
    {
        $completed = $payload->valueOrStored('completed', $existing);

        if ($payload->has('completed_at') && $payload->get('completed_at') !== null && ! $completed) {
            $payload->reject('completed_at', 'A todo needs to be completed before it has a completion time.');
        }
    }

    public function creating(Model $model, Authenticatable $user): void
    {
        $model->owner = (string) $user->getAuthIdentifier();
    }
}
