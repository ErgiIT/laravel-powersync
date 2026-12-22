<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Upload;

use ErgiAliko\PowerSync\SyncErrors\SyncErrorRecorder;
use Illuminate\Contracts\Auth\Authenticatable;

class UploadProcessor
{
    public function __construct(
        private readonly TableRegistry $tables,
        private readonly EntryApplier $applier,
        private readonly SyncErrorRecorder $errors,
    ) {}

    /**
     * A change must be saved, recorded as a sync error, or throw. Returning normally tells the device
     * to delete it from its queue.
     *
     * @param  list<mixed>  $batch
     */
    public function process(array $batch, Authenticatable $user): void
    {
        foreach ($batch as $payload) {
            try {
                $entry = CrudEntry::fromPayload($payload);
            } catch (RejectedEntry $e) {
                $this->errors->unreadable($user, $payload, $e->getMessage());

                continue;
            }

            $table = $this->tables->find($entry->table);

            if ($table === null) {
                $this->errors->skipped($user, $entry, 'This table does not accept uploads.');

                continue;
            }

            $this->applier->apply($table, $entry, $user);
        }
    }
}
