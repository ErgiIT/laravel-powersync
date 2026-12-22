<?php

declare(strict_types=1);

use ErgiAliko\PowerSync\SyncErrors\SyncError;
use ErgiAliko\PowerSync\Tests\Fixtures\Todo;
use Illuminate\Support\Facades\DB;

const LIST_ID = '0193f0a0-0000-7000-8000-00000000000a';

beforeEach(function () {
    DB::table('lists')->insert(['id' => LIST_ID]);
    upload([putTodo(['description' => 'Buy milk', 'list_id' => LIST_ID, 'parent_id' => OTHER_ID])])->assertOk();
});

it('drops a bad reference, keeps the stored one and saves the rest', function (string $value) {
    upload([patchTodo(['list_id' => $value, 'completed' => 1])])->assertOk();

    expect(Todo::sole())->list_id->toBe(LIST_ID)->completed->toBeTrue()
        ->and(SyncError::sole()->field)->toBe('list_id');
})->with([
    'row does not exist' => OTHER_ID,
    'not a uuid' => 'abc',
    'empty string' => '',
]);

it('clears a nullable reference only when null was sent', function () {
    upload([patchTodo(['list_id' => null])])->assertOk();

    expect(Todo::sole()->list_id)->toBeNull()->and(SyncError::count())->toBe(0);
});

it('does not clear a reference that is not marked nullable', function () {
    upload([patchTodo(['parent_id' => null])])->assertOk();

    expect(Todo::sole()->parent_id)->toBe(OTHER_ID)->and(SyncError::sole()->field)->toBe('parent_id');
});
