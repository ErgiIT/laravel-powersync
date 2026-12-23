<?php

declare(strict_types=1);

namespace App\PowerSync;

use App\Models\Todo;
use ErgiAliko\PowerSync\PartialPayload;
use ErgiAliko\PowerSync\SyncTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class TodosTable extends SyncTable
{
    public string $model = Todo::class;

    public array $writable = ['description', 'completed', 'completed_at', 'created_at', 'list_id'];

    public array $references = ['list_id'];

    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:500'],
            'completed' => ['boolean'],
            'completed_at' => ['nullable', 'date'],
            'created_at' => ['date'],
            // Only the user's own lists: the update policy can't see a todo being moved into someone else's list.
            'list_id' => ['uuid', Rule::exists('lists', 'id')->where('owner_id', Auth::id())],
        ];
    }

    public function validateWithExisting(PartialPayload $payload, ?Model $existing): void
    {
        $completed = $payload->valueOrStored('completed', $existing);

        if ($payload->has('completed_at') && $payload->get('completed_at') !== null && ! $completed) {
            $payload->reject('completed_at', 'A todo needs to be completed before it has a completion time.');
        }
    }
}
