<?php

declare(strict_types=1);

use ErgiAliko\PowerSync\SyncErrors\SyncError;
use ErgiAliko\PowerSync\Tests\Fixtures\Todo;

it('deletes a row', function () {
    upload([putTodo(['description' => 'Buy milk']), putTodo(['description' => 'Keep'], OTHER_ID)]);
    upload([deleteTodo()])->assertOk();

    expect(Todo::sole()->id)->toBe(OTHER_ID);
});

it('does nothing when the row does not exist', function () {
    upload([deleteTodo()])->assertOk();

    expect(SyncError::count())->toBe(0);
});

it('keeps the first deletion time when the upload is retried', function () {
    upload([putTodo(['description' => 'Buy milk']), deleteTodo()]);
    $first = Todo::withTrashed()->sole()->deleted_at;
    $this->travel(1)->hours();
    upload([deleteTodo()])->assertOk();

    expect(Todo::withTrashed()->sole()->deleted_at->equalTo($first))->toBeTrue()->and(SyncError::count())->toBe(0);
});

it('records a delete that a model event stops', function () {
    Todo::deleting(fn () => false);
    upload([putTodo(['description' => 'Buy milk']), deleteTodo()])->assertOk();

    expect(Todo::count())->toBe(1)->and(SyncError::sole()->operation)->toBe('DELETE');
});
