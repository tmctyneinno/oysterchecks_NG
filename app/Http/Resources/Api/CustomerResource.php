<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Customer  (eager-load businessUnit) */
class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ref' => $this->ref,
            'name' => $this->name,
            'type' => $this->type,
            'dob' => $this->dob?->toDateString(),
            'country' => $this->country,
            'countryRisk' => $this->country_risk,
            'businessType' => $this->business_type,
            'riskRating' => $this->risk_rating,
            'kycStatus' => $this->kyc_status,
            'kycVerifiedAt' => iso($this->kyc_verified_at),
            'pep' => $this->pep,
            'sanctionsStatus' => $this->sanctions_status,
            'adverseMedia' => $this->adverse_media,
            'eddStatus' => $this->edd_status,
            'eddCompletedAt' => iso($this->edd_completed_at),
            'businessUnit' => $this->businessUnit?->name,
            'createdAt' => iso($this->created_at),
            'kycExpiresAt' => iso($this->kyc_expires_at),
            'kycExpired' => (bool) $this->kyc_expired,
        ];
    }
}
