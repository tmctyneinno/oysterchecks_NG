<?php

namespace App\Models;

use App\Models\Concerns\GeneratesReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Workforce vetting record (pre-employment screening, SM&CR regulated roles).
 */
class Employee extends Model
{
    use GeneratesReference;

    protected static string $refPrefix = 'EMP-';

    protected static int $refPad = 4;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'regulated_role' => 'boolean',
            'start_date' => 'date',
            'dob' => 'date',
            'checks_completed' => 'array',
            'vetting_cleared_at' => 'datetime',
            'terminated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Employee $employee) {
            if ($employee->isDirty('vetting_status')) {
                $employee->vetting_cleared_at = $employee->vetting_status === 'cleared' ? now() : null;
            }
        });
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function accessAccounts(): HasMany
    {
        return $this->hasMany(AccessAccount::class);
    }

    public function getDaysToStartAttribute(): ?int
    {
        return $this->start_date ? (int) now()->startOfDay()->diffInDays($this->start_date, false) : null;
    }

    /** Starting within 7 days without clearance (web app's "atRisk"). */
    public function getAtRiskAttribute(): bool
    {
        return $this->vetting_status !== 'cleared' && ! $this->terminated_at
            && $this->days_to_start !== null && $this->days_to_start <= 7;
    }

    public function getChecksProgressAttribute(): int
    {
        $total = count(config('oyster.enums.vetting_check'));

        return $total ? (int) round(count($this->checks_completed ?? []) / $total * 100) : 0;
    }
}
