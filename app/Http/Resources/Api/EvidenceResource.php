<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Evidence */
class EvidenceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'entityType' => $this->entity_type,
            'entityId' => $this->entity_id,
            'filename' => $this->filename,
            'mime' => $this->mime,
            'size' => $this->size,
            'sha256' => $this->sha256,
            'uploadedById' => $this->uploaded_by_id,
            'uploadedByName' => $this->uploaded_by_name,
            'uploadedAt' => iso($this->created_at),
            'downloadUrl' => url("/api/evidence/{$this->id}"),
        ];
    }
}
