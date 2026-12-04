<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\RemediationAction  (eager-load owner) */
class RemediationActionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ref' => $this->ref,
            'title' => $this->title,
            'sourceType' => $this->source_type,
            'sourceId' => $this->source_id,
            'ownerId' => $this->owner_id,
            'dueAt' => iso($this->due_at),
            'status' => $this->status,
            'completedAt' => iso($this->completed_at),
            'evidenceNote' => $this->evidence_note,
            'ownerName' => $this->owner?->name,
            'overdue' => (bool) $this->is_overdue,
        ];
    }
}
