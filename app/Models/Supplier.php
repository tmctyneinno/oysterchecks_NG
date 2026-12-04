<?php

namespace App\Models;

use App\Models\Concerns\GeneratesReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Third-party / supplier under TPRM oversight.
 */
class Supplier extends Model
{
    use GeneratesReference;

    protected static string $refPrefix = 'SUP-';

    protected static int $refPad = 3;

    /** Review cadence in months per tier (from the web app). */
    public const REVIEW_MONTHS = ['critical' => 12, 'high' => 12, 'medium' => 24, 'low' => 36];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'data_access' => 'boolean',
            'dpa_in_place' => 'boolean',
            'annual_spend' => 'decimal:2',
            'questionnaire_score' => 'integer',
            'monitoring_flags' => 'array',
            'last_review_at' => 'datetime',
            'next_review_at' => 'datetime',
            'contract_renewal_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function getReviewOverdueAttribute(): bool
    {
        return $this->next_review_at?->isPast() ?? false;
    }

    public function getRenewalSoonAttribute(): bool
    {
        return $this->contract_renewal_at !== null && $this->contract_renewal_at->between(now(), now()->addDays(90));
    }
}
