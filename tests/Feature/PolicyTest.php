<?php

declare(strict_types=1);

use ErgiAliko\PowerSync\SyncErrors\SyncError;
use ErgiAliko\PowerSync\Tests\Fixtures\Todo;
use ErgiAliko\PowerSync\Tests\Fixtures\TodosTable;
use ErgiAliko\PowerSync\Upload\TableRegistry;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;

it('sets the owner of a new row on the server', function () {
    upload([putTodo(['description' => 'Buy milk'])], userId: 7)->assertOk();

    expect(Todo::sole()->owner)->toBe('7');
});

it('skips and records a create that the policy denies', function () {
    upload([putTodo(['description' => 'forbidden'])])->assertOk();

    expect(Todo::count())->toBe(0)->and(SyncError::sole()->message)->toContain('not allowed');
});

it("does not let a user change another user's row", function (array $entry) {
    upload([putTodo(['description' => 'Buy milk'])], userId: 1);
    upload([$entry, putTodo(['description' => 'Mine'], OTHER_ID)], userId: 2)->assertOk();

    expect(Todo::find(TODO_ID))->description->toBe('Buy milk')->owner->toBe('1')
        ->and(Todo::find(OTHER_ID)->owner)->toBe('2')
        ->and(SyncError::sole())->user_id->toBe('2')->row_id->toBe(TODO_ID);
})->with([
    'put' => fn () => putTodo(['description' => 'Stolen']),
    'patch' => fn () => patchTodo(['description' => 'Stolen']),
    'delete' => fn () => deleteTodo(),
]);

it('stores the message of the policy', function () {
    upload([putTodo(['description' => 'Buy milk'])], userId: 1);
    upload([patchTodo(['description' => 'Stolen'])], userId: 2);

    expect(SyncError::sole()->message)->toBe('This todo is not yours.');
});

it('checks the stored row, not the values the device sent', function () {
    Gate::policy(Todo::class, DescriptionPolicy::class);
    upload([putTodo(['description' => 'locked'])]);
    upload([patchTodo(['description' => 'open'])])->assertOk();

    expect(Todo::sole()->description)->toBe('locked');
});

it('accepts a retried create when the policy denies updates', function () {
    Gate::policy(Todo::class, CreateOnlyPolicy::class);
    $batch = [putTodo(['description' => 'Buy milk', 'completed' => 1, 'due_on' => '2026-01-01', 'priority' => 'high'])];

    upload($batch)->assertOk();
    upload($batch)->assertOk();

    expect(Todo::count())->toBe(1)->and(SyncError::count())->toBe(0);
});

it('refuses a table whose model has no policy', function () {
    config(['powersync.tables' => ['users' => UsersTable::class]]);

    expect(fn () => app(TableRegistry::class)->verify())->toThrow(LogicException::class, 'needs a policy');
    upload([['op' => 'PUT', 'table' => 'users', 'id' => '1', 'data' => []]])->assertServerError();
});

class UsersTable extends TodosTable
{
    public string $model = User::class;
}

class DescriptionPolicy
{
    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Todo $todo): bool
    {
        return $todo->description !== 'locked';
    }
}

class CreateOnlyPolicy
{
    public function create(User $user): bool
    {
        return true;
    }
}
