<?php

namespace App\Models\Concerns;

/**
 * Auto-assigns a human-readable reference (e.g. R-014, ALT-000058, INC-0106)
 * when a record is created without one.
 *
 * Models using this trait define:
 *   protected static string $refPrefix = 'R-';   // may contain {year}
 *   protected static int    $refPad    = 3;
 */
trait GeneratesReference
{
    public static function bootGeneratesReference(): void
    {
        static::creating(function ($model) {
            if (empty($model->ref)) {
                $model->ref = static::nextReference();
            }
        });
    }

    public static function nextReference(): string
    {
        $prefix = str_replace('{year}', now()->format('Y'), static::$refPrefix);

        $last = static::query()
            ->where('ref', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('ref');

        $next = $last && preg_match('/(\d+)$/', $last, $m) ? ((int) $m[1]) + 1 : 1;

        return $prefix.str_pad((string) $next, static::$refPad, '0', STR_PAD_LEFT);
    }
}
