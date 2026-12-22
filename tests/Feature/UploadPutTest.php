<?php

declare(strict_types=1);

use ErgiAliko\PowerSync\Tests\Fixtures\Todo;
use Illuminate\Foundation\Auth\User;

it('creates a row with the id from the device', function () {
    upload([putTodo(['description' => 'Buy milk', 'completed' => 1])])->assertOk();

    expect(Todo::sole())->id->toBe(TODO_ID)->description->toBe('Buy milk')->completed->toBeTrue();
});

it('gives the same result when the upload is retried', function () {
    $batch = [putTodo(['description' => 'Buy milk'])];

    upload($batch)->assertOk();
    $first = Todo::sole()->toArray();
    $this->travel(1)->hours();
    upload($batch)->assertOk();

    expect(Todo::sole()->toArray())->toBe($first);
});

it('updates an existing row and leaves fields that were not sent', function () {
    upload([putTodo(['description' => 'Buy milk', 'completed' => 1])]);
    upload([putTodo(['description' => 'Buy bread'])])->assertOk();

    expect(Todo::sole())->description->toBe('Buy bread')->completed->toBeTrue();
});

it('ignores fields that are not writable', function () {
    upload([putTodo(['description' => 'Buy milk', 'owner' => 'attacker', 'id' => OTHER_ID])])->assertOk();

    expect(Todo::sole())->id->toBe(TODO_ID)->owner->toBe('server');
});

it('applies entries in the order sent', function () {
    upload([
        putTodo(['description' => 'First']),
        putTodo(['description' => 'Other'], OTHER_ID),
        putTodo(['description' => 'Last']),
    ])->assertOk();

    expect(Todo::find(TODO_ID)->description)->toBe('Last')->and(Todo::count())->toBe(2);
});

it('saves strings exactly as the device sent them', function (string $text) {
    upload([putTodo(['description' => $text])])->assertOk();

    expect(Todo::sole()->description)->toBe($text);
})->with(['empty' => '', 'spaces' => '  two spaces  ']);

it('updates a soft-deleted row without bringing it back', function () {
    upload([putTodo(['description' => 'Buy milk'])]);
    Todo::sole()->delete();

    upload([putTodo(['description' => 'Late retry'])])->assertOk();

    expect(Todo::count())->toBe(0)->and(Todo::withTrashed()->sole()->description)->toBe('Late retry');
});

it('keeps the entries before a failing one', function () {
    upload([
        putTodo(['description' => 'Saved']),
        ['op' => 'PATCH', 'table' => 'todos', 'id' => OTHER_ID, 'data' => []],
    ])->assertServerError();

    expect(Todo::sole()->id)->toBe(TODO_ID);
});

it('never answers 200 for a change it did not save', function (mixed $entry) {
    upload([$entry])->assertServerError();
})->with([
    'patch, not built yet' => [['op' => 'PATCH', 'table' => 'todos', 'id' => TODO_ID, 'data' => []]],
    'delete, not built yet' => [['op' => 'DELETE', 'table' => 'todos', 'id' => TODO_ID]],
]);

it('answers 422 to a malformed batch', function (string $body) {
    $this->actingAs((new User)->forceFill(['id' => 1]))
        ->call('POST', '/api/powersync/upload', server: ['CONTENT_TYPE' => 'application/json'], content: $body)
        ->assertUnprocessable();
})->with(['not json', '{}', '"text"', '{"batch":null}', '{"batch":{"op":"PUT"}}']);

it('accepts an empty batch', function () {
    upload([])->assertOk();
});

it('refuses a guest', function () {
    $this->postJson('/api/powersync/upload', ['batch' => []])->assertUnauthorized();
});
