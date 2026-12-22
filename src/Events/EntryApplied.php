<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Events;

use ErgiAliko\PowerSync\Upload\CrudEntry;
use Illuminate\Database\Eloquent\Model;

/**
 * A change was saved. Not sent when a retry changed nothing.
 *
 * Read values from `$model`: `$entry->data` is what the device sent, including dropped fields.
 */
final readonly class EntryApplied
{
    // No SerializesModels: a queued listener would then look for the row again, and fail after a delete.
    public function __construct(
        public int|string $userId,
        public CrudEntry $entry,
        public Model $model,
    ) {}
}
