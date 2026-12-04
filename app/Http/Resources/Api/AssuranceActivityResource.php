<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\AssuranceActivity  (eager-load owner, controls) */
class AssuranceActivityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'line' => $this->line,
            'provider' => $this->provider,
            'title' => $this->title,
            'activityType' => $this->activity_type,
            'plannedStart' => iso($this->planned_start),
            'plannedEnd' => iso($this->planned_end),
            'status' => $this->status,
            'rating' => $this->rating,
            'ownerId' => $this->owner_id,
            'ownerName' => $this->owner?->name,
            'controlIds' => $this->controls->pluck('id')->values()->all(),
        ];
    }
}
