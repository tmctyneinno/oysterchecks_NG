<?php

namespace App\Models;

use App\Models\Concerns\GeneratesReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Internal audit engagement (planned → fieldwork → reporting → closed).
 */
class AuditEngagement extends Model
{
    use GeneratesReference;

    protected static string $refPrefix = 'IA-{year}-';

    protected static int $refPad = 2;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'planned_start' => 'datetime',
            'planned_end' => 'datetime',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_id');
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function findings(): HasMany
    {
        return $this->hasMany(AuditFinding::class);
    }
}
