<?php

/*
|--------------------------------------------------------------------------
| OysterChecks view & domain helpers
|--------------------------------------------------------------------------
*/

use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

if (! function_exists('enum_options')) {
    /** All options of a domain enum from config/oyster.php, e.g. enum_options('severity'). */
    function enum_options(string $enum): array
    {
        return config("oyster.enums.$enum", []);
    }
}

if (! function_exists('enum_label')) {
    /** Human label for an enum value, falling back to a prettified value. */
    function enum_label(?string $enum, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $label = $enum ? config("oyster.enums.$enum.$value") : null;

        return $label !== null
            ? (string) $label
            : str((string) $value)->replace('_', ' ')->ucfirst()->value();
    }
}

if (! function_exists('tone')) {
    /** Visual tone for a status value: success | pending | failed | info | neutral. */
    function tone(mixed $value): string
    {
        foreach (config('oyster.tones') as $tone => $values) {
            if (in_array((string) $value, $values, true)) {
                return $tone;
            }
        }

        return 'neutral';
    }
}

if (! function_exists('badge')) {
    /** Template status pill (badge-table) with automatic tone. */
    function badge(mixed $value, ?string $enum = null, ?string $text = null, ?string $tone = null): HtmlString
    {
        if ($value === null || $value === '') {
            return new HtmlString('<span class="text-muted-green">—</span>');
        }

        return new HtmlString(sprintf(
            '<span class="badge-table %s">%s</span>',
            e($tone ?? tone($value)),
            e($text ?? enum_label($enum, $value)),
        ));
    }
}

if (! function_exists('score_badge')) {
    /** 5x5 risk score pill, e.g. "20 · Critical". */
    function score_badge(int $score): HtmlString
    {
        $band = \App\Models\Risk::band($score);

        return new HtmlString(sprintf(
            '<span class="score-pill score-%s"><strong>%d</strong>%s</span>',
            $band, $score, e(ucfirst($band)),
        ));
    }
}

if (! function_exists('initials')) {
    function initials(?string $name): string
    {
        return collect(preg_split('/\s+/', trim((string) $name)))
            ->filter()->take(2)
            ->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))
            ->implode('') ?: '?';
    }
}

if (! function_exists('money')) {
    function money(mixed $amount, string $currency = 'GBP'): string
    {
        if ($amount === null) {
            return '—';
        }
        $symbol = ['GBP' => '£', 'USD' => '$', 'EUR' => '€', 'NGN' => '₦'][$currency] ?? $currency.' ';
        $amount = (float) $amount;

        return match (true) {
            $amount >= 1_000_000 => $symbol.rtrim(rtrim(number_format($amount / 1_000_000, 2), '0'), '.').'m',
            default => $symbol.number_format($amount, $amount == floor($amount) ? 0 : 2),
        };
    }
}

if (! function_exists('fmt_date')) {
    function fmt_date(mixed $date, string $format = 'M d, Y'): string
    {
        return $date ? Carbon::parse($date)->format($format) : '—';
    }
}

if (! function_exists('iso')) {
    /** ISO-8601 UTC timestamp with milliseconds, as the web app expects (2026-10-29T06:28:18.222Z). */
    function iso(mixed $date): ?string
    {
        return $date ? Carbon::parse($date)->utc()->format('Y-m-d\TH:i:s.v\Z') : null;
    }
}

if (! function_exists('role_label')) {
    function role_label(?string $role): string
    {
        return $role ? config("oyster.roles.$role.label", $role) : '—';
    }
}

if (! function_exists('avatar_color')) {
    /** Stable brand-palette colour for initials avatars. */
    function avatar_color(?string $seed): string
    {
        $palette = ['#0B3B36', '#0E6B63', '#155049', '#2160C4', '#7C3AED', '#C2410C', '#0F766E', '#374151'];

        return $palette[crc32((string) $seed) % count($palette)];
    }
}
