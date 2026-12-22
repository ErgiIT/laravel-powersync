<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync;

use Illuminate\Database\Eloquent\Model;

/**
 * The valid fields of one change. A field that is not here is unchanged, not empty.
 * Values have the model's casts applied, so they compare correctly with stored ones.
 */
class PartialPayload
{
    /** @var array<string, string> */
    private array $rejected = [];

    /** @param array<string, mixed> $values */
    public function __construct(private array $values) {}

    /** The field was sent, even if as null. */
    public function has(string $field): bool
    {
        return array_key_exists($field, $this->values);
    }

    public function get(string $field): mixed
    {
        return $this->values[$field] ?? null;
    }

    /** The value after this change. */
    public function valueOrStored(string $field, ?Model $existing): mixed
    {
        return $this->has($field) ? $this->values[$field] : $existing?->getAttribute($field);
    }

    /** The field was sent as null or empty. */
    public function isClearing(string $field): bool
    {
        return $this->has($field) && blank($this->values[$field]);
    }

    /** The field has a value after this change. */
    public function isPresentOrUnchanged(string $field, ?Model $existing): bool
    {
        return filled($this->valueOrStored($field, $existing));
    }

    /** Drop the field and record why. The stored value stays, and the other fields are still saved. */
    public function reject(string $field, string $message): void
    {
        unset($this->values[$field]);

        $this->rejected[$field] ??= $message;
    }

    /** @return array<string, string> field => message */
    public function rejected(): array
    {
        return $this->rejected;
    }
}
