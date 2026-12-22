<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\SyncErrors;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One dropped field, or one skipped change when `field` is null. `value` is what the device sent, as JSON.
 */
class SyncError extends Model
{
    use HasUuids;

    protected $guarded = [];
}
