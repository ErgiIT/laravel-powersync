<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync;

use Illuminate\Database\Eloquent\Model;

abstract class SyncTable
{
    /** @var class-string<Model> */
    public string $model;

    /** @var list<string> The only fields a device can set. */
    public array $writable = [];

    /**
     * Laravel validation rules. Only the fields the device sent are checked.
     *
     * @return array<string, mixed>
     */
    abstract public function rules(): array;
}
