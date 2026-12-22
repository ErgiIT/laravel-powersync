<?php

declare(strict_types=1);

namespace ErgiAliko\PowerSync\Tests\Fixtures;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Todo extends Model
{
    use HasUuids, SoftDeletes;

    protected $casts = ['completed' => 'boolean', 'completed_at' => 'datetime', 'due_on' => 'date', 'price' => 'decimal:2', 'priority' => Priority::class];
}
