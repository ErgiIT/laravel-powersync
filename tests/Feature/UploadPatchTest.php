<?php

declare(strict_types=1);

use ErgiAliko\PowerSync\SyncErrors\SyncError;
use ErgiAliko\PowerSync\Tests\Fixtures\Todo;

it('changes only the fields that were sent', function () {
    upload([putTodo(['description' => 'Buy milk', 'due_on' => '2026-01-01'])]);
    upload([patchTodo(['completed' => 1])])->assertOk();

    expect(Todo::sole())
        ->description->toBe('Buy milk')
        ->completed->toBeTrue()
        ->due_on->toDateString()->toBe('2026-01-01')
        ->and(SyncError::count())->toBe(0);
});

it('patches a row created earlier in the same batch', function () {
    upload([putTodo(['description' => 'Buy milk']), patchTodo(['description' => 'Buy bread'])])->assertOk();

    expect(Todo::sole()->description)->toBe('Buy bread');
});

it('never creates a row, and records the change', function () {
    upload([patchTodo(['description' => 'Buy milk'])])->assertOk();

    expect(Todo::count())->toBe(0)
        ->and(SyncError::sole())->operation->toBe('PATCH')->value->toBe('{"description":"Buy milk"}');
});

it('drops a bad field and saves the others', function () {
    upload([putTodo(['description' => 'Buy milk'])]);
    upload([patchTodo(['description' => 'Buy bread', 'completed' => 'maybe'])])->assertOk();

    expect(Todo::sole()->description)->toBe('Buy bread')->and(SyncError::sole()->field)->toBe('completed');
});
