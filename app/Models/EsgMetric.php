<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EsgMetric extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'value' => 'float',
            'target' => 'float',
            'lower_is_better' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Same status rule as the web app: within 10% of target is "at risk".
        static::saving(function (EsgMetric $m) {
            if ($m->value === null) {
                $m->status = 'no_data';
            } elseif ($m->target === null) {
                $m->status = 'on_track';
            } else {
                $met = $m->lower_is_better ? $m->value <= $m->target : $m->value >= $m->target;
                $gap = abs($m->value - $m->target) / max(abs($m->target), 1);
                $m->status = $met ? 'on_track' : ($gap <= 0.1 ? 'at_risk' : 'off_track');
            }
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
