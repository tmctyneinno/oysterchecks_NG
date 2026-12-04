<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Concerns\CommonFields;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\EsgMetric;

class EsgMetricResource extends Resource
{
    use CommonFields;

    public static string $model = EsgMetric::class;

    public static string $slug = 'esg';

    public static string $label = 'ESG Metrics';

    public static string $singular = 'ESG Metric';

    public static string $icon = 'bi-tree';

    public static string $description = 'Environmental, social and governance disclosures against targets (TCFD, CSRD, GRI).';

    public static array $search = ['name', 'framework', 'evidence_note'];

    public static array $with = ['owner'];

    public static array $defaultSort = ['pillar', 'asc'];

    private static function fmt(?float $v, ?string $unit): string
    {
        return $v === null ? '—' : rtrim(rtrim(number_format($v, 2), '0'), '.').($unit ? ' '.$unit : '');
    }

    public function columns(): array
    {
        return [
            Column::make('name', 'Metric')->title(fn ($m) => $m->framework.' · '.enum_label('esg_pillar', $m->pillar))->sortable(),
            Column::make('value', 'Actual')->using(fn (EsgMetric $m) => self::fmt($m->value, $m->unit))->sortable(),
            Column::make('target')->using(fn (EsgMetric $m) => ($m->lower_is_better ? '≤ ' : '≥ ').self::fmt($m->target, $m->unit)),
            Column::make('status')->badge('esg_status')->sortable(),
            Column::make('period'),
            $this->ownerColumn(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::enum('pillar', 'Pillar', 'esg_pillar')->icon('bi-columns'),
            Filter::enum('framework', 'Framework', 'esg_framework')->icon('bi-collection'),
            Filter::enum('status', 'Status', 'esg_status'),
        ];
    }

    public function stats(): array
    {
        return collect(['on_track' => ['bi-check-circle', 'success'], 'at_risk' => ['bi-exclamation-circle', 'warning'], 'off_track' => ['bi-x-circle', 'danger'], 'no_data' => ['bi-question-circle', 'info']])
            ->map(fn ($meta, $status) => ['label' => enum_label('esg_status', $status), 'value' => EsgMetric::where('status', $status)->count(), 'icon' => $meta[0], 'tone' => $meta[1]])
            ->values()->all();
    }

    public function form(): array
    {
        return [
            'Metric' => [
                Field::text('name')->required()->col(12),
                Field::enum('framework', 'esg_framework')->required(),
                Field::enum('pillar', 'esg_pillar')->required(),
                Field::text('period')->required()->default('FY'.now()->year),
                $this->ownerField()->required(),
            ],
            'Performance' => [
                Field::number('value')->label('Actual value')->attrs(['step' => 'any'])->col(4),
                Field::number('target')->attrs(['step' => 'any'])->col(4),
                Field::text('unit')->placeholder('%, tCO2e...')->rules('max:16')->col(4),
                Field::toggle('lower_is_better')->label('Lower is better (e.g. emissions)')->col(12),
                Field::textarea('evidence_note')->label('Evidence source')->help('Status is calculated automatically: within 10% of target is "at risk".'),
            ],
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('update-value', 'Update figure')->icon('bi-pencil-square')->style('primary')
                ->fields([
                    Field::number('value')->label('New value')->required()->attrs(['step' => 'any'])->col(12),
                    Field::textarea('evidence_note')->label('Evidence source')->required()->rules('min:5'),
                ])
                ->handle(function (EsgMetric $m, array $d) {
                    $m->update($d);

                    return 'Figure updated. Status: '.enum_label('esg_status', $m->status).'.';
                }),
        ];
    }
}
