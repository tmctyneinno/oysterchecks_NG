<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Supplier  (eager-load owner) */
class SupplierResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ref' => $this->ref,
            'name' => $this->name,
            'services' => $this->services,
            'ownerId' => $this->owner_id,
            'country' => $this->country,
            'tier' => $this->tier,
            'dataAccess' => $this->data_access,
            'annualSpend' => (float) $this->annual_spend,
            'ddStatus' => $this->dd_status,
            'questionnaireScore' => $this->questionnaire_score,
            'sanctionsStatus' => $this->sanctions_status,
            'monitoringFlags' => $this->monitoring_flags ?? [],
            'status' => $this->status,
            'lastReviewAt' => iso($this->last_review_at),
            'nextReviewAt' => iso($this->next_review_at),
            'contractRenewalAt' => iso($this->contract_renewal_at),
            'dpaInPlace' => $this->dpa_in_place,
            'ownerName' => $this->owner?->name,
            'reviewOverdue' => $this->status !== 'exited' && (bool) $this->review_overdue,
            'renewalSoon' => (bool) $this->renewal_soon,
        ];
    }
}
