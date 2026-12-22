<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\SyncErrors;

use ErgiAliko\PowerSync\Events\EntryRejected;
use ErgiAliko\PowerSync\Upload\CrudEntry;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;

class SyncErrorRecorder
{
    public function __construct(private readonly Dispatcher $events) {}

    public function field(Authenticatable $user, CrudEntry $entry, string $field, string $message): void
    {
        $this->record($user, $entry->table, $entry->id, $entry->op->value, $field, $entry->data[$field] ?? null, $message);
    }

    public function skipped(Authenticatable $user, CrudEntry $entry, string $message): void
    {
        $this->record($user, $entry->table, $entry->id, $entry->op->value, null, $entry->data, $message);
    }

    /** For an entry that could not be read: whatever is usable in it is kept. */
    public function unreadable(Authenticatable $user, mixed $payload, string $message): void
    {
        $text = fn (string $key): ?string => is_array($payload) && is_string($payload[$key] ?? null) ? $payload[$key] : null;

        $this->record($user, $text('table'), $text('id'), $text('op'), null, $payload, $message);
    }

    private function record(
        Authenticatable $user,
        ?string $table,
        ?string $rowId,
        ?string $operation,
        ?string $field,
        mixed $value,
        string $message,
    ): void {
        // Postgres refuses NUL characters in text. JSON writes them as \u0000, so `value` is safe.
        $clean = fn (?string $text): ?string => $text === null ? null : str_replace("\0", '', $text);

        // A device can upload the same batch twice: that must not record the same problem twice.
        $error = SyncError::query()->firstOrCreate([
            'user_id' => (string) $user->getAuthIdentifier(),
            'table_name' => $clean($table),
            'row_id' => $clean($rowId),
            'operation' => $clean($operation),
            'field' => $clean($field),
            'value' => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'message' => $clean($message),
        ]);

        if ($error->wasRecentlyCreated) {
            $this->events->dispatch(new EntryRejected($error));
        }
    }
}
