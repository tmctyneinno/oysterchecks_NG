<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Kri */
class KriResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'riskId' => $this->risk_id,
            'name' => $this->name,
            'unit' => $this->unit ?? '',
            'value' => $this->value,
            'amber' => $this->amber,
            'red' => $this->red,
            'history' => $this->history ?? [],
            'updatedAt' => iso($this->updated_at),
            'status' => $this->status,
        ];
    }
}
