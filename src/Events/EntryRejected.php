<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Events;

use ErgiAliko\PowerSync\SyncErrors\SyncError;

/** A field was dropped, or a whole change was skipped. Sent once for each new sync error. */
final readonly class EntryRejected
{
    public function __construct(public SyncError $error) {}
}
