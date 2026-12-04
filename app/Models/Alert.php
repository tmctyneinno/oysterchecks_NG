<?php

namespace App\Models;

use App\Models\Concerns\GeneratesReference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An alert raised by a CCM rule, a KRI breach or manually. Follows the web
 * app's lifecycle: open → acknowledged → investigating → pending_closure → closed.
 */
class Alert extends Model
{
    use GeneratesReference;

    protected static string $refPrefix = 'ALT-';

    protected static int $refPad = 6;

    public const OPEN_STATUSES = ['open', 'acknowledged', 'investigating', 'escalated', 'pending_closure'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'escalation_path' => 'array',
            'sla' => 'array',
            'escalation_level' => 'integer',
            'false_positive' => 'boolean',
            'detected_at' => 'datetime',
            'ack_due_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'due_at' => 'datetime',
            'closure_requested_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function ccmRule(): BelongsTo
    {
        return $this->belongsTo(CcmRule::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function events(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AlertEvent::class)->orderBy('id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_id');
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->open()->where('due_at', '<', now());
    }

    public function getIsOverdueAttribute(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true) && $this->due_at?->isPast();
    }

    public function getCurrentLevelLabelAttribute(): ?string
    {
        $role = $this->escalation_path[$this->escalation_level] ?? null;

        return $role ? config("oyster.enums.escalation_role.$role", $role) : null;
    }
}
