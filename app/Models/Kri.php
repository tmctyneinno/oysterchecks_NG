<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Key risk indicator with amber / red thresholds.
 */
class Kri extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'value' => 'float',
            'amber' => 'float',
            'red' => 'float',
            'history' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Status is always derived from the thresholds, never typed in.
        static::saving(function (Kri $kri) {
            $kri->status = $kri->value >= $kri->red ? 'red' : ($kri->value >= $kri->amber ? 'amber' : 'green');
        });
    }

    public function risk(): BelongsTo
    {
        return $this->belongsTo(Risk::class);
    }

    /** Percentage of the red limit consumed (for progress bars). */
    public function getUtilisationAttribute(): int
    {
        return $this->red > 0 ? (int) min(100, round($this->value / $this->red * 100)) : 0;
    }
}
