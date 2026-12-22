<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Tests\Fixtures;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Auth\User;

class TodoPolicy
{
    public function create(User $user, Todo $todo): bool
    {
        return $todo->owner === (string) $user->id && $todo->description !== 'forbidden';
    }

    public function update(User $user, Todo $todo): Response
    {
        return $todo->owner === (string) $user->id ? Response::allow() : Response::deny('This todo is not yours.');
    }

    public function delete(User $user, Todo $todo): bool
    {
        return $todo->owner === (string) $user->id;
    }
}
