<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Implementation programme phase with a sign-off gate.
 */
class ProgrammePhase extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'signed_off_at' => 'datetime',
        ];
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ProgrammeTask::class);
    }

    public function getProgressAttribute(): int
    {
        $tasks = $this->relationLoaded('tasks') ? $this->tasks : $this->tasks()->get();

        return $tasks->isEmpty() ? 0 : (int) round($tasks->where('done', true)->count() / $tasks->count() * 100);
    }
}
