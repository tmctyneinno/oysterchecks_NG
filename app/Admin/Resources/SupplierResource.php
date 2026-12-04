<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Concerns\CommonFields;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\Supplier;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class SupplierResource extends Resource
{
    use CommonFields;

    public static string $model = Supplier::class;

    public static string $slug = 'suppliers';

    public static string $label = 'Suppliers (TPRM)';

    public static string $singular = 'Supplier';

    public static string $icon = 'bi-truck';

    public static string $description = 'Third-party risk management: tiering, due diligence, monitoring and review cycles.';

    public static array $search = ['ref', 'name', 'services'];

    public static array $with = ['owner'];

    public static array $defaultSort = ['ref', 'asc'];

    public function columns(): array
    {
        return [
            Column::make('ref', 'Supplier')->ref()->sortable(),
            Column::make('name')->title('services')->sortable(),
            Column::make('tier')->badge('supplier_tier')->sortable(),
            Column::make('annual_spend', 'Annual spend')->using(fn (Supplier $s) => money($s->annual_spend))->sortable(),
            Column::make('dd_status', 'Due diligence')->badge('dd_status'),
            Column::make('questionnaire_score', 'Score')->using(fn (Supplier $s) => $s->questionnaire_score === null ? '—' : $s->questionnaire_score.'/100'),
            Column::make('sanctions_status', 'Sanctions')->badge('sanctions_status'),
            Column::make('status')->badge('supplier_status')->sortable(),
            Column::make('next_review_at', 'Next review')->using(fn (Supplier $s) => new HtmlString(
                '<span class="'.($s->review_overdue ? 'text-danger fw-bold' : '').'">'.e(fmt_date($s->next_review_at)).'</span>'
                .(count($s->monitoring_flags ?? []) ? ' <i class="bi bi-flag-fill text-danger" title="Monitoring flags"></i>' : '')
            ))->sortable(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::enum('tier', 'Tier', 'supplier_tier')->icon('bi-layers'),
            Filter::enum('status', 'Status', 'supplier_status'),
            Filter::enum('dd_status', 'Due diligence', 'dd_status')->icon('bi-clipboard-check'),
            Filter::options('review', 'Review', ['overdue' => 'Review overdue', 'flagged' => 'Has monitoring flags'])->icon('bi-alarm')
                ->query(fn (Builder $q, $v) => $v === 'overdue'
                    ? $q->where('next_review_at', '<', now())
                    : $q->whereNotNull('monitoring_flags')->where('monitoring_flags', '!=', '[]')),
        ];
    }

    public function stats(): array
    {
        return [
            ['label' => 'Active suppliers', 'value' => Supplier::where('status', 'active')->count(), 'icon' => 'bi-truck', 'tone' => 'primary'],
            ['label' => 'Critical tier', 'value' => Supplier::where('tier', 'critical')->count(), 'icon' => 'bi-star', 'tone' => 'warning'],
            ['label' => 'Reviews overdue', 'value' => Supplier::where('next_review_at', '<', now())->count(), 'icon' => 'bi-alarm', 'tone' => 'danger'],
            ['label' => 'Total annual spend', 'value' => money(Supplier::sum('annual_spend')), 'icon' => 'bi-cash-coin', 'tone' => 'info'],
        ];
    }

    public function form(): array
    {
        return [
            'Supplier' => [
                Field::text('name')->required(),
                Field::text('services')->required(),
                $this->ownerField()->label('Relationship owner')->required(),
                Field::enum('country', 'country')->required(),
                Field::number('annual_spend')->label('Annual spend')->prefix('£')->default(0)->rules('min:0'),
                Field::enum('status', 'supplier_status')->default('onboarding')->required(),
                Field::toggle('data_access')->label('Accesses customer / personal data'),
                Field::toggle('dpa_in_place')->label('Data processing agreement in place'),
            ],
            'Due diligence & monitoring' => [
                Field::enum('tier', 'supplier_tier')->default('medium')->required(),
                Field::enum('dd_status', 'dd_status')->label('Due diligence')->default('pending')->required(),
                Field::number('questionnaire_score')->label('Questionnaire score')->suffix('/100')->rules('integer', 'between:0,100'),
                Field::enum('sanctions_status', 'sanctions_status')->label('Sanctions screening')->default('pending')->required(),
                Field::tags('monitoring_flags')->label('Monitoring flags')->help('Comma separated, e.g. Adverse media, SOC2 report expired'),
            ],
            'Review cycle' => [
                Field::date('last_review_at')->label('Last review')->col(4),
                Field::date('next_review_at')->label('Next review')->col(4),
                Field::date('contract_renewal_at')->label('Contract renewal')->col(4),
            ],
        ];
    }

    public function summary(Model $record): array
    {
        return [
            'Monitoring flags' => count($record->monitoring_flags ?? []) ? implode(' · ', $record->monitoring_flags) : 'None',
            'Review cadence' => (Supplier::REVIEW_MONTHS[$record->tier] ?? 24).' months ('.enum_label('supplier_tier', $record->tier).' tier)',
            'Contract renewal' => $record->contract_renewal_at ? fmt_date($record->contract_renewal_at).($record->renewal_soon ? ' · within 90 days' : '') : '—',
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('complete-dd', 'Complete due diligence')->icon('bi-clipboard-check')->style('primary')
                ->visible(fn (Supplier $s) => $s->dd_status !== 'complete')
                ->fields([
                    Field::number('questionnaire_score')->label('Questionnaire score (0 - 100)')->required()->rules('integer', 'between:0,100')->col(6),
                    Field::enum('sanctions_status', 'sanctions_status')->label('Sanctions screening')->required()->col(6),
                ])
                ->handle(function (Supplier $s, array $d) {
                    if ($d['sanctions_status'] === 'confirmed_match') {
                        throw new DomainException('Confirmed sanctions match. Onboarding cannot proceed. Escalate to the MLRO.');
                    }
                    $s->update($d + [
                        'dd_status' => 'complete', 'status' => 'active', 'last_review_at' => now(),
                        'next_review_at' => now()->addMonths(Supplier::REVIEW_MONTHS[$s->tier] ?? 24),
                    ]);
                })->success('Due diligence complete. Supplier activated.'),

            Action::make('review', 'Record review')->icon('bi-calendar-check')
                ->fields([Field::textarea('note')->label('Review note')->required()->rules('min:5')])
                ->handle(fn (Supplier $s) => $s->update([
                    'last_review_at' => now(), 'next_review_at' => now()->addMonths(Supplier::REVIEW_MONTHS[$s->tier] ?? 24),
                ]))->success('Periodic review recorded.'),

            Action::make('flag', 'Raise flag')->icon('bi-flag')->style('warning')
                ->fields([Field::text('flag')->label('Monitoring flag')->required()->rules('min:3')->col(12)])
                ->handle(fn (Supplier $s, array $d) => $s->update(['monitoring_flags' => [...($s->monitoring_flags ?? []), $d['flag']]]))
                ->success('Monitoring flag raised.'),

            Action::make('clear-flags', 'Clear flags')->icon('bi-flag')->style('outline-danger')
                ->visible(fn (Supplier $s) => count($s->monitoring_flags ?? []) > 0)
                ->fields([Field::textarea('note')->label('Resolution note')->required()->rules('min:5')])
                ->handle(fn (Supplier $s) => $s->update(['monitoring_flags' => []]))
                ->success('Monitoring flags cleared.'),
        ];
    }
}
