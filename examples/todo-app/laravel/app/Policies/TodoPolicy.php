<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Todo;
use App\Models\User;

class TodoPolicy
{
    public function create(User $user, Todo $todo): bool
    {
        return $this->ownsList($user, $todo);
    }

    public function update(User $user, Todo $todo): bool
    {
        return $this->ownsList($user, $todo);
    }

    public function delete(User $user, Todo $todo): bool
    {
        return $this->ownsList($user, $todo);
    }

    private function ownsList(User $user, Todo $todo): bool
    {
        return $todo->list?->owner_id === $user->id;
    }
}
