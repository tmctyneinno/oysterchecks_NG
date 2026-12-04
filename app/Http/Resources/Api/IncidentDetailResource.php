<?php

namespace App\Http\Resources\Api;

use App\Models\Control;
use App\Models\Evidence;
use App\Models\Obligation;
use App\Models\Risk;
use Illuminate\Http\Request;

/** Incident with links, corrective actions, evidence and notification rule (GET /api/incidents/{id}). */
class IncidentDetailResource extends IncidentResource
{
    public function toArray(Request $request): array
    {
        $pick = fn (string $model, ?array $ids, array $fields) => $model::whereIn('id', $ids ?? [])->get($fields)->toArray();

        return parent::toArray($request) + [
            'risks' => $pick(Risk::class, $this->risk_ids, ['id', 'ref', 'title']),
            'controls' => $pick(Control::class, $this->control_ids, ['id', 'ref', 'name']),
            'obligations' => $pick(Obligation::class, $this->obligation_ids, ['id', 'ref', 'title']),
            'actions' => RemediationActionResource::collection($this->actions->load('owner'))->resolve(),
            'closedByName' => $this->closedBy?->name,
            'evidence' => EvidenceResource::collection(
                Evidence::where('entity_type', 'incident')->where('entity_id', $this->id)->latest('id')->get()
            )->resolve(),
            'notificationRule' => config("oyster_rules.incident_notification.{$this->type}"),
        ];
    }
}
