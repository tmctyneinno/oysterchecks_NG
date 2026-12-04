<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\Kri;
use App\Models\Risk;
use Illuminate\Database\Eloquent\Model;

class KriResource extends Resource
{
    public static string $model = Kri::class;

    public static string $slug = 'kris';

    public static string $label = 'Key Risk Indicators';

    public static string $singular = 'KRI';

    public static string $icon = 'bi-speedometer2';

    public static string $description = 'Indicators with amber and red limits. A red breach raises an alert to the risk owner.';

    public static array $search = ['name', 'risk.title', 'risk.ref'];

    public static array $with = ['risk'];

    public function columns(): array
    {
        return [
            Column::make('name', 'Indicator')->title(fn (Kri $k) => $k->risk?->ref.' · '.$k->risk?->title)->sortable(),
            Column::make('value', 'Current')->using(fn (Kri $k) => rtrim(rtrim(number_format($k->value, 2), '0'), '.').$k->unit)->sortable(),
            Column::make('amber', 'Amber at')->using(fn (Kri $k) => rtrim(rtrim(number_format($k->amber, 2), '0'), '.').$k->unit),
            Column::make('red', 'Red at')->using(fn (Kri $k) => rtrim(rtrim(number_format($k->red, 2), '0'), '.').$k->unit),
            Column::make('utilisation', 'Limit used')->progress(),
            Column::make('status')->badge('kri_status')->sortable(),
            Column::make('updated_at', 'Updated')->relative()->sortable(),
        ];
    }

    public function filters(): array
    {
        return [Filter::enum('status', 'Status', 'kri_status')];
    }

    public function stats(): array
    {
        return [
            ['label' => 'Indicators', 'value' => Kri::count(), 'icon' => 'bi-speedometer2', 'tone' => 'primary'],
            ['label' => 'Red', 'value' => Kri::where('status', 'red')->count(), 'icon' => 'bi-circle-fill', 'tone' => 'danger'],
            ['label' => 'Amber', 'value' => Kri::where('status', 'amber')->count(), 'icon' => 'bi-circle-half', 'tone' => 'warning'],
            ['label' => 'Green', 'value' => Kri::where('status', 'green')->count(), 'icon' => 'bi-check-circle', 'tone' => 'success'],
        ];
    }

    public function form(): array
    {
        return [
            'Indicator' => [
                Field::belongsTo('risk_id', Risk::class, 'title')->label('Risk')->required(),
                Field::text('name')->required(),
                Field::text('unit')->placeholder('%, days, count...')->rules('max:16')->col(4),
                Field::number('value')->label('Current value')->default(0)->required()->col(8),
            ],
            'Thresholds' => [
                Field::number('amber')->label('Amber limit')->required()->col(6),
                Field::number('red')->label('Red limit')->required()->rules('gte:amber')->col(6)
                    ->help('Status is calculated automatically from these limits.'),
            ],
        ];
    }

    public function summary(Model $record): array
    {
        return ['History (last readings)' => $record->history ? implode(' → ', array_slice($record->history, -8)) : '—'];
    }

    public function actions(): array
    {
        return [
            Action::make('reading', 'Record reading')->icon('bi-plus-slash-minus')->style('primary')
                ->fields([Field::number('value')->label('New value')->required()->col(12)])
                ->handle(function (Kri $k, array $d) {
                    $k->history = array_slice([...($k->history ?? []), (float) $d['value']], -12);
                    $k->value = $d['value'];
                    $k->save();

                    return 'Reading recorded. Status: '.ucfirst($k->status).'.';
                }),
        ];
    }
}
