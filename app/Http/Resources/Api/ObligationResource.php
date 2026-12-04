<?php

namespace App\Http\Resources\Api;

use App\Models\Evidence;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Obligation  (eager-load owner, businessUnit, controls) */
class ObligationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ref' => $this->ref,
            'title' => $this->title,
            'description' => $this->description,
            'sourceType' => $this->source_type,
            'framework' => $this->framework,
            'regulator' => $this->regulator,
            'jurisdiction' => $this->jurisdiction,
            'businessUnit' => $this->businessUnit?->name,
            'ownerId' => $this->owner_id,
            'status' => $this->status,
            'lastAssessedAt' => iso($this->last_assessed_at),
            'nextReviewAt' => iso($this->next_review_at),
            'ownerName' => $this->owner?->name,
            'controlIds' => $this->controls->pluck('id')->values()->all(),
            'policyIds' => $this->policy_ids ?? [],
            'evidenceCount' => Evidence::countFor('obligation', $this->id),
        ];
    }
}
