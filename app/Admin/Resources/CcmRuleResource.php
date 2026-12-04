<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\Alert;
use App\Models\CcmRule;
use Illuminate\Database\Eloquent\Model;

class CcmRuleResource extends Resource
{
    public static string $model = CcmRule::class;

    public static string $slug = 'ccm-rules';

    public static string $label = 'CCM Rules';

    public static string $singular = 'CCM Rule';

    public static string $icon = 'bi-activity';

    public static string $description = 'Continuous controls monitoring rules that evaluate upstream data and raise alerts.';

    public static array $search = ['code', 'name', 'description', 'module'];

    public static array $defaultSort = ['code', 'asc'];

    public function columns(): array
    {
        return [
            Column::make('code', 'Rule')->ref()->sortable(),
            Column::make('name')->title('module')->sortable(),
            Column::make('severity')->badge('severity'),
            Column::make('state')->badge('ccm_state')->sortable(),
            Column::make('enabled')->boolean(),
            Column::make('sla_label', 'SLA')->using(fn ($r) => $r->sla_label),
            Column::make('last_breaches', 'Breaches')->number()->sortable(),
            Column::make('last_run_at', 'Last run')->relative()->sortable(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::enum('state', 'State', 'ccm_state'),
            Filter::enum('severity', 'Severity', 'severity')->icon('bi-exclamation-triangle'),
            Filter::enum('module', 'Module', 'alert_module')->icon('bi-grid'),
            Filter::options('enabled', 'Enabled', ['1' => 'Enabled', '0' => 'Disabled'])->icon('bi-toggle-on'),
        ];
    }

    public function stats(): array
    {
        return [
            ['label' => 'Rules enabled', 'value' => CcmRule::where('enabled', true)->count().' / '.CcmRule::count(), 'icon' => 'bi-toggle-on', 'tone' => 'primary'],
            ['label' => 'Failing', 'value' => CcmRule::where('state', 'fail')->count(), 'icon' => 'bi-x-octagon', 'tone' => 'danger'],
            ['label' => 'Warnings', 'value' => CcmRule::where('state', 'warn')->count(), 'icon' => 'bi-exclamation-diamond', 'tone' => 'warning'],
            ['label' => 'Open CCM alerts', 'value' => Alert::open()->where('source', 'ccm')->count(), 'icon' => 'bi-bell', 'tone' => 'info'],
        ];
    }

    public function form(): array
    {
        return [
            'Rule definition' => [
                Field::text('code')->label('Rule code')->required()->placeholder('CCM-013')->rules('max:16', 'unique:ccm_rules,code,{id}'),
                Field::text('name')->required(),
                Field::enum('evaluator', 'ccm_evaluator')->required(),
                Field::enum('module', 'alert_module')->required(),
                Field::enum('data_source', 'data_source')->label('Data source'),
                Field::enum('severity', 'severity')->required(),
                Field::textarea('description')->placeholder('Condition that constitutes a breach...'),
            ],
            'SLA & escalation' => [
                Field::select('sla_type', [
                    'minutes' => 'Minutes', 'business_days' => 'Business days', 'end_of_day' => 'Same day',
                    'immediate' => 'Immediate', 'before_entity_due' => 'Minutes before entity due date',
                ])->label('SLA type')->default('minutes')->required(),
                Field::number('sla_value')->label('SLA value')->default(120)->required()->rules('integer', 'min:0')
                    ->help('Minutes or business days; ignored for "Same day" and "Immediate".'),
                Field::enumMany('escalation_path', 'escalation_role')->label('Escalation path'),
                Field::toggle('enabled')->label('Rule enabled')->default(true)->col(12),
            ],
        ];
    }

    public function related(Model $record): array
    {
        return [
            ['title' => 'Alerts raised by this rule', 'resource' => AlertResource::class, 'query' => $record->alerts()->latest('detected_at')],
            ['title' => 'Controls monitored', 'resource' => ControlResource::class, 'query' => $record->controls()],
        ];
    }

    public function summary(Model $record): array
    {
        return [
            'Escalation' => $record->escalation_label ?: '—',
            'Parameters' => $record->params ? collect($record->params)->map(fn ($v, $k) => "$k: ".(is_array($v) ? json_encode($v) : $v))->implode(', ') : '—',
            'Last result' => $record->last_breaches.' breaches · '.$record->last_warnings.' warnings',
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('run', 'Run now')->icon('bi-play-circle')->style('primary')
                ->visible(fn (CcmRule $r) => $r->enabled)
                ->handle(function (CcmRule $r) {
                    $open = Alert::open()->where('ccm_rule_id', $r->id)->count();
                    $r->update([
                        'last_run_at' => now(),
                        'last_breaches' => $open,
                        'state' => $open > 0 ? 'fail' : ($r->last_warnings > 0 ? 'warn' : 'pass'),
                    ]);

                    return "Rule evaluated: {$open} open breach(es).";
                }),
            Action::make('disable', 'Disable')->icon('bi-pause-circle')->style('outline-danger')
                ->visible(fn (CcmRule $r) => $r->enabled)
                ->confirm('Disable this rule? It will stop raising alerts.')
                ->handle(fn (CcmRule $r) => $r->update(['enabled' => false]))->success('Rule disabled.'),
            Action::make('enable', 'Enable')->icon('bi-play')->style('secondary')
                ->visible(fn (CcmRule $r) => ! $r->enabled)
                ->handle(fn (CcmRule $r) => $r->update(['enabled' => true]))->success('Rule enabled.'),
        ];
    }
}
