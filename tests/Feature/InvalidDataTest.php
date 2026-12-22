<?php

declare(strict_types=1);

use ErgiAliko\PowerSync\SyncErrors\SyncError;
use ErgiAliko\PowerSync\Tests\Fixtures\Todo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('drops an invalid field, records it and saves the rest', function () {
    upload([putTodo(['description' => 'Buy milk', 'completed' => 'maybe'])])->assertOk();

    expect(Todo::sole())->description->toBe('Buy milk')->completed->toBeFalse()
        ->and(SyncError::sole())
        ->user_id->toBe('1')
        ->table_name->toBe('todos')
        ->row_id->toBe(TODO_ID)
        ->operation->toBe('PUT')
        ->field->toBe('completed')
        ->value->toBe('"maybe"')
        ->message->toContain('completed');
});

it('keeps the stored value when the new one is invalid', function () {
    upload([putTodo(['description' => 'Buy milk'])]);
    upload([putTodo(['description' => str_repeat('x', 21), 'completed' => 1])])->assertOk();

    expect(Todo::sole())->description->toBe('Buy milk')->completed->toBeTrue();
});

it('records nothing for a valid change or for a required field that was not sent', function () {
    upload([putTodo(['description' => 'Buy milk'])])->assertOk();

    expect(Todo::sole()->description)->toBe('Buy milk')->and(SyncError::count())->toBe(0);
});

it('does not record the same problem again when the upload is retried', function () {
    $batch = [putTodo(['description' => 'Buy milk', 'completed' => 'maybe']), ['op' => 'PUT']];

    upload($batch)->assertOk();
    upload($batch)->assertOk();

    expect(SyncError::count())->toBe(2);
});

it('clears a nullable date sent as an empty string', function () {
    upload([putTodo(['description' => 'Buy milk', 'due_on' => '2026-01-01'])]);
    upload([putTodo(['due_on' => ''])])->assertOk();

    expect(Todo::sole()->due_on)->toBeNull()->and(SyncError::count())->toBe(0);
});

it('drops an empty string for a field that is neither text nor nullable', function () {
    upload([putTodo(['description' => 'Buy milk', 'completed' => 1])]);
    upload([putTodo(['completed' => ''])])->assertOk();

    expect(Todo::sole()->completed)->toBeTrue()
        ->and(SyncError::sole())->field->toBe('completed')->value->toBe('""');
});

it('drops a value that a cast cannot read', function (string $field) {
    upload([putTodo(['description' => 'Buy milk', $field => 'urgent'])])->assertOk();

    expect(Todo::sole())->description->toBe('Buy milk')->{$field}->toBeNull()
        ->and(SyncError::sole()->field)->toBe($field);
})->with(['priority', 'price']);

it('skips a change the database refuses, keeps its data and goes on', function () {
    upload([
        putTodo(['completed' => 1]),
        putTodo(['description' => 'Saved'], OTHER_ID),
    ])->assertOk();

    expect(Todo::sole()->id)->toBe(OTHER_ID)
        ->and(SyncError::sole())
        ->row_id->toBe(TODO_ID)
        ->field->toBeNull()
        ->value->toBe('{"completed":1}')
        ->message->not->toContain('SQL');
});

it('records the bad field too when the change is skipped because of it', function () {
    upload([putTodo(['description' => str_repeat('x', 21)])])->assertOk();

    expect(Todo::count())->toBe(0)
        ->and(SyncError::pluck('field')->all())->toEqualCanonicalizing(['description', null]);
});

it('skips a change that breaks a unique index', function () {
    upload([
        putTodo(['description' => 'One', 'slug' => 'same']),
        putTodo(['description' => 'Two', 'slug' => 'same'], OTHER_ID),
    ])->assertOk();

    expect(Todo::sole()->id)->toBe(TODO_ID)->and(SyncError::sole()->row_id)->toBe(OTHER_ID);
});

it('tries again when another request creates the row first', function () {
    $raced = false;
    Todo::creating(function () use (&$raced) {
        if (! $raced) {
            $raced = true;
            DB::table('todos')->insert(['id' => TODO_ID, 'description' => 'Other request', 'owner' => '1']);
        }
    });

    upload([putTodo(['description' => 'Buy milk'])])->assertOk();

    expect(Todo::sole()->description)->toBe('Buy milk')->and(SyncError::count())->toBe(0);
});

it('records a change that a model event stops', function () {
    Todo::saving(fn () => false);

    upload([putTodo(['description' => 'Buy milk'])])->assertOk();

    expect(SyncError::sole()->value)->toBe('{"description":"Buy milk"}');
});

it('records an entry it cannot use and goes on', function (mixed $entry, ?string $table) {
    upload([$entry, putTodo(['description' => 'Saved'], OTHER_ID)])->assertOk();

    expect(Todo::sole()->id)->toBe(OTHER_ID)->and(SyncError::sole()->table_name)->toBe($table);
})->with([
    'unknown table' => [['op' => 'PUT', 'table' => 'secrets', 'id' => TODO_ID, 'data' => ['a' => 1]], 'secrets'],
    'unknown op' => [['op' => 'MERGE', 'table' => 'todos', 'id' => TODO_ID], 'todos'],
    'missing id' => [['op' => 'PUT', 'table' => 'todos', 'data' => []], 'todos'],
    'data is not an object' => [['op' => 'PUT', 'table' => 'todos', 'id' => TODO_ID, 'data' => 'text'], 'todos'],
    'not an object' => ['text', null],
]);

it('answers 500 when the server is at fault', function (string $brokenTable) {
    Schema::drop($brokenTable);

    upload([putTodo(['description' => 'Buy milk', 'completed' => 'maybe'])])->assertServerError();
})->with(['todos', 'sync_errors']);

it('records values that Postgres cannot store', function (array $entry) {
    upload([$entry, putTodo(['description' => 'Saved'], OTHER_ID)])->assertOk();

    expect(Todo::sole()->id)->toBe(OTHER_ID)->and(SyncError::whereNull('field')->count())->toBe(1);
})->with([
    'id is not a uuid' => [['op' => 'PUT', 'table' => 'todos', 'id' => 'abc', 'data' => ['description' => 'x']]],
    'NUL in the id' => [['op' => 'PUT', 'table' => 'todos', 'id' => "a\0b", 'data' => ['description' => 'x']]],
    'NUL in the table name' => [['op' => 'PUT', 'table' => "to\0dos", 'id' => TODO_ID, 'data' => ['description' => 'x']]],
    'text too long for its column' => [putTodo(['description' => 'x', 'slug' => str_repeat('x', 300)])],
])->skip(fn () => config('database.default') !== 'pgsql', 'Only on Postgres');
