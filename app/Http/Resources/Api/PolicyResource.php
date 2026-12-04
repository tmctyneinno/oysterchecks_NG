<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Policy  (eager-load owner, approvedBy; withCount acknowledgedBy) */
class PolicyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $userId = $request->user()?->id;

        return [
            'id' => $this->id,
            'ref' => $this->ref,
            'title' => $this->title,
            'summary' => $this->summary,
            'ownerId' => $this->owner_id,
            'version' => $this->version,
            'status' => $this->status,
            'jurisdiction' => $this->jurisdiction,
            'frameworks' => $this->frameworks ?? [],
            'reviewDate' => iso($this->review_date),
            'approvedById' => $this->approved_by_id,
            'approvedAt' => iso($this->approved_at),
            'createdAt' => iso($this->created_at),
            'ownerName' => $this->owner?->name,
            'approvedByName' => $this->approvedBy?->name,
            'ackCount' => $this->ack_count + (int) ($this->acknowledged_by_count ?? 0),
            'ackTarget' => $this->ack_target,
            'acknowledgedByMe' => $userId ? $this->acknowledgedBy()->whereKey($userId)->exists() : false,
            'reviewOverdue' => (bool) $this->review_overdue,
            'riskIds' => $this->risk_ids ?? [],
            'controlIds' => $this->control_ids ?? [],
            'obligationIds' => $this->obligation_ids ?? [],
        ];
    }
}
