<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\RegulatoryReport */
class RegulatoryReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'regulator' => $this->regulator,
            'frequency' => $this->frequency,
            'dueAt' => iso($this->due_at),
            'automated' => $this->automated,
            'preparedAt' => iso($this->prepared_at),
            'submittedAt' => iso($this->submitted_at),
            'submittedById' => $this->submitted_by_id,
            'reference' => $this->reference,
            'ownerId' => $this->owner_id,
            'ownerName' => $this->owner?->name,
            'submittedByName' => $this->submittedBy?->name,
            'state' => $this->submitted_at ? 'submitted' : $this->state,
        ];
    }
}
