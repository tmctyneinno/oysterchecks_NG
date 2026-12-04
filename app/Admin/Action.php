<?php

namespace App\Admin;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * A workflow action on a single record (acknowledge an alert, approve a
 * policy, record a SAR decision, ...). Actions with fields open a modal form.
 */
class Action
{
    public string $icon = 'bi-lightning-charge';

    public string $style = 'light';

    public ?string $confirm = null;

    public ?string $description = null;

    /** @var Field[] */
    public array $fields = [];

    public ?Closure $visible = null;

    public ?Closure $handler = null;

    public string $success = 'Done.';

    public function __construct(public string $key, public string $label) {}

    public static function make(string $key, string $label): static
    {
        return new static($key, $label);
    }

    public function icon(string $icon): static { $this->icon = $icon; return $this; }

    /** Button style: primary | secondary | light | danger | warning | outline-primary | outline-danger. */
    public function style(string $style): static { $this->style = $style; return $this; }

    public function confirm(string $message): static { $this->confirm = $message; return $this; }

    public function description(string $text): static { $this->description = $text; return $this; }

    public function fields(array $fields): static { $this->fields = $fields; return $this; }

    /** fn (Model $record): bool */
    public function visible(Closure $callback): static { $this->visible = $callback; return $this; }

    /**
     * fn (Model $record, array $data): ?string. Return a string to override
     * the success message; throw ValidationException / abort() to fail.
     */
    public function handle(Closure $callback): static { $this->handler = $callback; return $this; }

    public function success(string $message): static { $this->success = $message; return $this; }

    public function isVisibleFor(Model $record): bool
    {
        return $this->visible ? (bool) ($this->visible)($record) : true;
    }

    public function rules(): array
    {
        $rules = [];
        foreach ($this->fields as $f) {
            $rules[$f->name] = $f->validationRules(true);
            if ($element = $f->elementRules()) {
                $rules[$f->name.'.*'] = $element;
            }
        }

        return $rules;
    }
}
