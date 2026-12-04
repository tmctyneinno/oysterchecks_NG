<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\AuditLog */
class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'at' => iso($this->created_at),
            'actorId' => $this->actor_id,
            'actorName' => $this->actor_name,
            'action' => $this->action,
            'entityType' => $this->entity_type,
            'entityId' => $this->entity_id,
            'detail' => $this->detail,
            'ip' => $this->ip_address,
            'prevHash' => $this->prev_hash,
            'hash' => $this->hash,
        ];
    }
}
