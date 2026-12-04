<?php

namespace App\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Describes how one module (risks, alerts, policies, ...) is listed, filtered,
 * created, edited and worked in the admin panel. Subclasses live in
 * app/Admin/Resources and are registered in App\Admin\AdminPanel.
 */
abstract class Resource
{
    /** @var class-string<Model> */
    public static string $model;

    public static string $slug;

    public static string $label;

    public static string $singular;

    public static string $icon = 'bi-collection';

    public static string $description = '';

    /** Columns searched by the table search box. */
    public static array $search = [];

    /** Relations eager-loaded on the index table. */
    public static array $with = [];

    public static array $defaultSort = ['id', 'desc'];

    public static bool $canCreate = true;

    public static bool $canEdit = true;

    public static bool $canDelete = true;

    /** @return Column[] */
    abstract public function columns(): array;

    /** @return array<string, Field[]> Form fields grouped into titled cards. */
    abstract public function form(): array;

    /** @return Filter[] */
    public function filters(): array
    {
        return [];
    }

    /** @return Action[] */
    public function actions(): array
    {
        return [];
    }

    /** Quick stat cards above the table: [['label','value','icon','tone','hint'], ...]. */
    public function stats(): array
    {
        return [];
    }

    /**
     * Related tables on the detail page:
     * [['title' => ..., 'resource' => XResource::class, 'query' => Builder, 'create' => ['fk' => id]], ...]
     */
    public function related(Model $record): array
    {
        return [];
    }

    /** Extra key/value facts shown in the detail page summary card. */
    public function summary(Model $record): array
    {
        return [];
    }

    /** Per-record delete guard (e.g. a super admin cannot delete themselves). */
    public function deletable(Model $record): bool
    {
        return static::$canDelete;
    }

    public function title(Model $record): string
    {
        return (string) ($record->title ?? $record->name ?? $record->ref ?? static::$singular.' #'.$record->getKey());
    }

    public function subtitle(Model $record): ?string
    {
        return $record->ref ?? null;
    }

    // ---- Querying -----------------------------------------------------------

    public function newQuery(): Builder
    {
        return static::$model::query()->with(static::$with);
    }

    public function indexQuery(Request $request): Builder
    {
        $query = $this->newQuery();

        if ($term = trim((string) $request->query('search'))) {
            $query->where(function (Builder $q) use ($term) {
                foreach (static::$search as $column) {
                    str_contains($column, '.')
                        ? $q->orWhereHas(str($column)->beforeLast('.')->value(), fn ($r) => $r->where(str($column)->afterLast('.')->value(), 'like', "%{$term}%"))
                        : $q->orWhere($column, 'like', "%{$term}%");
                }
            });
        }

        foreach ($this->filters() as $filter) {
            $filter->apply($query, $request->query($filter->key));
        }

        $sortable = collect($this->columns())->pluck('sortable')->filter()->all();
        $sort = in_array($request->query('sort'), $sortable, true) ? $request->query('sort') : static::$defaultSort[0];
        $direction = $request->query('direction') === 'asc' ? 'asc' : ($request->query('sort') ? 'desc' : static::$defaultSort[1]);

        return $query->orderBy($sort, $direction);
    }

    // ---- Forms & persistence ---------------------------------------------------

    /** @return Collection<int, Field> */
    public function fields(bool $creating): Collection
    {
        return collect($this->form())->flatten()
            ->filter(fn (Field $f) => $creating ? $f->onCreate : $f->onEdit)
            ->values();
    }

    public function rules(?Model $record = null): array
    {
        $creating = ! $record?->exists;

        $rules = [];

        foreach ($this->fields($creating) as $f) {
            $rules[$f->name] = array_map(
                fn ($rule) => is_string($rule) ? str_replace('{id}', (string) ($record?->getKey() ?? 'NULL'), $rule) : $rule,
                $f->validationRules($creating),
            );
            if ($element = $f->elementRules()) {
                $rules[$f->name.'.*'] = $element;
            }
        }

        return $rules;
    }

    public function save(Model $record, array $input): Model
    {
        $creating = ! $record->exists;
        $relations = [];

        foreach ($this->fields($creating) as $field) {
            if ($field->isRelation()) {
                $relations[$field->relation] = $input[$field->name] ?? [];

                continue;
            }
            if ($field->type === 'password' && blank($input[$field->name] ?? null)) {
                continue;
            }
            $record->{$field->name} = $field->dehydrate($input[$field->name] ?? null);
        }

        $this->beforeSave($record, $input);
        $record->save();

        foreach ($relations as $relation => $ids) {
            $record->{$relation}()->sync($ids);
        }

        $this->afterSave($record, $input);

        return $record;
    }

    protected function beforeSave(Model $record, array $input): void {}

    protected function afterSave(Model $record, array $input): void {}

    public function action(string $key): ?Action
    {
        return collect($this->actions())->first(fn (Action $a) => $a->key === $key);
    }

    // ---- Routing helpers --------------------------------------------------------

    public static function route(string $name, mixed $params = []): string
    {
        return route('admin.'.static::$slug.'.'.$name, $params);
    }
}
