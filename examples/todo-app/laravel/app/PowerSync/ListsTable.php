<?php

declare(strict_types=1);

namespace App\PowerSync;

use App\Models\TodoList;
use ErgiAliko\PowerSync\SyncTable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

class ListsTable extends SyncTable
{
    public string $model = TodoList::class;

    // The client also sends owner_id. It is ignored: creating() sets the owner.
    public array $writable = ['name', 'created_at'];

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'created_at' => ['date'],
        ];
    }

    public function creating(Model $model, Authenticatable $user): void
    {
        $model->owner_id = $user->getAuthIdentifier();
    }
}
