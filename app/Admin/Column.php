<?php

namespace App\Admin;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * A table column, rendered with the template's table-custom cell styles
 * (table-order-id, table-user-cell, badge-table, table-amount, ...).
 */
class Column
{
    public string $label;

    public string $format = 'text';

    public ?string $enum = null;

    public string|Closure|null $sub = null;

    public ?Closure $using = null;

    public ?string $sortable = null;

    public string $align = 'start';

    public string $currencyKey = 'currency';

    public bool $exportable = true;

    public function __construct(public string $key)
    {
        $this->label = str($key)->afterLast('.')->replace(['_id', '_'], ['', ' '])->ucfirst()->value();
    }

    public static function make(string $key, ?string $label = null): static
    {
        $column = new static($key);
        if ($label) {
            $column->label = $label;
        }

        return $column;
    }

    // ---- Formats ---------------------------------------------------------------

    /** Monospace reference like #ORD-9982 in the template. */
    public function ref(): static { $this->format = 'ref'; return $this; }

    /** Bold primary text with an optional muted second line. */
    public function title(string|Closure|null $sub = null): static { $this->format = 'title'; $this->sub = $sub; return $this; }

    /** Initials avatar + name (+ sub) like the template's customer cell. */
    public function person(string|Closure|null $sub = null): static { $this->format = 'person'; $this->sub = $sub; return $this; }

    public function badge(?string $enum = null): static { $this->format = 'badge'; $this->enum = $enum; return $this; }

    public function enum(string $enum): static { $this->format = 'enum'; $this->enum = $enum; return $this; }

    public function date(): static { $this->format = 'date'; return $this; }

    public function datetime(): static { $this->format = 'datetime'; return $this; }

    public function relative(): static { $this->format = 'relative'; return $this; }

    public function money(string $currencyKey = 'currency'): static { $this->format = 'money'; $this->currencyKey = $currencyKey; $this->align = 'end'; return $this; }

    public function boolean(): static { $this->format = 'boolean'; $this->align = 'center'; return $this; }

    public function progress(): static { $this->format = 'progress'; return $this; }

    public function number(): static { $this->format = 'number'; $this->align = 'end'; return $this; }

    /** Custom renderer: fn (Model $record) => string|HtmlString. */
    public function using(Closure $callback): static { $this->using = $callback; return $this; }

    public function sortable(?string $column = null): static { $this->sortable = $column ?? $this->key; return $this; }

    public function align(string $align): static { $this->align = $align; return $this; }

    public function hideFromExport(): static { $this->exportable = false; return $this; }

    // ---- Rendering ---------------------------------------------------------------

    public function raw(Model $record): mixed
    {
        return $this->using && $this->format === 'text' ? ($this->using)($record) : data_get($record, $this->key);
    }

    public function subValue(Model $record): ?string
    {
        if ($this->sub === null) {
            return null;
        }

        return $this->sub instanceof Closure ? ($this->sub)($record) : data_get($record, $this->sub);
    }

    /** Plain-text value for CSV export. */
    public function plain(Model $record): string
    {
        $value = $this->raw($record);

        if ($value instanceof HtmlString) {
            return trim(strip_tags($value->toHtml()));
        }

        return match ($this->format) {
            'badge', 'enum' => enum_label($this->enum, $value),
            'boolean' => $value ? 'Yes' : 'No',
            'date', 'datetime', 'relative' => $value ? fmt_date($value, 'Y-m-d H:i') : '',
            default => is_array($value) ? implode('; ', $value) : (string) $value,
        };
    }

    public function render(Model $record): HtmlString|string
    {
        if ($this->using && $this->format !== 'text') {
            $value = ($this->using)($record);
        } else {
            $value = $this->raw($record);
        }

        if ($value instanceof HtmlString) {
            return $value;
        }

        return new HtmlString(view('admin.partials.cell', [
            'column' => $this,
            'value' => $value,
            'sub' => $this->subValue($record),
            'record' => $record,
        ])->render());
    }
}
