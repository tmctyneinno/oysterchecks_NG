<?php

namespace App\Http\Resources\Api;

use App\Models\Evidence;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\EsgMetric  (eager-load owner) */
class EsgMetricResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'framework' => $this->framework,
            'pillar' => $this->pillar,
            'name' => $this->name,
            'unit' => $this->unit ?? '',
            'value' => $this->value,
            'target' => $this->target,
            'lowerIsBetter' => $this->lower_is_better,
            'period' => $this->period,
            'status' => $this->status,
            'evidenceNote' => $this->evidence_note,
            'ownerId' => $this->owner_id,
            'ownerName' => $this->owner?->name,
            'evidenceCount' => Evidence::countFor('esg_metric', $this->id),
        ];
    }
}
