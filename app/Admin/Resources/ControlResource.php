<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Concerns\CommonFields;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\CcmRule;
use App\Models\Control;
use App\Models\Obligation;
use App\Models\Risk;
use Illuminate\Database\Eloquent\Model;

class ControlResource extends Resource
{
    use CommonFields;

    public static string $model = Control::class;

    public static string $slug = 'controls';

    public static string $label = 'Controls Library';

    public static string $singular = 'Control';

    public static string $icon = 'bi-ui-checks-grid';

    public static string $description = 'Preventive, detective and corrective controls mapped to risks and obligations.';

    public static array $search = ['ref', 'name', 'description'];

    public static array $with = ['owner', 'businessUnit', 'ccmRule'];

    public static array $defaultSort = ['ref', 'asc'];

    public function columns(): array
    {
        return [
            Column::make('ref', 'Control')->ref()->sortable(),
            Column::make('name')->title(fn (Control $c) => enum_label('control_type', $c->type).' · '.enum_label('control_frequency', $c->frequency))->sortable(),
            $this->ownerColumn(),
            $this->businessUnitColumn(),
            Column::make('effectiveness')->badge('effectiveness')->sortable(),
            Column::make('key_control', 'Key')->boolean(),
            Column::make('automated')->boolean(),
            Column::make('last_tested_at', 'Last tested')->relative()->sortable(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::enum('effectiveness', 'Effectiveness', 'effectiveness'),
            Filter::enum('type', 'Type', 'control_type')->icon('bi-diagram-3'),
            Filter::options('key_control', 'Key control', ['1' => 'Key controls', '0' => 'Non-key'])->icon('bi-key'),
            $this->businessUnitFilter(),
        ];
    }

    public function stats(): array
    {
        return [
            ['label' => 'Controls', 'value' => Control::count(), 'icon' => 'bi-ui-checks-grid', 'tone' => 'primary'],
            ['label' => 'Effective', 'value' => Control::where('effectiveness', 'effective')->count(), 'icon' => 'bi-patch-check', 'tone' => 'success'],
            ['label' => 'Ineffective / partial', 'value' => Control::whereIn('effectiveness', ['ineffective', 'partially_effective'])->count(), 'icon' => 'bi-patch-exclamation', 'tone' => 'danger'],
            ['label' => 'Automated', 'value' => Control::where('automated', true)->count(), 'icon' => 'bi-cpu', 'tone' => 'info'],
        ];
    }

    public function form(): array
    {
        return [
            'Control' => [
                Field::text('name')->required()->col(12),
                Field::enum('type', 'control_type')->required(),
                Field::enum('frequency', 'control_frequency')->required(),
                $this->ownerField()->required(),
                $this->businessUnitField(),
                Field::textarea('description'),
                Field::toggle('key_control')->label('Key control'),
                Field::toggle('automated')->label('Automated control'),
            ],
            'Monitoring & effectiveness' => [
                Field::enum('effectiveness', 'effectiveness')->default('not_tested')->required(),
                Field::belongsTo('ccm_rule_id', CcmRule::class)->label('CCM rule')->placeholder('Not continuously monitored'),
                Field::date('last_tested_at')->label('Last tested'),
            ],
            'Mappings' => [
                Field::belongsToMany('risks', Risk::class, 'ref', 'title')->label('Mitigates risks'),
                Field::belongsToMany('obligations', Obligation::class, 'ref', 'title')->label('Satisfies obligations'),
            ],
        ];
    }

    public function summary(Model $record): array
    {
        $rate = $record->pass_rate;

        return [
            'Test pass rate' => $rate === null ? 'No tests yet' : $rate.'%',
            'CCM rule' => $record->ccmRule ? $record->ccmRule->code.' · '.$record->ccmRule->name.' ('.enum_label('ccm_state', $record->ccmRule->state).')' : '—',
        ];
    }

    public function related(Model $record): array
    {
        return [
            ['title' => 'Test history', 'resource' => ControlTestResource::class, 'query' => $record->tests(), 'create' => ['control_id' => $record->id]],
            ['title' => 'Mitigated risks', 'resource' => RiskResource::class, 'query' => $record->risks()],
            ['title' => 'Obligations satisfied', 'resource' => ObligationResource::class, 'query' => $record->obligations()],
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('test', 'Record test')->icon('bi-clipboard2-check')->style('primary')
                ->description('Effectiveness follows the last three tests: all pass → effective, two most recent fail → ineffective, otherwise partially effective.')
                ->fields([
                    Field::enum('result', 'test_result')->required()->col(6),
                    Field::enum('method', 'test_method')->required()->col(6),
                    Field::text('tester')->label('Tested by')->col(12),
                    Field::textarea('notes'),
                ])
                ->handle(function (Control $c, array $d) {
                    $c->tests()->create($d + ['tested_at' => now()]);
                    $c->recalculateEffectiveness();

                    return 'Test recorded. Control is now '.enum_label('effectiveness', $c->effectiveness).'.';
                }),
        ];
    }
}
