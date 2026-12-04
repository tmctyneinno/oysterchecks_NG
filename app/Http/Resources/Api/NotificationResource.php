<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\UserNotification */
class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'userId' => $this->user_id,
            'at' => iso($this->created_at),
            'severity' => $this->severity,
            'title' => $this->title,
            'body' => $this->body,
            'link' => $this->link,
            'readAt' => iso($this->read_at),
        ];
    }
}
