<?php

namespace App\Http\Resources\Api;

use App\Models\Evidence;
use App\Services\AlertService;
use Illuminate\Http\Request;

/** Alert with timeline, escalation steps, rule and evidence (GET /api/alerts/{id}). */
class AlertDetailResource extends AlertResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $path = $this->escalation_path ?? [];
        $events = $this->events;
        $lastRequest = $events->where('type', 'closure_requested')->last();

        return parent::toArray($request) + [
            'closedByName' => $this->closedBy?->name,
            'escalationSteps' => collect($path)->map(fn ($step, $i) => [
                'label' => AlertService::stepLabel($step),
                'reached' => $i <= $this->escalation_level,
                'current' => $i === $this->escalation_level,
            ])->all(),
            'rule' => $this->ccmRule ? [
                'id' => $this->ccmRule->code,
                'name' => $this->ccmRule->name,
                'description' => $this->ccmRule->description,
                'dataSource' => $this->ccmRule->data_source,
            ] : null,
            'events' => $events->map(fn ($e) => [
                'id' => $e->id, 'alertId' => $e->alert_id, 'at' => iso($e->created_at), 'actorId' => $e->actor_id,
                'actorName' => $e->actor_name, 'type' => $e->type, 'note' => $e->note,
            ])->values()->all(),
            'evidence' => EvidenceResource::collection(
                Evidence::where('entity_type', 'alert')->where('entity_id', $this->id)->latest('id')->get()
            )->resolve(),
            'canSignOff' => $user->hasPermission('alerts:close') && $this->status === 'pending_closure'
                && $lastRequest?->actor_id !== $user->id,
        ];
    }
}
