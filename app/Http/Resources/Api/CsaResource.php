<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\CsaSubmission  (eager-load control, businessUnit, submittedBy) */
class CsaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $effectiveness = $this->control?->effectiveness;

        return [
            'id' => $this->id,
            'controlId' => $this->control_id,
            'businessUnit' => $this->businessUnit?->name,
            'period' => $this->period,
            'dueAt' => iso($this->due_at),
            'submittedAt' => iso($this->submitted_at),
            'submittedById' => $this->submitted_by_id,
            'result' => $this->result,
            'comment' => $this->comment,
            'control' => $this->control ? ['ref' => $this->control->ref, 'name' => $this->control->name, 'effectiveness' => $effectiveness] : null,
            'submittedByName' => $this->submittedBy?->name,
            'overdue' => ! $this->submitted_at && $this->due_at?->isPast(),
            'divergent' => (bool) $this->result && $effectiveness !== 'not_tested' && $this->result !== $effectiveness,
        ];
    }
}
