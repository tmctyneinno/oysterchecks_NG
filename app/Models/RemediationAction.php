<?php

namespace App\Models;

use App\Models\Concerns\GeneratesReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Remediation action raised from an incident, audit finding, risk or alert
 * (the web app's /api/actions).
 */
class RemediationAction extends Model
{
    use GeneratesReference;

    protected static string $refPrefix = 'ACT-';

    protected static int $refPad = 4;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (RemediationAction $action) {
            if ($action->status === 'done' && ! $action->completed_at) {
                $action->completed_at = now();
            } elseif ($action->status !== 'done') {
                $action->completed_at = null;
            }
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function getIsOverdueAttribute(): bool
    {
        return $this->status !== 'done' && $this->due_at?->isPast();
    }
}
