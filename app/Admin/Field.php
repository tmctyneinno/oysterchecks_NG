<?php

namespace App\Admin;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * A form field definition, rendered with the template's form components
 * (form-control-custom, form-select-custom, form-switch-custom, input-group-custom).
 */
class Field
{
    public string $label;

    public array $rules = [];

    public bool $required = false;

    public int $col = 6;

    public ?string $help = null;

    public ?string $placeholder = null;

    public ?string $prefix = null;

    public ?string $suffix = null;

    public mixed $default = null;

    public array|Closure|null $options = null;

    public ?string $enum = null;

    public ?string $relation = null;

    public ?string $model = null;

    public string $display = 'name';

    public array $attributes = [];

    public bool $onCreate = true;

    public bool $onEdit = true;

    public function __construct(public string $name, public string $type = 'text')
    {
        $this->label = str($name)->replace(['_id', '_'], ['', ' '])->ucfirst()->value();
    }

    // ---- Factories ----------------------------------------------------------

    public static function text(string $name): static { return new static($name, 'text'); }

    public static function email(string $name): static { return (new static($name, 'email'))->rules('email'); }

    public static function password(string $name): static { return new static($name, 'password'); }

    public static function number(string $name): static { return (new static($name, 'number'))->rules('numeric'); }

    public static function textarea(string $name): static { return (new static($name, 'textarea'))->col(12); }

    public static function date(string $name): static { return (new static($name, 'date'))->rules('date'); }

    public static function datetime(string $name): static { return (new static($name, 'datetime'))->rules('date'); }

    public static function toggle(string $name): static { return (new static($name, 'toggle'))->rules('boolean'); }

    /** Comma separated input stored as a JSON array. */
    public static function tags(string $name): static { return (new static($name, 'tags'))->col(12); }

    /** Select from a config enum: Field::enum('status', 'alert_status'). */
    public static function enum(string $name, string $enum): static
    {
        $field = new static($name, 'select');
        $field->enum = $enum;
        $field->options = fn () => enum_options($enum);

        return $field;
    }

    /** Multi-select from a config enum, stored as a JSON array. */
    public static function enumMany(string $name, string $enum): static
    {
        $field = static::enum($name, $enum);
        $field->type = 'checkboxes';

        return $field->col(12);
    }

    public static function select(string $name, array|Closure $options): static
    {
        $field = new static($name, 'select');
        $field->options = $options;

        return $field;
    }

    /** Foreign key select: Field::belongsTo('owner_id', User::class). */
    public static function belongsTo(string $name, string $model, string $display = 'name'): static
    {
        $field = new static($name, 'select');
        $field->model = $model;
        $field->display = $display;
        $field->options = fn () => $model::query()->orderBy($display)->pluck($display, 'id')->all();
        $field->rules[] = 'exists:'.(new $model)->getTable().',id';

        return $field;
    }

    /**
     * Many-to-many relation synced after save:
     * Field::belongsToMany('controls', Control::class, 'ref', 'name') → "C-001 · Customer identity verification".
     */
    public static function belongsToMany(string $relation, string $model, string $display = 'name', ?string $secondary = null): static
    {
        $field = new static($relation, 'multiselect');
        $field->relation = $relation;
        $field->model = $model;
        $field->display = $display;
        $field->options = fn () => $model::query()->orderBy($display)->get()
            ->mapWithKeys(fn ($m) => [$m->id => $m->{$display}.($secondary ? ' · '.$m->{$secondary} : '')])->all();
        $field->col = 12;

        return $field;
    }

    // ---- Fluent modifiers ---------------------------------------------------

    public function label(string $label): static { $this->label = $label; return $this; }

    public function rules(string|array ...$rules): static
    {
        foreach ($rules as $rule) {
            array_push($this->rules, ...(array) $rule);
        }

        return $this;
    }

    public function required(bool $required = true): static { $this->required = $required; return $this; }

    public function col(int $col): static { $this->col = $col; return $this; }

    public function help(string $help): static { $this->help = $help; return $this; }

    public function placeholder(string $text): static { $this->placeholder = $text; return $this; }

    public function prefix(string $prefix): static { $this->prefix = $prefix; return $this; }

    public function suffix(string $suffix): static { $this->suffix = $suffix; return $this; }

    public function default(mixed $value): static { $this->default = $value; return $this; }

    public function attrs(array $attributes): static { $this->attributes = $attributes + $this->attributes; return $this; }

    public function onlyOnCreate(): static { $this->onEdit = false; return $this; }

    public function onlyOnEdit(): static { $this->onCreate = false; return $this; }

    // ---- Runtime --------------------------------------------------------------

    public function resolveOptions(): array
    {
        return $this->options instanceof Closure ? ($this->options)() : ($this->options ?? []);
    }

    /** Value shown in the form for an existing record. */
    public function formValue(?Model $record): mixed
    {
        if (! $record || ! $record->exists) {
            return $this->default;
        }

        return match ($this->type) {
            'multiselect' => $record->{$this->relation}()->pluck((new $this->model)->getTable().'.id')->all(),
            'password' => null,
            'tags' => implode(', ', (array) $record->{$this->name}),
            'date' => $record->{$this->name}?->format('Y-m-d'),
            'datetime' => $record->{$this->name}?->format('Y-m-d\TH:i'),
            default => $record->{$this->name},
        };
    }

    /** Validation rules for this field. */
    public function validationRules(bool $creating): array
    {
        $base = match ($this->type) {
            'multiselect', 'checkboxes' => ['array'],
            'tags' => ['string', 'max:2000'],
            'text', 'textarea' => ['string', 'max:'.($this->type === 'text' ? 255 : 10000)],
            'select' => $this->model ? [] : [Rule::in(array_map('strval', array_keys($this->resolveOptions())))],
            default => [],
        };

        $presence = $this->type === 'toggle'
            ? ['nullable']
            : ($this->type === 'password' && ! $creating ? ['nullable'] : [$this->required ? 'required' : 'nullable']);

        return array_merge($presence, $base, $this->rules);
    }

    /** Rules applied to each element of an array field (checkbox groups). */
    public function elementRules(): array
    {
        return $this->type === 'checkboxes'
            ? [Rule::in(array_map('strval', array_keys($this->resolveOptions())))]
            : [];
    }

    /** Convert submitted input into the value stored on the model. */
    public function dehydrate(mixed $value): mixed
    {
        return match ($this->type) {
            'toggle' => (bool) $value,
            'tags' => collect(explode(',', (string) $value))->map(fn ($v) => trim($v))->filter()->values()->all(),
            'checkboxes' => array_values((array) $value),
            'number' => $value === null || $value === '' ? null : $value + 0,
            default => $value === '' ? null : $value,
        };
    }

    public function isRelation(): bool
    {
        return $this->type === 'multiselect';
    }
}
