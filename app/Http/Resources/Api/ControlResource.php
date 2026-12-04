<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Control  (eager-load owner, businessUnit, ccmRule, tests, risks; withCount assuranceActivities) */
class ControlResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $recent = $this->tests->take(6);

        return [
            'id' => $this->id,
            'ref' => $this->ref,
            'name' => $this->name,
            'description' => $this->description,
            'ownerId' => $this->owner_id,
            'businessUnit' => $this->businessUnit?->name,
            'type' => $this->type,
            'frequency' => $this->frequency,
            'automated' => $this->automated,
            'keyControl' => $this->key_control,
            'effectiveness' => $this->effectiveness,
            'ccmRuleId' => $this->ccmRule?->code,
            'lastTestedAt' => iso($this->last_tested_at),
            'createdAt' => iso($this->created_at),
            'ownerName' => $this->owner?->name,
            'rule' => $this->ccmRule ? ['id' => $this->ccmRule->code, 'state' => $this->ccmRule->state, 'name' => $this->ccmRule->name] : null,
            'recentTests' => $recent->map(fn ($t) => [
                'id' => $t->id, 'at' => iso($t->tested_at), 'result' => $t->result, 'method' => $t->method, 'notes' => $t->notes,
            ])->values()->all(),
            'passRate' => $recent->isEmpty() ? null : (int) round($recent->where('result', 'pass')->count() / $recent->count() * 100),
            'riskIds' => $this->risks->pluck('id')->values()->all(),
            'assuranceCount' => (int) ($this->assurance_activities_count ?? 0),
        ];
    }
}
