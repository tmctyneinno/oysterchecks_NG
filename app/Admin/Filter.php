<?php

namespace App\Admin;

use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * A dropdown filter in the table header (template: "Status Filter" button).
 */
class Filter
{
    public array|Closure $options = [];

    public ?Closure $query = null;

    public function __construct(public string $key, public string $label, public string $icon = 'bi-funnel') {}

    public static function enum(string $key, string $label, string $enum): static
    {
        $filter = new static($key, $label);
        $filter->options = fn () => enum_options($enum);

        return $filter;
    }

    public static function options(string $key, string $label, array|Closure $options): static
    {
        $filter = new static($key, $label);
        $filter->options = $options;

        return $filter;
    }

    public function icon(string $icon): static { $this->icon = $icon; return $this; }

    /** Custom query: fn (Builder $query, string $value) => void. */
    public function query(Closure $callback): static { $this->query = $callback; return $this; }

    public function resolveOptions(): array
    {
        return $this->options instanceof Closure ? ($this->options)() : $this->options;
    }

    public function apply(Builder $query, mixed $value): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $this->query ? ($this->query)($query, $value) : $query->where($this->key, $value);
    }
}
