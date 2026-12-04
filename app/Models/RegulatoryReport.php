<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A regulatory return on the submission calendar (FSA001, PSD001, ...).
 */
class RegulatoryReport extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'automated' => 'boolean',
            'due_at' => 'datetime',
            'prepared_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_id');
    }

    public function getIsOverdueAttribute(): bool
    {
        return $this->state !== 'submitted' && $this->due_at?->isPast();
    }
}
