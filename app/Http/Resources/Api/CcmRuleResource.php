<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\CcmRule  (expects open_alerts_count via withCount) */
class CcmRuleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'evaluator' => $this->evaluator,
            'params' => (object) ($this->params ?? []),
            'severity' => $this->severity,
            'sla' => $this->sla,
            'escalationPath' => $this->escalation_path ?? [],
            'module' => $this->module,
            'dataSource' => $this->data_source,
            'enabled' => $this->enabled,
            'state' => $this->enabled ? $this->state : 'unknown',
            'lastRunAt' => iso($this->last_run_at),
            'lastBreaches' => $this->last_breaches,
            'lastWarnings' => $this->last_warnings,
            'slaLabel' => $this->sla_label,
            'escalationLabel' => $this->escalation_label,
            'openAlerts' => (int) ($this->open_alerts_count ?? 0),
            'evaluatorLabel' => $this->evaluator_label,
        ];
    }
}
