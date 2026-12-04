<?php

namespace App\Admin\Concerns;

use App\Admin\Column;
use App\Admin\Field;
use App\Admin\Filter;
use App\Models\BusinessUnit;
use App\Models\User;

/**
 * Field / column / filter shortcuts shared by many GRC modules.
 */
trait CommonFields
{
    protected function ownerField(string $name = 'owner_id', string $label = 'Owner'): Field
    {
        return Field::belongsTo($name, User::class)->label($label)->placeholder('Select a person');
    }

    protected function businessUnitField(): Field
    {
        return Field::belongsTo('business_unit_id', BusinessUnit::class)->label('Business unit')->placeholder('Group-wide');
    }

    protected function ownerColumn(string $relation = 'owner', string $label = 'Owner'): Column
    {
        return Column::make("$relation.name", $label)->person(fn ($r) => $r->{$relation}?->role_label);
    }

    protected function businessUnitColumn(): Column
    {
        return Column::make('businessUnit.name', 'Business unit')->using(fn ($r) => $r->businessUnit?->name ?? 'Group-wide');
    }

    protected function businessUnitFilter(): Filter
    {
        return Filter::options('business_unit_id', 'Business unit', fn () => BusinessUnit::orderBy('name')->pluck('name', 'id')->all())
            ->icon('bi-building');
    }

    protected function ownerFilter(string $key = 'owner_id', string $label = 'Owner'): Filter
    {
        return Filter::options($key, $label, fn () => User::orderBy('name')->pluck('name', 'id')->all())->icon('bi-person');
    }
}
