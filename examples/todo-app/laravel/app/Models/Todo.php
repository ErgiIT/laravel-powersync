<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Todo extends Model
{
    use HasUuids;

    protected $casts = ['completed' => 'boolean', 'completed_at' => 'datetime'];

    public function list(): BelongsTo
    {
        return $this->belongsTo(TodoList::class);
    }
}
