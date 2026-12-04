<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\AuditFinding  (eager-load owner, businessUnit, engagement) */
class AuditFindingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ref' => $this->ref,
            'engagementId' => $this->audit_engagement_id,
            'title' => $this->title,
            'rating' => $this->rating,
            'ownerId' => $this->owner_id,
            'businessUnit' => $this->businessUnit?->name,
            'managementResponse' => $this->management_response,
            'dueAt' => iso($this->due_at),
            'status' => $this->status,
            'closedAt' => iso($this->closed_at),
            'closureEvidence' => $this->closure_evidence,
            'ownerName' => $this->owner?->name,
            'engagementRef' => $this->engagement?->ref,
            'overdue' => $this->status !== 'closed' && $this->due_at?->isPast(),
        ];
    }
}
