<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Upload;

use ErgiAliko\PowerSync\SyncErrors\SyncErrorRecorder;
use ErgiAliko\PowerSync\SyncTable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Validation\Factory as ValidatorFactory;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use TypeError;
use ValueError;

class EntryApplier
{
    public function __construct(
        private readonly ValidatorFactory $validator,
        private readonly SyncErrorRecorder $errors,
    ) {}

    public function apply(SyncTable $table, CrudEntry $entry, Authenticatable $user): void
    {
        if ($entry->op !== Operation::Put) {
            // Not a RejectedEntry: a 200 would make the device drop a change that is valid.
            throw new RuntimeException("{$entry->op->value} is not supported yet.");
        }

        /** @var array<string, string> $dropped field => message */
        $dropped = [];
        $skipped = null;

        try {
            $fields = $this->validFields($table, $entry, $dropped);

            try {
                $this->put($table, $entry, $fields, $dropped);
            } catch (UniqueConstraintViolationException) {
                // Another request may have just created this row. The second time it is found and updated.
                $this->put($table, $entry, $fields, $dropped);
            }
        } catch (RejectedEntry $e) {
            $skipped = $e->getMessage();
        } catch (QueryException $e) {
            if (! $this->isCausedByData($e)) {
                throw $e;
            }

            report($e);
            $skipped = 'The database refused this change.';
        }

        foreach ($dropped as $field => $message) {
            $this->errors->field($user, $entry, $field, $message);
        }

        if ($skipped !== null) {
            $this->errors->skipped($user, $entry, $skipped);
        }
    }

    /**
     * @param  array<string, string>  $dropped
     * @return array<string, mixed>
     */
    private function validFields(SyncTable $table, CrudEntry $entry, array &$dropped): array
    {
        $fields = Arr::only($entry->data, $table->writable);

        // Rules for fields that were not sent are left out: absent means unchanged, so `required` must not fail.
        $rules = Arr::where(
            $table->rules(),
            fn (mixed $rule, string $key): bool => array_key_exists(Str::before($key, '.'), $fields),
        );

        foreach ($fields as $field => $value) {
            if (is_string($value) && trim($value) === '' && isset($rules[$field]) && ! $this->isText($rules[$field])) {
                // Laravel skips most rules for a blank string, so '' would reach a date or uuid column and fail there.
                $fields[$field] = null;
            }
        }

        foreach ($this->validator->make($fields, $rules)->errors()->messages() as $key => $messages) {
            $field = Str::before($key, '.');
            $dropped[$field] = trim(($dropped[$field] ?? '').' '.implode(' ', $messages));
        }

        return array_diff_key($fields, $dropped);
    }

    private function isText(mixed $rules): bool
    {
        return in_array('string', is_string($rules) ? explode('|', $rules) : Arr::wrap($rules), true);
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  array<string, string>  $dropped
     */
    private function put(SyncTable $table, CrudEntry $entry, array $fields, array &$dropped): void
    {
        $model = new $table->model;

        $model->getConnection()->transaction(function () use ($model, $entry, $fields, &$dropped): void {
            // Without scopes: a soft-deleted or hidden row still owns the id, and inserting it again would always fail.
            $row = $model->newQueryWithoutScopes()->lockForUpdate()->find($entry->id) ?? $model;

            foreach ($fields as $field => $value) {
                try {
                    $row->setAttribute($field, $value);
                } catch (InvalidArgumentException|TypeError|ValueError) {
                    // A cast (date, enum) could not read a value that the rules let through.
                    $dropped[$field] = "The {$field} field has a value that can't be read.";
                }
            }

            if (! $row->exists) {
                $row->setAttribute($row->getKeyName(), $entry->id);
            }

            if (! $row->save()) {
                throw new RejectedEntry('The app refused this change.');
            }
        });
    }

    private function isCausedByData(QueryException $e): bool
    {
        // SQLSTATE class 22: a value the column can't hold. Class 23: a constraint. Retrying can't fix either.
        return in_array(substr((string) $e->getCode(), 0, 2), ['22', '23'], true);
    }
}
