<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Concerns\CommonFields;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\AuditEngagement;
use App\Models\AuditFinding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class AuditFindingResource extends Resource
{
    use CommonFields;

    public static string $model = AuditFinding::class;

    public static string $slug = 'audit-findings';

    public static string $label = 'Audit Findings';

    public static string $singular = 'Audit Finding';

    public static string $icon = 'bi-flag';

    public static string $description = 'Findings raised by internal audit with management responses and due dates.';

    public static array $search = ['ref', 'title', 'management_response'];

    public static array $with = ['owner', 'engagement', 'businessUnit'];

    public static array $defaultSort = ['due_at', 'asc'];

    public function columns(): array
    {
        return [
            Column::make('ref', 'Finding')->ref()->sortable(),
            Column::make('title')->title(fn ($f) => $f->engagement?->ref.' · '.$f->engagement?->title)->sortable(),
            Column::make('rating')->badge('finding_rating')->sortable(),
            $this->ownerColumn(),
            $this->businessUnitColumn(),
            Column::make('due_at', 'Due')->using(fn (AuditFinding $f) => new HtmlString(
                '<span class="'.($f->is_overdue ? 'text-danger fw-bold' : '').'">'.e(fmt_date($f->due_at)).'</span>'
            ))->sortable(),
            Column::make('status')->badge('finding_status')->sortable(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::enum('status', 'Status', 'finding_status'),
            Filter::enum('rating', 'Rating', 'finding_rating')->icon('bi-exclamation-triangle'),
            Filter::options('overdue', 'Overdue', ['1' => 'Overdue only'])->icon('bi-alarm')
                ->query(fn (Builder $q) => $q->where('status', 'open')->where('due_at', '<', now())),
        ];
    }

    public function stats(): array
    {
        return [
            ['label' => 'Open findings', 'value' => AuditFinding::where('status', 'open')->count(), 'icon' => 'bi-flag', 'tone' => 'primary'],
            ['label' => 'High rated open', 'value' => AuditFinding::where('status', 'open')->where('rating', 'high')->count(), 'icon' => 'bi-exclamation-octagon', 'tone' => 'danger'],
            ['label' => 'Overdue', 'value' => AuditFinding::where('status', 'open')->where('due_at', '<', now())->count(), 'icon' => 'bi-alarm', 'tone' => 'warning'],
            ['label' => 'Closed', 'value' => AuditFinding::where('status', 'closed')->count(), 'icon' => 'bi-check2-circle', 'tone' => 'success'],
        ];
    }

    public function form(): array
    {
        return [
            'Finding' => [
                Field::belongsTo('audit_engagement_id', AuditEngagement::class, 'title')->label('Engagement')->required()->col(12),
                Field::text('title')->required()->col(12),
                Field::enum('rating', 'finding_rating')->required(),
                $this->ownerField()->required(),
                $this->businessUnitField(),
                Field::date('due_at')->label('Due date'),
                Field::textarea('management_response')->label('Management response'),
            ],
            'Closure' => [
                Field::enum('status', 'finding_status')->default('open')->required(),
                Field::date('closed_at')->label('Closed on'),
                Field::textarea('closure_evidence')->label('Closure evidence'),
            ],
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('close', 'Close finding')->icon('bi-check2-circle')->style('primary')
                ->visible(fn ($f) => $f->status === 'open')
                ->fields([Field::textarea('closure_evidence')->label('Closure evidence')->required()->rules('min:10')])
                ->handle(fn ($f, array $d) => $f->update(['status' => 'closed', 'closed_at' => now(), 'closure_evidence' => $d['closure_evidence']]))
                ->success('Finding closed.'),
            Action::make('reopen', 'Reopen')->icon('bi-arrow-counterclockwise')->style('outline-danger')
                ->visible(fn ($f) => $f->status === 'closed')
                ->confirm('Reopen this finding?')
                ->handle(fn ($f) => $f->update(['status' => 'open', 'closed_at' => null]))
                ->success('Finding reopened.'),
        ];
    }
}
