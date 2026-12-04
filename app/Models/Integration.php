<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Connector to an upstream system (CRM, core banking, HR, AD, ...).
 */
class Integration extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'records_synced' => 'integer',
            'data_quality' => 'float',
            'sync_interval_minutes' => 'integer',
            'last_sync_at' => 'datetime',
        ];
    }

    public function getMaskedKeyAttribute(): ?string
    {
        return $this->api_key ? str_repeat('•', 8).substr($this->api_key, -4) : null;
    }
}
