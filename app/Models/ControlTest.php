<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ControlTest extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tested_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::created(function (ControlTest $test) {
            $test->control()->update(['last_tested_at' => $test->tested_at]);
        });
    }

    public function control(): BelongsTo
    {
        return $this->belongsTo(Control::class);
    }
}
