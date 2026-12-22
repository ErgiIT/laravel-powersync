<?php

declare(strict_types=1);

use ErgiAliko\PowerSync\PartialPayload;
use ErgiAliko\PowerSync\SyncErrors\SyncError;
use ErgiAliko\PowerSync\Tests\Fixtures\Todo;
use ErgiAliko\PowerSync\Tests\Fixtures\TodosTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;

const DONE_AT = '2026-01-02 10:00:00';

it('uses the stored value of a field that was not sent', function () {
    upload([putTodo(['description' => 'Buy milk', 'completed' => 1])]);
    upload([patchTodo(['completed_at' => DONE_AT])])->assertOk();

    expect(Todo::sole()->completed_at->toDateTimeString())->toBe(DONE_AT)->and(SyncError::count())->toBe(0);
});

it('drops and records a rejected field, and saves the rest', function () {
    upload([putTodo(['description' => 'Buy milk'])]);
    upload([patchTodo(['completed_at' => DONE_AT, 'description' => 'Buy bread'])])->assertOk();

    expect(Todo::sole())->completed_at->toBeNull()->description->toBe('Buy bread')
        ->and(SyncError::sole())
        ->field->toBe('completed_at')
        ->value->toBe('"'.DONE_AT.'"')
        ->message->toContain('needs to be completed');
});

it('also runs for a new row', function () {
    upload([putTodo(['description' => 'Buy milk', 'completed_at' => DONE_AT])])->assertOk();

    expect(Todo::sole()->completed_at)->toBeNull()->and(SyncError::sole()->field)->toBe('completed_at');
});

it('treats a field that failed its rules as not sent', function () {
    upload([putTodo(['description' => 'Buy milk', 'completed' => 1])]);
    upload([patchTodo(['completed' => 'maybe', 'completed_at' => DONE_AT])])->assertOk();

    expect(Todo::sole()->completed_at)->not->toBeNull()->and(SyncError::sole()->field)->toBe('completed');
});

it('compares a sent date with a stored date', function () {
    config(['powersync.tables' => ['todos' => DueAfterCompletedTable::class]]);
    upload([putTodo(['description' => 'Buy milk', 'due_on' => '2026-01-01'])]);

    upload([patchTodo(['completed_at' => '2025-12-31T23:00:00Z'])])->assertOk();
    expect(SyncError::count())->toBe(0);

    upload([patchTodo(['completed_at' => '2026-01-05T00:00:00Z'])])->assertOk();
    expect(SyncError::sole()->field)->toBe('completed_at')
        ->and(Todo::sole()->completed_at->year)->toBe(2025);
});

it('accepts a retried create with a rejected field when the policy denies updates', function () {
    Gate::policy(Todo::class, NoUpdatePolicy::class);
    $batch = [putTodo(['description' => 'Buy milk', 'completed_at' => DONE_AT])];

    upload($batch)->assertOk();
    upload($batch)->assertOk();

    expect(SyncError::sole()->field)->toBe('completed_at');
});

it("does not record messages about another user's row", function (array $data) {
    upload([putTodo(['description' => 'Buy milk'])], userId: 1);
    upload([patchTodo($data)], userId: 2)->assertOk();

    expect(SyncError::sole())->field->toBeNull()->message->toBe('This todo is not yours.');
})->with([
    'with another field' => [['completed_at' => DONE_AT, 'description' => 'Stolen']],
    'only the rejected field' => [['completed_at' => DONE_AT]],
]);

class DueAfterCompletedTable extends TodosTable
{
    public function validateWithExisting(PartialPayload $payload, ?Model $existing): void
    {
        $due = $payload->valueOrStored('due_on', $existing);

        if ($payload->has('completed_at') && $due !== null && $payload->get('completed_at') > $due) {
            $payload->reject('completed_at', 'Too late.');
        }
    }
}

class NoUpdatePolicy
{
    public function create(User $user): bool
    {
        return true;
    }
}
