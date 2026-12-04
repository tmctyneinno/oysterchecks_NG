<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * First-line control self-assessment submission for a period (YYYY-MM).
 */
class CsaSubmission extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    public function control(): BelongsTo
    {
        return $this->belongsTo(Control::class);
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_id');
    }

    public function getIsOverdueAttribute(): bool
    {
        return $this->submitted_at === null && $this->due_at?->isPast();
    }

    /** Self-assessed result disagrees with the control's tested effectiveness. */
    public function getDivergentAttribute(): bool
    {
        return $this->result !== null && $this->control && $this->control->effectiveness !== 'not_tested'
            && $this->result !== $this->control->effectiveness;
    }
}
