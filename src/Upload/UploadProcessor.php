<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Upload;

use ErgiAliko\PowerSync\SyncTable;
use Illuminate\Support\Arr;
use RuntimeException;

class UploadProcessor
{
    public function __construct(private readonly TableRegistry $tables) {}

    /**
     * Anything not saved must throw until it can be recorded as a sync error:
     * a 200 tells the device to delete the change from its queue.
     *
     * @param  list<mixed>  $batch
     */
    public function process(array $batch): void
    {
        foreach ($batch as $payload) {
            $this->apply(CrudEntry::fromPayload($payload));
        }
    }

    private function apply(CrudEntry $entry): void
    {
        $table = $this->tables->find($entry->table)
            ?? throw new RuntimeException("The table [{$entry->table}] is not listed in config/powersync.php.");

        match ($entry->op) {
            Operation::Put => $this->put($table, $entry),
            default => throw new RuntimeException("{$entry->op->value} is not supported yet."),
        };
    }

    private function put(SyncTable $table, CrudEntry $entry): void
    {
        $model = new $table->model;

        $model->getConnection()->transaction(function () use ($model, $table, $entry): void {
            // Without scopes: a soft-deleted or hidden row still owns the id, and inserting it again would fail for ever.
            $row = $model->newQueryWithoutScopes()->lockForUpdate()->find($entry->id) ?? $model;

            $row->forceFill(Arr::only($entry->data, $table->writable));

            if (! $row->exists) {
                $row->setAttribute($row->getKeyName(), $entry->id);
            }

            if (! $row->save()) {
                throw new RuntimeException("A model event stopped [{$entry->table}] {$entry->id} from being saved.");
            }
        });
    }
}
