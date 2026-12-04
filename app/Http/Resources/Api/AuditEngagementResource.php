<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\AuditEngagement  (eager-load lead, businessUnit, findings) */
class AuditEngagementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ref' => $this->ref,
            'title' => $this->title,
            'scope' => $this->scope,
            'businessUnit' => $this->businessUnit?->name,
            'leadId' => $this->lead_id,
            'status' => $this->status,
            'plannedStart' => iso($this->planned_start),
            'plannedEnd' => iso($this->planned_end),
            'rating' => $this->rating,
            'leadName' => $this->lead?->name,
            'findings' => $this->findings->count(),
            'openFindings' => $this->findings->where('status', '!=', 'closed')->count(),
        ];
    }
}
