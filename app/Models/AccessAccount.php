<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A system account subject to periodic (privileged: 90-day) access review.
 */
class AccessAccount extends Model
{
    public const PRIVILEGED_REVIEW_DAYS = 90;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'groups' => 'array',
            'privileged' => 'boolean',
            'last_reviewed_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    public function getReviewAgeDaysAttribute(): ?int
    {
        return $this->last_reviewed_at ? (int) $this->last_reviewed_at->diffInDays(now()) : null;
    }

    public function getOverdueAttribute(): bool
    {
        return $this->privileged && ($this->review_age_days === null || $this->review_age_days > self::PRIVILEGED_REVIEW_DAYS);
    }
}
