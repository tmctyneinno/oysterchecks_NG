<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Concerns\CommonFields;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\RegulatoryReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class RegulatoryReportResource extends Resource
{
    use CommonFields;

    public static string $model = RegulatoryReport::class;

    public static string $slug = 'regulatory-reports';

    public static string $label = 'Regulatory Reports';

    public static string $singular = 'Regulatory Report';

    public static string $icon = 'bi-send';

    public static string $description = 'Regulatory returns calendar: preparation, submission and references.';

    public static array $search = ['name', 'regulator', 'reference'];

    public static array $with = ['owner', 'submittedBy'];

    public static array $defaultSort = ['due_at', 'asc'];

    public function columns(): array
    {
        return [
            Column::make('name', 'Return')->title('frequency')->sortable(),
            Column::make('regulator')->sortable(),
            Column::make('due_at', 'Due')->using(fn (RegulatoryReport $r) => new HtmlString(
                '<span class="'.($r->is_overdue ? 'text-danger fw-bold' : '').'">'.e($r->due_at->format('M d, Y')).'</span>'
                .'<div class="table-user-sub">'.e($r->due_at->diffForHumans()).'</div>'
            ))->sortable(),
            $this->ownerColumn(),
            Column::make('state')->using(fn (RegulatoryReport $r) => $r->is_overdue ? badge('overdue') : badge($r->state, 'report_state')),
            Column::make('reference')->using(fn ($r) => $r->reference ?? '—'),
            Column::make('automated')->boolean(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::enum('state', 'State', 'report_state'),
            Filter::enum('regulator', 'Regulator', 'regulator')->icon('bi-bank'),
            Filter::options('window', 'Due', ['30' => 'Next 30 days', '90' => 'Next 90 days', 'overdue' => 'Overdue'])->icon('bi-calendar')
                ->query(fn (Builder $q, $v) => $v === 'overdue'
                    ? $q->where('state', '!=', 'submitted')->where('due_at', '<', now())
                    : $q->whereBetween('due_at', [now(), now()->addDays((int) $v)])),
        ];
    }

    public function stats(): array
    {
        return [
            ['label' => 'Due in 30 days', 'value' => RegulatoryReport::where('state', '!=', 'submitted')->whereBetween('due_at', [now(), now()->addDays(30)])->count(), 'icon' => 'bi-calendar-event', 'tone' => 'primary'],
            ['label' => 'Overdue', 'value' => RegulatoryReport::where('state', '!=', 'submitted')->where('due_at', '<', now())->count(), 'icon' => 'bi-alarm', 'tone' => 'danger'],
            ['label' => 'Submitted this year', 'value' => RegulatoryReport::where('state', 'submitted')->whereYear('submitted_at', now()->year)->count(), 'icon' => 'bi-send-check', 'tone' => 'success'],
            ['label' => 'Automated', 'value' => RegulatoryReport::where('automated', true)->count(), 'icon' => 'bi-cpu', 'tone' => 'info'],
        ];
    }

    public function form(): array
    {
        return [
            'Return' => [
                Field::text('name')->required()->placeholder('FSA001 Balance Sheet')->col(12),
                Field::enum('regulator', 'regulator')->required(),
                Field::enum('frequency', 'report_frequency')->required(),
                Field::datetime('due_at')->label('Due at')->required(),
                $this->ownerField()->required(),
                Field::toggle('automated')->label('Generated automatically')->col(12),
            ],
            'Submission' => [
                Field::enum('state', 'report_state')->default('upcoming')->required(),
                Field::datetime('prepared_at')->label('Prepared at'),
                Field::datetime('submitted_at')->label('Submitted at'),
                Field::belongsTo('submitted_by_id', User::class)->label('Submitted by'),
                Field::text('reference')->label('Regulator reference')->placeholder('FCA-PSD-88231'),
            ],
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('prepare', 'Mark prepared')->icon('bi-file-earmark-check')
                ->visible(fn ($r) => $r->state === 'upcoming')
                ->handle(fn ($r) => $r->update(['state' => 'prepared', 'prepared_at' => now()]))
                ->success('Return marked as prepared.'),
            Action::make('submit', 'Submit return')->icon('bi-send')->style('primary')
                ->visible(fn ($r) => $r->state !== 'submitted')
                ->fields([
                    Field::text('reference')->label('Regulator reference')->required()->col(12),
                    Field::belongsTo('submitted_by_id', User::class)->label('Submitted by')->required()->col(12),
                ])
                ->handle(fn ($r, array $d) => $r->update([
                    'state' => 'submitted', 'submitted_at' => now(), 'reference' => $d['reference'], 'submitted_by_id' => $d['submitted_by_id'],
                    'prepared_at' => $r->prepared_at ?? now(),
                ]))->success('Return submitted.'),
        ];
    }
}
