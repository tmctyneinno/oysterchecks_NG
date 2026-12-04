<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgrammeTask extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'done' => 'boolean',
            'due_at' => 'datetime',
            'done_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ProgrammeTask $task) {
            if ($task->isDirty('done')) {
                $task->done_at = $task->done ? now() : null;
            }
        });
    }

    public function phase(): BelongsTo
    {
        return $this->belongsTo(ProgrammePhase::class, 'programme_phase_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
