<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\AmlCase  (eager-load customer, analyst) */
class AmlCaseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $c = $this->customer;

        return [
            'id' => $this->id,
            'ref' => $this->ref,
            'customerId' => $this->customer_id,
            'transactionId' => $this->transaction_id,
            'alertId' => $this->alert_id,
            'type' => $this->type,
            'score' => $this->score,
            'scoreFactors' => $this->score_factors ?? [],
            'status' => $this->status,
            'analystId' => $this->analyst_id,
            'openedAt' => iso($this->opened_at),
            'sarDecisionAt' => iso($this->sar_decision_at),
            'sarDraft' => $this->sar_grounds,
            'sarSubmittedAt' => iso($this->sar_submitted_at),
            'ncaReference' => $this->nca_reference,
            'outcome' => $this->outcome,
            'closedAt' => iso($this->closed_at),
            'customer' => $c ? ['id' => $c->id, 'ref' => $c->ref, 'name' => $c->name, 'riskRating' => $c->risk_rating, 'country' => $c->country] : null,
            'analystName' => $this->analyst?->name,
            'sarDaysElapsed' => $this->sar_days_elapsed,
        ];
    }
}
