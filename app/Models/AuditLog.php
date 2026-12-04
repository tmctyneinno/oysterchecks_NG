<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Immutable, hash-chained audit trail. Every entry's hash covers its content
 * and the previous entry's hash, so any tampering breaks the chain
 * (see self::verifyChain(), mirrors /api/admin/audit-log/verify).
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'detail' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AuditLog $log) {
            $log->created_at ??= now();
            $previous = static::query()->latest('id')->value('hash');
            $log->prev_hash = $previous ?? str_repeat('0', 64);
            $log->hash = $log->computeHash($previous);
        });

        static::updating(fn () => false);
        static::deleting(fn () => false);
    }

    /** Record an action performed in the admin panel by the signed-in super admin. */
    public static function record(string $action, ?Model $entity = null, array $detail = []): self
    {
        $admin = Auth::guard('admin')->user();

        return static::create([
            'actor_type' => $admin ? 'admin' : 'system',
            'actor_id' => $admin?->id,
            'actor_name' => $admin?->name ?? 'System',
            'action' => $action,
            'entity_type' => $entity ? str(class_basename($entity))->snake()->value() : null,
            'entity_id' => $entity?->getKey(),
            'detail' => $detail ?: null,
            'ip_address' => request()?->ip(),
        ]);
    }

    /**
     * Record an action performed by a platform user through the API (or by the
     * system when $actor is null), using the web app's entity naming
     * (e.g. "alert", "aml_case", "regulatory_report").
     */
    public static function byUser(?User $actor, string $action, ?string $entityType = null, mixed $entityId = null, array $detail = []): self
    {
        return static::create([
            'actor_type' => $actor ? 'user' : 'system',
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'System',
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId === null ? null : (string) $entityId,
            'detail' => $detail ?: null,
            'ip_address' => request()?->ip(),
        ]);
    }

    public function computeHash(?string $previous): string
    {
        return hash('sha256', implode('|', [
            $previous ?? 'GENESIS',
            $this->actor_type, $this->actor_id, $this->actor_name, $this->action,
            $this->entity_type, $this->entity_id,
            json_encode($this->detail), $this->created_at?->toIso8601String(),
        ]));
    }

    /** @return array{valid: bool, checked: int, broken_at: ?int} */
    public static function verifyChain(): array
    {
        $previous = null;
        $checked = 0;

        foreach (static::query()->orderBy('id')->cursor() as $log) {
            if (! hash_equals((string) $log->hash, $log->computeHash($previous))) {
                return ['valid' => false, 'checked' => $checked, 'broken_at' => $log->id];
            }
            $previous = $log->hash;
            $checked++;
        }

        return ['valid' => true, 'checked' => $checked, 'broken_at' => null];
    }
}
