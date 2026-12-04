<?php

namespace App\Models;

use App\Models\Concerns\GeneratesReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Incident extends Model
{
    use GeneratesReference;

    protected static string $refPrefix = 'INC-';

    protected static int $refPad = 4;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'notifiable' => 'boolean',
            'occurred_at' => 'datetime',
            'reported_at' => 'datetime',
            'notification_due_at' => 'datetime',
            'notified_at' => 'datetime',
            'closed_at' => 'datetime',
            'risk_ids' => 'array',
            'control_ids' => 'array',
            'obligation_ids' => 'array',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by_id');
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_id');
    }

    public function sourceAlert(): BelongsTo
    {
        return $this->belongsTo(Alert::class, 'source_alert_id');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(RemediationAction::class, 'source_id')->where('source_type', 'incident');
    }

    public function getNotificationOverdueAttribute(): bool
    {
        return $this->notifiable && ! $this->notified_at && $this->notification_due_at?->isPast();
    }
}
