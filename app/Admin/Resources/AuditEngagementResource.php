<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Concerns\CommonFields;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\AuditEngagement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AuditEngagementResource extends Resource
{
    use CommonFields;

    public static string $model = AuditEngagement::class;

    public static string $slug = 'audit-engagements';

    public static string $label = 'Audit Engagements';

    public static string $singular = 'Audit Engagement';

    public static string $icon = 'bi-search';

    public static string $description = 'Internal audit plan: planning, fieldwork, reporting and closure.';

    public static array $search = ['ref', 'title', 'scope'];

    public static array $with = ['lead', 'businessUnit'];

    public static array $defaultSort = ['planned_start', 'desc'];

    private const FLOW = ['planned' => 'fieldwork', 'fieldwork' => 'reporting', 'reporting' => 'closed'];

    public function newQuery(): Builder
    {
        return parent::newQuery()->withCount(['findings', 'findings as open_findings_count' => fn ($q) => $q->where('status', 'open')]);
    }

    public function columns(): array
    {
        return [
            Column::make('ref', 'Engagement')->ref()->sortable(),
            Column::make('title')->title(fn ($e) => str($e->scope)->limit(60))->sortable(),
            $this->businessUnitColumn(),
            $this->ownerColumn('lead', 'Lead auditor'),
            Column::make('status')->badge('engagement_status')->sortable(),
            Column::make('planned_start', 'Start')->date()->sortable(),
            Column::make('findings_count', 'Findings')->using(fn ($e) => "{$e->open_findings_count} open / {$e->findings_count}"),
            Column::make('rating')->badge('assurance_rating'),
        ];
    }

    public function filters(): array
    {
        return [Filter::enum('status', 'Status', 'engagement_status'), $this->businessUnitFilter()];
    }

    public function form(): array
    {
        return [
            'Engagement' => [
                Field::text('title')->required()->col(12),
                $this->businessUnitField(),
                $this->ownerField('lead_id', 'Lead auditor')->required(),
                Field::textarea('scope'),
            ],
            'Plan & outcome' => [
                Field::date('planned_start')->label('Planned start'),
                Field::date('planned_end')->label('Planned end')->rules('nullable', 'after_or_equal:planned_start'),
                Field::enum('status', 'engagement_status')->default('planned')->required(),
                Field::enum('rating', 'assurance_rating')->label('Overall rating')->placeholder('Not rated'),
            ],
        ];
    }

    public function related(Model $record): array
    {
        return [['title' => 'Findings', 'resource' => AuditFindingResource::class, 'query' => $record->findings(), 'create' => ['audit_engagement_id' => $record->id]]];
    }

    public function actions(): array
    {
        return [
            Action::make('advance', 'Advance stage')->icon('bi-skip-forward-circle')->style('primary')
                ->visible(fn (AuditEngagement $e) => isset(self::FLOW[$e->status]))
                ->handle(function (AuditEngagement $e) {
                    $e->update(['status' => self::FLOW[$e->status]]);

                    return 'Engagement moved to '.enum_label('engagement_status', $e->status).'.';
                }),
        ];
    }
}
