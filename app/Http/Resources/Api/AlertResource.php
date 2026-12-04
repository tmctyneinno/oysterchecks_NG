<?php

namespace App\Http\Resources\Api;

use App\Services\AlertService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Alert */
class AlertResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $path = $this->escalation_path ?? [];

        return [
            'id' => $this->id,
            'ref' => $this->ref,
            'source' => $this->source,
            'ruleId' => $this->ccmRule?->code,
            'dedupeKey' => $this->dedupe_key,
            'entityType' => $this->entity_type,
            'entityId' => is_numeric($this->entity_id) ? (int) $this->entity_id : $this->entity_id,
            'title' => $this->title,
            'detail' => $this->detail,
            'module' => $this->module,
            'businessUnit' => $this->businessUnit?->name,
            'severity' => $this->severity,
            'status' => $this->status,
            'assigneeId' => $this->assignee_id,
            'ownerUserId' => $this->owner_user_id,
            'escalationPath' => $path,
            'escalationLevel' => $this->escalation_level,
            'sla' => $this->sla,
            'detectedAt' => iso($this->detected_at),
            'ackDueAt' => iso($this->ack_due_at),
            'acknowledgedAt' => iso($this->acknowledged_at),
            'dueAt' => iso($this->due_at),
            'overdue' => (bool) $this->is_overdue,
            'remediationPlan' => $this->remediation_plan,
            'closureEvidence' => $this->closure_evidence,
            'closureRequestedAt' => iso($this->closure_requested_at),
            'closedAt' => iso($this->closed_at),
            'closedById' => $this->closed_by_id,
            'falsePositive' => $this->false_positive,
            'assigneeName' => $this->assignee?->name,
            'escalationLabel' => AlertService::pathLabel($path),
            'currentLevelLabel' => AlertService::stepLabel($path[$this->escalation_level] ?? null),
            'slaLabel' => AlertService::slaLabel($this->sla),
        ];
    }
}
