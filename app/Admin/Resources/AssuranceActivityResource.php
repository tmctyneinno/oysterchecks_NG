<?php

namespace App\Admin\Resources;

use App\Admin\Column;
use App\Admin\Concerns\CommonFields;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\AssuranceActivity;
use App\Models\Control;
use Illuminate\Database\Eloquent\Model;

class AssuranceActivityResource extends Resource
{
    use CommonFields;

    public static string $model = AssuranceActivity::class;

    public static string $slug = 'assurance';

    public static string $label = 'Assurance Map';

    public static string $singular = 'Assurance Activity';

    public static string $icon = 'bi-diagram-3';

    public static string $description = 'Combined assurance across the three lines of defence and external providers.';

    public static array $search = ['title', 'provider'];

    public static array $with = ['owner'];

    public static array $defaultSort = ['planned_start', 'desc'];

    public function columns(): array
    {
        return [
            Column::make('title', 'Activity')->title(fn ($a) => enum_label('assurance_provider', $a->provider))->sortable(),
            Column::make('line', 'Line')->using(fn ($a) => badge('line'.$a->line, null, enum_label('assurance_line', $a->line), ['', 'info', 'pending', 'success'][$a->line] ?? 'neutral')),
            Column::make('activity_type', 'Type')->enum('assurance_type'),
            $this->ownerColumn(),
            Column::make('planned_start', 'Start')->date()->sortable(),
            Column::make('planned_end', 'End')->date()->sortable(),
            Column::make('status')->badge('activity_status')->sortable(),
            Column::make('rating')->badge('assurance_rating'),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::enum('line', 'Line', 'assurance_line')->icon('bi-layers'),
            Filter::enum('provider', 'Provider', 'assurance_provider')->icon('bi-person-badge'),
            Filter::enum('status', 'Status', 'activity_status'),
        ];
    }

    public function stats(): array
    {
        return collect(enum_options('assurance_line'))->map(fn ($label, $line) => [
            'label' => $label.' activities', 'value' => AssuranceActivity::where('line', $line)->count(),
            'icon' => ['', 'bi-1-circle', 'bi-2-circle', 'bi-3-circle'][$line], 'tone' => ['', 'info', 'warning', 'success'][$line],
        ])->values()->push([
            'label' => 'Needs improvement', 'value' => AssuranceActivity::whereIn('rating', ['needs_improvement', 'unsatisfactory'])->count(),
            'icon' => 'bi-exclamation-triangle', 'tone' => 'danger',
        ])->all();
    }

    public function form(): array
    {
        return [
            'Activity' => [
                Field::text('title')->required()->col(12),
                Field::enum('line', 'assurance_line')->label('Line of defence')->required(),
                Field::enum('provider', 'assurance_provider')->required(),
                Field::enum('activity_type', 'assurance_type')->label('Activity type')->required(),
                $this->ownerField()->required(),
            ],
            'Schedule & outcome' => [
                Field::date('planned_start')->label('Planned start'),
                Field::date('planned_end')->label('Planned end')->rules('nullable', 'after_or_equal:planned_start'),
                Field::enum('status', 'activity_status')->default('planned')->required(),
                Field::enum('rating', 'assurance_rating')->placeholder('Not rated'),
            ],
            'Coverage' => [
                Field::belongsToMany('controls', Control::class, 'ref', 'name')->label('Controls assured'),
            ],
        ];
    }

    public function related(Model $record): array
    {
        return [['title' => 'Controls covered', 'resource' => ControlResource::class, 'query' => $record->controls()]];
    }
}
