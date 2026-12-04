<?php

namespace App\Models;

use App\Models\Concerns\GeneratesReference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Enterprise risk register entry with 5x5 inherent / residual scoring.
 */
class Risk extends Model
{
    use GeneratesReference;

    protected static string $refPrefix = 'R-';

    protected static int $refPad = 3;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'impact' => 'integer',
            'likelihood' => 'integer',
            'residual_likelihood' => 'integer',
            'escalated_to_board' => 'boolean',
            'treatment_due_at' => 'datetime',
            'last_reviewed_at' => 'datetime',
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

    public function kris(): HasMany
    {
        return $this->hasMany(Kri::class);
    }

    public function controls(): BelongsToMany
    {
        return $this->belongsToMany(Control::class);
    }

    /** Score bands used by the web app: >=15 critical, >=10 high, >=5 moderate. */
    public static function band(int $score): string
    {
        return match (true) {
            $score >= 15 => 'critical',
            $score >= 10 => 'high',
            $score >= 5 => 'moderate',
            default => 'low',
        };
    }

    public function getInherentScoreAttribute(): int
    {
        return $this->impact * $this->likelihood;
    }

    public function getInherentBandAttribute(): string
    {
        return self::band($this->inherent_score);
    }

    /**
     * Inherent and residual assessment, exactly as the web app computes it:
     * each mapped control reduces likelihood by its effectiveness weight,
     * combined multiplicatively and capped at an 80% reduction.
     *
     * @return array{inherent: array, residual: array, controlGap: bool}
     */
    public function assessment(): array
    {
        $controls = $this->relationLoaded('controls') ? $this->controls : $this->controls()->get();
        $weights = config('oyster_rules.control_reduction');

        $remaining = $controls->reduce(fn ($carry, $c) => $carry * (1 - ($weights[$c->effectiveness] ?? 0)), 1.0);
        $reduction = min(config('oyster_rules.max_control_reduction'), 1 - $remaining);
        $residualLikelihood = max(1, (int) round($this->likelihood * (1 - $reduction)));
        $inherent = $this->impact * $this->likelihood;
        $residual = $this->impact * $residualLikelihood;

        return [
            'inherent' => ['impact' => $this->impact, 'likelihood' => $this->likelihood, 'score' => $inherent, 'band' => self::band($inherent)],
            'residual' => ['impact' => $this->impact, 'likelihood' => $residualLikelihood, 'score' => $residual, 'band' => self::band($residual), 'reduction' => round($reduction, 4)],
            'controlGap' => $controls->isEmpty(),
        ];
    }

    public function getResidualScoreAttribute(): int
    {
        return $this->assessment()['residual']['score'];
    }

    public function getResidualBandAttribute(): string
    {
        return self::band($this->residual_score);
    }
}
