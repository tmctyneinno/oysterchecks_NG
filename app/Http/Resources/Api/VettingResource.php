<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Employee  (eager-load businessUnit) */
class VettingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ref' => $this->ref,
            'name' => $this->name,
            'dob' => $this->dob?->toDateString(),
            'department' => $this->department,
            'jobTitle' => $this->job_title,
            'businessUnit' => $this->businessUnit?->name,
            'startDate' => iso($this->start_date),
            'vettingType' => $this->vetting_type,
            'vettingStatus' => $this->vetting_status,
            'vettingClearedAt' => iso($this->vetting_cleared_at),
            'terminatedAt' => iso($this->terminated_at),
            'daysToStart' => $this->days_to_start,
            'atRisk' => (bool) $this->at_risk,
        ];
    }
}
