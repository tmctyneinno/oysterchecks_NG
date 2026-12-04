<?php

namespace App\Models;

use App\Models\Concerns\GeneratesReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * AML investigation case: new → under_review → escalated → sar_decided → sar_submitted | closed.
 */
class AmlCase extends Model
{
    use GeneratesReference;

    protected static string $refPrefix = 'AML-';

    protected static int $refPad = 4;

    public const OPEN_STATUSES = ['new', 'under_review', 'escalated', 'sar_decided'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'score_factors' => 'array',
            'opened_at' => 'datetime',
            'sar_decision_at' => 'datetime',
            'sar_submitted_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function alert(): BelongsTo
    {
        return $this->belongsTo(Alert::class);
    }

    public function analyst(): BelongsTo
    {
        return $this->belongsTo(User::class, 'analyst_id');
    }

    /** Days since the SAR decision without submission to the NCA (target: 7). */
    public function getSarDaysElapsedAttribute(): ?int
    {
        return $this->status === 'sar_decided' && $this->sar_decision_at
            ? (int) $this->sar_decision_at->diffInDays(now())
            : null;
    }
}
