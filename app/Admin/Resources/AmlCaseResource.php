<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Concerns\CommonFields;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\AmlCase;
use App\Models\Customer;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class AmlCaseResource extends Resource
{
    use CommonFields;

    public static string $model = AmlCase::class;

    public static string $slug = 'aml-cases';

    public static string $label = 'AML Cases';

    public static string $singular = 'AML Case';

    public static string $icon = 'bi-incognito';

    public static string $description = 'Financial crime investigations from alert to SAR decision and NCA submission.';

    public static array $search = ['ref', 'nca_reference', 'customer.name', 'customer.ref'];

    public static array $with = ['customer', 'analyst'];

    public static array $defaultSort = ['opened_at', 'desc'];

    public function title(Model $record): string
    {
        return $record->ref.' · '.$record->customer?->name;
    }

    public function subtitle(Model $record): ?string
    {
        return enum_label('aml_case_type', $record->type).' case';
    }

    public function columns(): array
    {
        return [
            Column::make('ref', 'Case')->ref()->sortable(),
            Column::make('customer.name', 'Customer')->title(fn ($c) => $c->customer?->ref.' · '.enum_label('customer_risk', $c->customer?->risk_rating).' risk'),
            Column::make('type')->enum('aml_case_type')->sortable(),
            Column::make('score', 'Risk score')->using(fn (AmlCase $c) => new HtmlString(sprintf(
                '<span class="score-pill score-%s"><strong>%d</strong>/100</span>',
                $c->score >= 80 ? 'critical' : ($c->score >= 60 ? 'high' : ($c->score >= 40 ? 'moderate' : 'low')), $c->score,
            )))->sortable(),
            Column::make('status')->badge('aml_case_status')->sortable(),
            $this->ownerColumn('analyst', 'Analyst'),
            Column::make('opened_at', 'Opened')->relative()->sortable(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::options('view', 'View', ['open' => 'Open cases', 'sar' => 'SAR pending submission', 'closed' => 'Closed / submitted'])->icon('bi-eye')
                ->query(fn (Builder $q, $v) => match ($v) {
                    'open' => $q->whereIn('status', AmlCase::OPEN_STATUSES),
                    'sar' => $q->where('status', 'sar_decided'),
                    default => $q->whereIn('status', ['closed', 'sar_submitted']),
                }),
            Filter::enum('status', 'Status', 'aml_case_status'),
            Filter::enum('type', 'Type', 'aml_case_type')->icon('bi-tag'),
            $this->ownerFilter('analyst_id', 'Analyst'),
        ];
    }

    public function stats(): array
    {
        return [
            ['label' => 'Open cases', 'value' => AmlCase::whereIn('status', AmlCase::OPEN_STATUSES)->count(), 'icon' => 'bi-folder2-open', 'tone' => 'primary'],
            ['label' => 'Escalated to MLRO', 'value' => AmlCase::where('status', 'escalated')->count(), 'icon' => 'bi-arrow-up-right-circle', 'tone' => 'warning'],
            ['label' => 'SAR awaiting submission', 'value' => AmlCase::where('status', 'sar_decided')->count(), 'icon' => 'bi-hourglass-split', 'tone' => 'danger', 'hint' => 'Target: within 7 days of decision'],
            ['label' => 'SARs submitted', 'value' => AmlCase::where('status', 'sar_submitted')->count(), 'icon' => 'bi-send-check', 'tone' => 'success'],
        ];
    }

    public function form(): array
    {
        return [
            'Case' => [
                Field::belongsTo('customer_id', Customer::class)->label('Customer')->required(),
                Field::belongsTo('transaction_id', Transaction::class, 'ref')->label('Transaction')->placeholder('Not transaction-driven'),
                Field::enum('type', 'aml_case_type')->required(),
                Field::number('score')->label('Risk score (0 - 100)')->default(50)->required()->rules('integer', 'between:0,100'),
                Field::enum('status', 'aml_case_status')->default('new')->required(),
                Field::belongsTo('analyst_id', User::class)->label('Analyst')->placeholder('Unassigned'),
                Field::datetime('opened_at')->label('Opened at')->default(now()->format('Y-m-d\TH:i'))->required(),
            ],
            'SAR & outcome' => [
                Field::textarea('sar_grounds')->label('Grounds for suspicion'),
                Field::datetime('sar_decision_at')->label('SAR decision at'),
                Field::datetime('sar_submitted_at')->label('SAR submitted at'),
                Field::text('nca_reference')->label('NCA reference')->placeholder('NCA-SAR-7741902'),
                Field::datetime('closed_at')->label('Closed at'),
                Field::textarea('outcome'),
            ],
        ];
    }

    public function summary(Model $record): array
    {
        $factors = collect($record->score_factors ?? [])
            ->map(fn ($f) => e($f['factor'] ?? '').' <span class="text-muted-green">(+'.e($f['weight'] ?? 0).')</span>')
            ->implode('<br>');

        return [
            'Score factors' => new HtmlString($factors ?: '—'),
            'Customer' => $record->customer ? $record->customer->name.' · '.config('oyster.enums.country.'.$record->customer->country, $record->customer->country) : '—',
            'SAR clock' => $record->sar_days_elapsed !== null ? $record->sar_days_elapsed.' day(s) since decision' : '—',
        ];
    }

    public function actions(): array
    {
        $open = fn (AmlCase $c) => ! in_array($c->status, ['closed', 'sar_submitted'], true);

        return [
            Action::make('assign', 'Assign analyst')->icon('bi-person-check')
                ->visible($open)
                ->fields([Field::belongsTo('analyst_id', User::class)->label('Analyst')->required()->col(12)])
                ->handle(fn (AmlCase $c, array $d) => $c->update([
                    'analyst_id' => $d['analyst_id'], 'status' => $c->status === 'new' ? 'under_review' : $c->status,
                ]))->success('Analyst assigned.'),

            Action::make('escalate', 'Escalate to MLRO')->icon('bi-arrow-up-right-circle')->style('warning')
                ->visible(fn (AmlCase $c) => in_array($c->status, ['new', 'under_review'], true))
                ->fields([Field::textarea('note')->label('Escalation note')->required()->rules('min:5')])
                ->handle(fn (AmlCase $c) => $c->update(['status' => 'escalated']))
                ->success('Case escalated to the MLRO.'),

            Action::make('sar-decision', 'Decide SAR')->icon('bi-file-earmark-lock')->style('danger')
                ->visible(fn (AmlCase $c) => in_array($c->status, ['under_review', 'escalated'], true))
                ->description('Records the decision to file a Suspicious Activity Report. The NCA submission clock starts now.')
                ->fields([Field::textarea('grounds')->label('Grounds for suspicion')->required()->rules('min:20')])
                ->handle(fn (AmlCase $c, array $d) => $c->update([
                    'status' => 'sar_decided', 'sar_grounds' => $d['grounds'], 'sar_decision_at' => now(),
                ]))->success('SAR decision recorded.'),

            Action::make('sar-submit', 'Submit SAR to NCA')->icon('bi-send-check')->style('primary')
                ->visible(fn (AmlCase $c) => $c->status === 'sar_decided')
                ->fields([Field::text('nca_reference')->label('NCA reference')->required()->col(12)])
                ->handle(fn (AmlCase $c, array $d) => $c->update([
                    'status' => 'sar_submitted', 'nca_reference' => $d['nca_reference'], 'sar_submitted_at' => now(), 'closed_at' => now(),
                ]))->success('SAR submitted and case closed.'),

            Action::make('dismiss', 'Dismiss')->icon('bi-x-circle')->style('outline-danger')
                ->visible(fn (AmlCase $c) => in_array($c->status, ['new', 'under_review', 'escalated'], true))
                ->fields([Field::textarea('outcome')->label('Outcome / rationale')->required()->rules('min:10')])
                ->handle(fn (AmlCase $c, array $d) => $c->update(['status' => 'closed', 'outcome' => $d['outcome'], 'closed_at' => now()]))
                ->success('Case dismissed and closed.'),
        ];
    }
}
