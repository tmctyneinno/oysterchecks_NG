<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Risk  (eager-load owner, businessUnit, controls.ccmRule, kris) */
class RiskResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $assessment = $this->assessment();

        return [
            'id' => $this->id,
            'ref' => $this->ref,
            'title' => $this->title,
            'description' => $this->description,
            'category' => $this->category,
            'ownerId' => $this->owner_id,
            'businessUnit' => $this->businessUnit?->name,
            'impact' => $this->impact,
            'likelihood' => $this->likelihood,
            'treatment' => $this->treatment,
            'treatmentPlan' => $this->treatment_plan,
            'treatmentDueAt' => iso($this->treatment_due_at),
            'source' => $this->source,
            'status' => $this->status,
            'escalatedToBoard' => $this->escalated_to_board,
            'lastReviewedAt' => iso($this->last_reviewed_at),
            'createdAt' => iso($this->created_at),
            'ownerName' => $this->owner?->name ?? 'Unknown',
            'inherent' => $assessment['inherent'],
            'residual' => $assessment['residual'],
            'controlGap' => $assessment['controlGap'],
            'controls' => $this->controls->map(fn ($c) => [
                'id' => $c->id, 'ref' => $c->ref, 'name' => $c->name,
                'effectiveness' => $c->effectiveness, 'ccmRuleId' => $c->ccmRule?->code,
            ])->values()->all(),
            'kris' => KriResource::collection($this->kris)->resolve(),
        ];
    }
}
