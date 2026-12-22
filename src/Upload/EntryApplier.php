<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Upload;

use ErgiAliko\PowerSync\Events\EntryApplied;
use ErgiAliko\PowerSync\PartialPayload;
use ErgiAliko\PowerSync\SyncErrors\SyncErrorRecorder;
use ErgiAliko\PowerSync\SyncTable;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Validation\Factory as ValidatorFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Exceptions\MathException;
use Illuminate\Support\Str;
use InvalidArgumentException;
use TypeError;
use ValueError;

class EntryApplier
{
    public function __construct(
        private readonly ValidatorFactory $validator,
        private readonly Gate $gate,
        private readonly SyncErrorRecorder $errors,
        private readonly Dispatcher $events,
    ) {}

    public function apply(SyncTable $table, CrudEntry $entry, Authenticatable $user): void
    {
        /** @var array<string, string> $dropped field => message */
        $dropped = [];
        $skipped = null;
        $changed = null;

        try {
            if ($entry->op === Operation::Delete) {
                $changed = $this->delete($table, $entry, $user);
            } else {
                $fields = $this->validFields($table, $entry, $dropped);

                try {
                    $changed = $this->save($table, $entry, $user, $fields, $dropped);
                } catch (UniqueConstraintViolationException) {
                    // Another request may have just created this row. The second time it is found and updated.
                    $changed = $this->save($table, $entry, $user, $fields, $dropped);
                }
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

        // Last, so a listener that fails can't stop the errors above from being recorded.
        if ($changed !== null) {
            $this->events->dispatch(new EntryApplied($user->getAuthIdentifier(), $entry, $changed));
        }
    }

    /**
     * @param  array<string, string>  $dropped
     * @return array<string, mixed>
     */
    private function validFields(SyncTable $table, CrudEntry $entry, array &$dropped): array
    {
        $fields = Arr::only($entry->data, $table->writable);

        $rules = $table->rules();

        foreach ($fields as $field => $value) {
            $fieldRules = $rules[$field] ?? [];
            $blank = is_string($value) && trim($value) === '';

            if (in_array($field, $table->references, true)) {
                // Only an explicit null on a nullable reference may unlink a row.
                if ($blank || ($value === null && ! $this->hasRule($fieldRules, 'nullable'))) {
                    $dropped[$field] = "The {$field} field can't be empty.";
                    unset($fields[$field]);
                }
            } elseif ($blank && $fieldRules !== [] && ! $this->hasRule($fieldRules, 'string')) {
                // Laravel skips most rules for a blank string, so '' would reach a date or uuid column and fail there.
                $fields[$field] = null;
            }
        }

        // Rules for fields that were not sent are left out: absent means unchanged, so `required` must not fail.
        $rules = Arr::where(
            $rules,
            fn (mixed $rule, string $key): bool => array_key_exists(Str::before($key, '.'), $fields),
        );

        foreach ($this->validator->make($fields, $rules)->errors()->messages() as $key => $messages) {
            $field = Str::before($key, '.');
            $dropped[$field] = trim(($dropped[$field] ?? '').' '.implode(' ', $messages));
        }

        return array_diff_key($fields, $dropped);
    }

    private function hasRule(mixed $rules, string $name): bool
    {
        return in_array($name, is_string($rules) ? explode('|', $rules) : Arr::wrap($rules), true);
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  array<string, string>  $dropped
     * @return Model|null The saved row, or null when nothing changed.
     */
    private function save(SyncTable $table, CrudEntry $entry, Authenticatable $user, array $fields, array &$dropped): ?Model
    {
        $model = new $table->model;

        return $model->getConnection()->transaction(function () use ($model, $table, $entry, $user, $fields, &$dropped): ?Model {
            $stored = $this->findForUpdate($model, $entry);

            if ($stored === null && $entry->op === Operation::Patch) {
                throw new RejectedEntry('This row does not exist.');
            }

            $base = $stored ?? $model;
            $payload = new PartialPayload($this->castValues($base, $fields, $dropped));
            $table->validateWithExisting($payload, $stored === null ? null : clone $stored);

            $row = clone $base;

            foreach ($fields as $field => $value) {
                if ($payload->has($field)) {
                    $row->setAttribute($field, $value);
                }
            }

            $unchanged = $stored !== null && ! $row->isDirty();

            if ($stored === null) {
                $row->setAttribute($row->getKeyName(), $entry->id);
                $table->creating($row, $user);
                $this->authorize($user, 'create', $row);
            } elseif (! $unchanged || ($entry->op === Operation::Patch && $payload->rejected() !== [])) {
                // The stored row, not the changed one: a device must not pass the check with the values it sent.
                $this->authorize($user, 'update', $stored);
            } elseif ($this->gate->forUser($user)->denies('update', $stored)) {
                // A retried create. Its rejected fields were recorded the first time.
                return null;
            }

            // Only after the policy: these messages can say something about a row the user may not see.
            $dropped += $payload->rejected();

            if ($unchanged) {
                return null;
            }

            if (! $row->save()) {
                throw new RejectedEntry('The app refused this change.');
            }

            return $row;
        });
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  array<string, string>  $dropped
     * @return array<string, mixed>
     */
    private function castValues(Model $base, array $fields, array &$dropped): array
    {
        $values = [];

        foreach ($fields as $field => $value) {
            try {
                $probe = clone $base;
                $probe->setAttribute($field, $value);
                $values[$field] = $probe->getAttribute($field);
            } catch (InvalidArgumentException|MathException|TypeError|ValueError) {
                // A cast (date, enum, decimal) could not read a value that the rules let through.
                $dropped[$field] = "The {$field} field has a value that can't be read.";
            }
        }

        return $values;
    }

    /** Returns the deleted row, or null when there was nothing to delete. */
    private function delete(SyncTable $table, CrudEntry $entry, Authenticatable $user): ?Model
    {
        $model = new $table->model;

        return $model->getConnection()->transaction(function () use ($model, $entry, $user): ?Model {
            $row = $this->findForUpdate($model, $entry);

            if ($row === null || (method_exists($row, 'trashed') && $row->trashed())) {
                return null;
            }

            $this->authorize($user, 'delete', $row);

            if (! $row->delete()) {
                throw new RejectedEntry('The app refused this change.');
            }

            return $row;
        });
    }

    private function findForUpdate(Model $model, CrudEntry $entry): ?Model
    {
        // Without scopes: a soft-deleted or hidden row still owns the id, and inserting it again would always fail.
        return $model->newQueryWithoutScopes()->lockForUpdate()->find($entry->id);
    }

    private function authorize(Authenticatable $user, string $ability, Model $row): void
    {
        $response = $this->gate->forUser($user)->inspect($ability, $row);

        if ($response->denied()) {
            throw new RejectedEntry($response->message() ?: 'You are not allowed to make this change.');
        }
    }

    private function isCausedByData(QueryException $e): bool
    {
        // SQLSTATE class 22: a value the column can't hold. Class 23: a constraint. Retrying can't fix either.
        return in_array(substr((string) $e->getCode(), 0, 2), ['22', '23'], true);
    }
}
