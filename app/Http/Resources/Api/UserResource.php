<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Platform user as listed in user administration (GET /api/admin/users). Never exposes the password. */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'name' => $this->name,
            'role' => $this->role,
            'businessUnit' => $this->businessUnit?->name,
            'mfaEnabled' => $this->mfa_enabled,
            'failedLogins' => $this->failed_logins,
            'lockedUntil' => iso($this->locked_until),
            'active' => $this->active,
            'lastLoginAt' => iso($this->last_login_at),
            'createdAt' => iso($this->created_at),
            'roleLabel' => $this->role_label,
            'locked' => (bool) $this->is_locked,
        ];
    }
}
