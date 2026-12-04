<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\AccessAccount  (eager-load reviewedBy) */
class AccessAccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'account' => $this->account,
            'system' => $this->system,
            'holder' => $this->holder_name,
            'privileged' => $this->privileged,
            'groups' => $this->groups ?? [],
            'lastReviewedAt' => iso($this->last_reviewed_at),
            'reviewedById' => $this->reviewed_by_id,
            'reviewedByName' => $this->reviewedBy?->name,
            'reviewAgeDays' => $this->review_age_days,
            'overdue' => (bool) $this->overdue,
        ];
    }
}
