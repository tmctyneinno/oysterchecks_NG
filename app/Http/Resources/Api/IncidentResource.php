<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Incident  (eager-load owner, reportedBy, businessUnit, actions) */
class IncidentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ref' => $this->ref,
            'title' => $this->title,
            'description' => $this->description,
            'type' => $this->type,
            'severity' => $this->severity,
            'status' => $this->status,
            'businessUnit' => $this->businessUnit?->name,
            'reportedById' => $this->reported_by_id,
            'ownerId' => $this->owner_id,
            'occurredAt' => iso($this->occurred_at),
            'reportedAt' => iso($this->reported_at),
            'rcaMethod' => $this->rca_method,
            'rootCause' => $this->root_cause,
            'notifiable' => $this->notifiable,
            'regulator' => $this->regulator,
            'notificationDueAt' => iso($this->notification_due_at),
            'notifiedAt' => iso($this->notified_at),
            'lessonsLearned' => $this->lessons_learned,
            'sourceAlertId' => $this->source_alert_id,
            'closedAt' => iso($this->closed_at),
            'closedById' => $this->closed_by_id,
            'ownerName' => $this->owner?->name,
            'reportedByName' => $this->reportedBy?->name,
            'actionsOpen' => $this->actions->where('status', '!=', 'done')->count(),
            'actionsTotal' => $this->actions->count(),
            'notificationOverdue' => (bool) $this->notification_overdue,
        ];
    }
}
