<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Continuous controls monitoring rule. Each run evaluates a data source and
 * raises alerts on breach.
 */
class CcmRule extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'params' => 'array',
            'escalation_path' => 'array',
            'enabled' => 'boolean',
            'last_run_at' => 'datetime',
        ];
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(Alert::class);
    }

    public function controls(): HasMany
    {
        return $this->hasMany(Control::class);
    }

    /** SLA in the web app's shape: {type, minutes|days}. */
    public function getSlaAttribute(): array
    {
        return match ($this->sla_type) {
            'business_days' => ['type' => 'business_days', 'days' => (int) $this->sla_value],
            'end_of_day', 'immediate' => ['type' => $this->sla_type],
            'before_entity_due' => ['type' => 'before_entity_due', 'minutes' => (int) $this->sla_value],
            default => ['type' => 'minutes', 'minutes' => (int) $this->sla_value],
        };
    }

    /** Store an SLA given in the web app's shape. */
    public function setSlaFromArray(array $sla): void
    {
        $this->sla_type = $sla['type'] ?? 'minutes';
        $this->sla_value = (int) ($sla['minutes'] ?? $sla['days'] ?? 0);
    }

    public function getSlaLabelAttribute(): string
    {
        return \App\Services\AlertService::slaLabel($this->sla) ?? '—';
    }

    public function getEscalationLabelAttribute(): string
    {
        return \App\Services\AlertService::pathLabel($this->escalation_path);
    }

    public function getEvaluatorLabelAttribute(): string
    {
        return config("oyster_rules.ccm_catalogue.{$this->evaluator}.label", $this->evaluator);
    }
}
