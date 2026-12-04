<?php

namespace App\Models;

use App\Models\Concerns\GeneratesReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Control extends Model
{
    use GeneratesReference;

    protected static string $refPrefix = 'C-';

    protected static int $refPad = 3;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'automated' => 'boolean',
            'key_control' => 'boolean',
            'last_tested_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function ccmRule(): BelongsTo
    {
        return $this->belongsTo(CcmRule::class);
    }

    public function risks(): BelongsToMany
    {
        return $this->belongsToMany(Risk::class);
    }

    public function obligations(): BelongsToMany
    {
        return $this->belongsToMany(Obligation::class);
    }

    public function assuranceActivities(): BelongsToMany
    {
        return $this->belongsToMany(AssuranceActivity::class);
    }

    public function tests(): HasMany
    {
        return $this->hasMany(ControlTest::class)->latest('tested_at');
    }

    /**
     * Effectiveness from the latest tests (web app rule): last three all pass
     * → effective; two most recent both fail → ineffective; otherwise partial.
     */
    public function recalculateEffectiveness(): string
    {
        $recent = $this->tests()->limit(3)->pluck('result');

        $this->effectiveness = match (true) {
            $recent->isEmpty() => 'not_tested',
            $recent->every(fn ($r) => $r === 'pass') => 'effective',
            $recent->count() >= 2 && $recent[0] === 'fail' && $recent[1] === 'fail' => 'ineffective',
            default => 'partially_effective',
        };
        $this->last_tested_at = $this->tests()->value('tested_at');
        $this->save();

        return $this->effectiveness;
    }

    public function getPassRateAttribute(): ?int
    {
        $tests = $this->relationLoaded('tests') ? $this->tests : $this->tests()->get();

        return $tests->isEmpty() ? null : (int) round($tests->where('result', 'pass')->count() / $tests->count() * 100);
    }
}
