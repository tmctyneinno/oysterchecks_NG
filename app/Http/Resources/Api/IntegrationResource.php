<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Integration */
class IntegrationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->key,
            'name' => $this->name,
            'method' => $this->method,
            'direction' => $this->direction,
            'frequency' => $this->frequency,
            'dataElements' => $this->data_elements,
            'status' => $this->status,
            'lastSyncAt' => iso($this->last_sync_at),
            'recordsIngested' => $this->records_synced,
            'dataQuality' => $this->data_quality,
            'minutesSinceSync' => $this->last_sync_at ? (int) floor($this->last_sync_at->diffInMinutes(now(), true)) : null,
        ];
    }
}
