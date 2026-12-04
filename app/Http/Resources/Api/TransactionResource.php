<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Transaction  (eager-load customer) */
class TransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ref' => $this->ref,
            'customerId' => $this->customer_id,
            'amount' => (float) $this->amount,
            'currency' => $this->currency,
            'direction' => $this->direction,
            'counterparty' => $this->counterparty,
            'counterpartyCountry' => $this->counterparty_country,
            'at' => iso($this->occurred_at),
            'screeningStatus' => $this->screening_status,
            'customer' => $this->customer ? ['id' => $this->customer->id, 'ref' => $this->customer->ref, 'name' => $this->customer->name] : null,
            'counterpartyRisk' => $this->counterparty_risk,
        ];
    }
}
