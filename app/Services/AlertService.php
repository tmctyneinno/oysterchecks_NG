<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\AlertEvent;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Alert engine: creation, SLA deadlines, escalation routing and timeline,
 * mirroring the OysterChecks web app.
 */
class AlertService
{
    /**
     * Raise a new alert and route it to the first escalation step.
     *
     * @param  array{source: string, title: string, module: string, severity: string, escalationPath: array, sla: array,
     *               detail?: ?string, businessUnitId?: ?int, ruleId?: ?int, dedupeKey?: ?string, entityType?: ?string,
     *               entityId?: mixed, ownerUserId?: ?int, entityDueAt?: mixed}  $data
     */
    public static function raise(array $data, ?User $actor): Alert
    {
        $alert = new Alert([
            'source' => $data['source'],
            'ccm_rule_id' => $data['ruleId'] ?? null,
            'dedupe_key' => $data['dedupeKey'] ?? null,
            'entity_type' => $data['entityType'] ?? null,
            'entity_id' => isset($data['entityId']) ? (string) $data['entityId'] : null,
            'title' => $data['title'],
            'detail' => $data['detail'] ?? null,
            'module' => $data['module'],
            'business_unit_id' => $data['businessUnitId'] ?? null,
            'severity' => $data['severity'],
            'status' => 'open',
            'owner_user_id' => $data['ownerUserId'] ?? null,
            'escalation_path' => $data['escalationPath'],
            'escalation_level' => 0,
            'sla' => $data['sla'],
            'detected_at' => now(),
            'ack_due_at' => now()->addMinutes(config('oyster_rules.ack_minutes.'.$data['severity'], 120)),
            'due_at' => static::dueAt($data['sla'], now(), $data['entityDueAt'] ?? null),
        ]);

        $first = $alert->escalation_path ? static::route($alert->escalation_path[0], $alert) : null;
        $alert->assignee_id = $first['userIds'][0] ?? null;
        $alert->save();

        static::event($alert, $actor, 'detected', $data['source'] === 'manual'
            ? 'Raised manually'
            : 'Raised by '.($alert->ccmRule?->code ?? ($data['source'] === 'kri' ? 'KRI monitor' : 'action monitor')));

        if ($first) {
            static::event($alert, null, 'routed', 'Routed to '.$first['label']);
            foreach ($first['userIds'] as $userId) {
                Notifier::user($userId, [
                    'severity' => $alert->severity, 'title' => strtoupper($alert->severity)." alert {$alert->ref}",
                    'body' => $alert->title, 'link' => "/alerts?id={$alert->id}",
                ]);
            }
        }

        AuditLog::byUser($actor, 'alert.created', 'alert', $alert->id, [
            'ref' => $alert->ref, 'ruleId' => $alert->ccmRule?->code, 'severity' => $alert->severity,
        ]);

        return $alert;
    }

    /**
     * Who an escalation step routes to.
     *
     * @return array{label: string, userIds: array<int, int>}
     */
    public static function route(string $step, Alert $alert): array
    {
        $def = config("oyster_rules.escalation_steps.$step", ['label' => $step]);
        $ids = [];

        if (($def['dynamic'] ?? null) === 'owner') {
            $ids = $alert->owner_user_id ? [$alert->owner_user_id] : [];
        } elseif (($def['dynamic'] ?? null) === 'bu_manager') {
            $ids = User::where('role', 'BU_MANAGER')->where('active', true)
                ->where('business_unit_id', $alert->business_unit_id)->pluck('id')->all();
        } elseif (isset($def['role'])) {
            $ids = User::where('role', $def['role'])->where('active', true)->pluck('id')->all();
        }

        if (! $ids) {
            $ids = User::where('role', 'CRO')->where('active', true)->pluck('id')->all();
        }

        return ['label' => $def['label'], 'userIds' => array_values($ids)];
    }

    /** Resolution deadline for an SLA definition. */
    public static function dueAt(array $sla, Carbon $from, mixed $entityDueAt = null): Carbon
    {
        return match ($sla['type'] ?? 'minutes') {
            'business_days' => static::addBusinessDays($from->copy(), (int) ($sla['days'] ?? 1)),
            'end_of_day' => $from->copy()->setTime(23, 59, 59),
            'immediate' => $from->copy(),
            'before_entity_due' => $entityDueAt
                ? Carbon::parse($entityDueAt)->subMinutes((int) ($sla['minutes'] ?? 0))->max($from)
                : $from->copy(),
            default => $from->copy()->addMinutes((int) ($sla['minutes'] ?? 120)),
        };
    }

    public static function addBusinessDays(Carbon $date, int $days): Carbon
    {
        while ($days > 0) {
            $date->addDay();
            if (! $date->isWeekend()) {
                $days--;
            }
        }

        return $date;
    }

    /** Human SLA label, e.g. "2 hours", "5 business days", "Same day". */
    public static function slaLabel(?array $sla): ?string
    {
        if (! $sla) {
            return null;
        }

        return match ($sla['type'] ?? null) {
            'minutes' => $sla['minutes'] < 60
                ? $sla['minutes'].' minutes'
                : ($sla['minutes'] / 60).' hour'.($sla['minutes'] === 60 ? '' : 's'),
            'business_days' => $sla['days'].' business day'.($sla['days'] === 1 ? '' : 's'),
            'end_of_day' => 'Same day',
            'immediate' => 'Immediate',
            'before_entity_due' => 'T-'.round(($sla['minutes'] ?? 0) / 1440).' day',
            default => null,
        };
    }

    public static function stepLabel(?string $step): ?string
    {
        return $step ? config("oyster_rules.escalation_steps.$step.label", $step) : null;
    }

    public static function pathLabel(?array $path): string
    {
        return collect($path ?? [])->map(fn ($s) => static::stepLabel($s))->implode(' → ');
    }

    public static function event(Alert $alert, ?User $actor, string $type, ?string $note = null): AlertEvent
    {
        return $alert->events()->create([
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'CCM Engine',
            'type' => $type,
            'note' => $note,
        ]);
    }
}
