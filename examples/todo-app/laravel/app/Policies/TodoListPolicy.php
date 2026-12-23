<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TodoList;
use App\Models\User;

class TodoListPolicy
{
    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, TodoList $list): bool
    {
        return $list->owner_id === $user->id;
    }

    public function delete(User $user, TodoList $list): bool
    {
        return $list->owner_id === $user->id;
    }
}
