<?php

declare(strict_types=1);

use ErgiAliko\PowerSync\Events\EntryApplied;
use ErgiAliko\PowerSync\Events\EntryRejected;
use ErgiAliko\PowerSync\SyncErrors\SyncError;
use ErgiAliko\PowerSync\Tests\Fixtures\Todo;
use ErgiAliko\PowerSync\Upload\Operation;
use Illuminate\Support\Facades\Event;

it('sends EntryApplied once for each saved change, and not for a retry', function () {
    Event::fake([EntryApplied::class]);
    $batch = [putTodo(['description' => 'Buy milk']), deleteTodo()];

    upload([$batch[0]]);
    upload([$batch[0]]);
    Event::assertDispatchedTimes(EntryApplied::class, 1);
    Event::assertDispatched(fn (EntryApplied $event) => $event->userId === 1
        && $event->entry->op === Operation::Put
        && $event->model->description === 'Buy milk');

    upload([$batch[1]]);
    upload([$batch[1]]);
    Event::assertDispatchedTimes(EntryApplied::class, 2);
});

it('sends EntryRejected once for each sync error, and not for a retry', function () {
    Event::fake([EntryApplied::class, EntryRejected::class]);
    $batch = [putTodo(['description' => 'Buy milk', 'completed' => 'maybe']), patchTodo(['description' => 'x'], OTHER_ID)];

    upload($batch);
    upload($batch);

    Event::assertDispatchedTimes(EntryRejected::class, 2);
    Event::assertDispatched(fn (EntryRejected $event) => $event->error->field === 'completed');
    Event::assertDispatchedTimes(EntryApplied::class, 1);
});

it('sends nothing as applied when a change is skipped', function () {
    Event::fake([EntryApplied::class]);
    upload([patchTodo(['description' => 'x'])]);

    Event::assertNotDispatched(EntryApplied::class);
});

it('keeps the change and its errors when a listener fails', function () {
    Event::listen(EntryApplied::class, fn () => throw new RuntimeException('Listener failure'));
    $batch = [putTodo(['description' => 'Buy milk', 'completed' => 'maybe'])];

    upload($batch)->assertServerError();
    expect(Todo::count())->toBe(1)->and(SyncError::count())->toBe(1);

    upload($batch)->assertOk();
});

it('can be queued after a delete', function () {
    $queued = null;
    Event::listen(function (EntryApplied $event) use (&$queued) {
        $queued = serialize($event);
    });
    upload([putTodo(['description' => 'Buy milk'])]);
    Todo::query()->withoutGlobalScopes()->forceDelete();

    expect(unserialize($queued)->model->description)->toBe('Buy milk');
});
