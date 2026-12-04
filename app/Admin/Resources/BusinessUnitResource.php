<?php

namespace App\Admin\Resources;

use App\Admin\Column;
use App\Admin\Field;
use App\Admin\Resource;
use App\Models\BusinessUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BusinessUnitResource extends Resource
{
    public static string $model = BusinessUnit::class;

    public static string $slug = 'business-units';

    public static string $label = 'Business Units';

    public static string $singular = 'Business Unit';

    public static string $icon = 'bi-building';

    public static string $description = 'Organisational units used to scope users, risks, controls and incidents.';

    public static array $search = ['name', 'code', 'description'];

    public static array $defaultSort = ['name', 'asc'];

    public function newQuery(): Builder
    {
        return parent::newQuery()->withCount(['users', 'risks', 'controls']);
    }

    public function subtitle(Model $record): ?string
    {
        return $record->code;
    }

    public function columns(): array
    {
        return [
            Column::make('code')->ref()->sortable(),
            Column::make('name')->title('description')->sortable(),
            Column::make('users_count', 'Users')->number(),
            Column::make('risks_count', 'Risks')->number(),
            Column::make('controls_count', 'Controls')->number(),
            Column::make('active', 'Status')->using(fn ($b) => $b->active ? badge('active') : badge('retired', null, 'Inactive')),
        ];
    }

    public function form(): array
    {
        return [
            'Business unit' => [
                Field::text('name')->required()->rules('unique:business_units,name,{id}'),
                Field::text('code')->required()->placeholder('RETAIL')->rules('max:12', 'alpha_dash', 'unique:business_units,code,{id}'),
                Field::textarea('description'),
                Field::toggle('active')->default(true)->col(12),
            ],
        ];
    }

    public function related(Model $record): array
    {
        return [
            ['title' => 'Users', 'resource' => UserResource::class, 'query' => $record->users(), 'create' => ['business_unit_id' => $record->id]],
            ['title' => 'Risks', 'resource' => RiskResource::class, 'query' => $record->risks(), 'create' => ['business_unit_id' => $record->id]],
        ];
    }
}
