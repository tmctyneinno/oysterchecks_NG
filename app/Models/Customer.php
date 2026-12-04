<?php

namespace App\Models;

use App\Models\Concerns\GeneratesReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * AML customer (individual or entity) with KYC / sanctions / EDD state.
 */
class Customer extends Model
{
    use GeneratesReference;

    protected static string $refPrefix = 'CUS-';

    protected static int $refPad = 5;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'dob' => 'date',
            'pep' => 'boolean',
            'adverse_media' => 'boolean',
            'kyc_verified_at' => 'datetime',
            'kyc_expires_at' => 'datetime',
            'edd_completed_at' => 'datetime',
        ];
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function cases(): HasMany
    {
        return $this->hasMany(AmlCase::class);
    }

    public static function countryRisk(?string $country): string
    {
        return match (true) {
            in_array($country, config('oyster.high_risk_countries'), true) => 'high',
            in_array($country, config('oyster.medium_risk_countries'), true) => 'medium',
            default => 'low',
        };
    }

    public function getCountryRiskAttribute(): string
    {
        return self::countryRisk($this->country);
    }

    public function getKycExpiredAttribute(): bool
    {
        return $this->kyc_expires_at?->isPast() ?? false;
    }
}
