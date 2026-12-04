<?php

namespace App\Models;

use App\Models\Concerns\GeneratesReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Governance policy with a draft → in_review → approved → retired lifecycle.
 */
class Policy extends Model
{
    use GeneratesReference;

    protected static string $refPrefix = 'POL-';

    protected static int $refPad = 3;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'frameworks' => 'array',
            'risk_ids' => 'array',
            'control_ids' => 'array',
            'obligation_ids' => 'array',
            'review_date' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function history(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PolicyHistory::class)->latest('id');
    }

    public function acknowledgedBy(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(User::class, 'policy_acknowledgements')->withPivot('acknowledged_at');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    public function getAckRateAttribute(): int
    {
        return $this->ack_target > 0 ? (int) round($this->ack_count / $this->ack_target * 100) : 0;
    }

    public function getReviewOverdueAttribute(): bool
    {
        return $this->status === 'approved' && $this->review_date?->isPast();
    }
}
