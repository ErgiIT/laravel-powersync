<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

abstract class SyncTable
{
    /** @var class-string<Model> */
    public string $model;

    /** @var list<string> The only fields a device can set. */
    public array $writable = [];

    /** @var list<string> Foreign keys: a bad value is dropped, and never becomes null. */
    public array $references = [];

    /**
     * Laravel validation rules. Only the fields the device sent are checked.
     *
     * @return array<string, mixed>
     */
    abstract public function rules(): array;

    /**
     * Checks that need the stored row, because the device may have sent only one of two related fields.
     * Call `$payload->reject()` to drop a field. `$existing` is null for a new row.
     */
    public function validateWithExisting(PartialPayload $payload, ?Model $existing): void {}

    /**
     * Set what the server owns on a new row, such as its owner. Runs before the `create` policy, and never on updates.
     */
    public function creating(Model $model, Authenticatable $user): void {}
}
