<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Concerns\CommonFields;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\RemediationAction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class RemediationActionResource extends Resource
{
    use CommonFields;

    public static string $model = RemediationAction::class;

    public static string $slug = 'actions';

    public static string $label = 'Remediation Actions';

    public static string $singular = 'Action';

    public static string $icon = 'bi-list-check';

    public static string $description = 'Actions raised from incidents, audit findings, risks and alerts, tracked to completion.';

    public static array $search = ['ref', 'title', 'evidence_note'];

    public static array $with = ['owner'];

    public static array $defaultSort = ['due_at', 'asc'];

    public function columns(): array
    {
        return [
            Column::make('ref', 'Action')->ref()->sortable(),
            Column::make('title')->title(fn ($a) => enum_label('action_source', $a->source_type).($a->source_id ? ' #'.$a->source_id : ''))->sortable(),
            $this->ownerColumn(),
            Column::make('due_at', 'Due')->using(fn (RemediationAction $a) => new HtmlString(
                '<span class="'.($a->is_overdue ? 'text-danger fw-bold' : '').'">'.e(fmt_date($a->due_at)).'</span>'
            ))->sortable(),
            Column::make('status')->badge('action_status')->sortable(),
            Column::make('completed_at', 'Completed')->date(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::enum('status', 'Status', 'action_status'),
            Filter::enum('source_type', 'Source', 'action_source')->icon('bi-diagram-2'),
            Filter::options('overdue', 'Overdue', ['1' => 'Overdue only'])->icon('bi-alarm')
                ->query(fn (Builder $q) => $q->where('status', '!=', 'done')->where('due_at', '<', now())),
            $this->ownerFilter(),
        ];
    }

    public function stats(): array
    {
        return [
            ['label' => 'Open actions', 'value' => RemediationAction::where('status', '!=', 'done')->count(), 'icon' => 'bi-list-check', 'tone' => 'primary'],
            ['label' => 'Overdue', 'value' => RemediationAction::where('status', '!=', 'done')->where('due_at', '<', now())->count(), 'icon' => 'bi-alarm', 'tone' => 'danger'],
            ['label' => 'In progress', 'value' => RemediationAction::where('status', 'in_progress')->count(), 'icon' => 'bi-arrow-repeat', 'tone' => 'warning'],
            ['label' => 'Done', 'value' => RemediationAction::where('status', 'done')->count(), 'icon' => 'bi-check2-all', 'tone' => 'success'],
        ];
    }

    public function form(): array
    {
        return [
            'Action' => [
                Field::text('title')->required()->col(12),
                Field::enum('source_type', 'action_source')->label('Raised from')->required(),
                Field::number('source_id')->label('Source record ID')->rules('integer'),
                $this->ownerField()->required(),
                Field::date('due_at')->label('Due date')->required(),
                Field::enum('status', 'action_status')->default('open')->required(),
                Field::textarea('evidence_note')->label('Evidence of completion'),
            ],
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('start', 'Start')->icon('bi-play-circle')
                ->visible(fn ($a) => $a->status === 'open')
                ->handle(fn ($a) => $a->update(['status' => 'in_progress']))->success('Action in progress.'),
            Action::make('complete', 'Complete')->icon('bi-check2-circle')->style('primary')
                ->visible(fn ($a) => $a->status !== 'done')
                ->fields([Field::textarea('evidence_note')->label('Evidence of completion')->required()->rules('min:5')])
                ->handle(fn ($a, array $d) => $a->update(['status' => 'done', 'evidence_note' => $d['evidence_note']]))
                ->success('Action completed.'),
        ];
    }
}
