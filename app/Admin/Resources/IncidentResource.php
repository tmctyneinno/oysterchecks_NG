<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Concerns\CommonFields;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\Incident;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class IncidentResource extends Resource
{
    use CommonFields;

    public static string $model = Incident::class;

    public static string $slug = 'incidents';

    public static string $label = 'Incidents';

    public static string $singular = 'Incident';

    public static string $icon = 'bi-exclamation-octagon';

    public static string $description = 'Operational, cyber, data and financial crime incidents with root cause and regulatory notification.';

    public static array $search = ['ref', 'title', 'description', 'root_cause'];

    public static array $with = ['owner', 'businessUnit'];

    public static array $defaultSort = ['reported_at', 'desc'];

    private const FLOW = ['open' => 'investigating', 'investigating' => 'remediating'];

    public function columns(): array
    {
        return [
            Column::make('ref', 'Incident')->ref()->sortable(),
            Column::make('title')->title(fn ($i) => enum_label('incident_type', $i->type))->sortable(),
            Column::make('severity')->badge('severity')->sortable(),
            Column::make('status')->badge('incident_status')->sortable(),
            $this->businessUnitColumn(),
            $this->ownerColumn(),
            Column::make('notifiable', 'Notifiable')->using(fn (Incident $i) => match (true) {
                ! $i->notifiable => new HtmlString('<span class="text-muted-green">No</span>'),
                (bool) $i->notified_at => badge('done', null, 'Notified '.$i->regulator),
                $i->notification_overdue => badge('overdue', null, 'Overdue · '.$i->regulator),
                default => badge('pending', null, 'Due '.fmt_date($i->notification_due_at, 'M d')),
            }),
            Column::make('reported_at', 'Reported')->relative()->sortable(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::enum('status', 'Status', 'incident_status'),
            Filter::enum('severity', 'Severity', 'severity')->icon('bi-exclamation-triangle'),
            Filter::enum('type', 'Type', 'incident_type')->icon('bi-tag'),
            Filter::options('notifiable', 'Notifiable', ['1' => 'Regulator-notifiable'])->icon('bi-megaphone'),
            $this->businessUnitFilter(),
        ];
    }

    public function stats(): array
    {
        return [
            ['label' => 'Open incidents', 'value' => Incident::where('status', '!=', 'closed')->count(), 'icon' => 'bi-exclamation-octagon', 'tone' => 'primary'],
            ['label' => 'Critical / high open', 'value' => Incident::where('status', '!=', 'closed')->whereIn('severity', ['critical', 'high'])->count(), 'icon' => 'bi-fire', 'tone' => 'danger'],
            ['label' => 'Notifications due', 'value' => Incident::where('notifiable', true)->whereNull('notified_at')->count(), 'icon' => 'bi-megaphone', 'tone' => 'warning'],
            ['label' => 'Closed (90 days)', 'value' => Incident::where('status', 'closed')->where('closed_at', '>=', now()->subDays(90))->count(), 'icon' => 'bi-check2-circle', 'tone' => 'success'],
        ];
    }

    public function form(): array
    {
        return [
            'Incident' => [
                Field::text('title')->required()->col(12),
                Field::enum('type', 'incident_type')->required(),
                Field::enum('severity', 'severity')->required(),
                $this->businessUnitField(),
                $this->ownerField()->required(),
                Field::belongsTo('reported_by_id', User::class)->label('Reported by'),
                Field::enum('status', 'incident_status')->default('open')->required(),
                Field::datetime('occurred_at')->label('Occurred at'),
                Field::datetime('reported_at')->label('Reported at')->default(now()->format('Y-m-d\TH:i')),
                Field::textarea('description'),
            ],
            'Regulatory notification' => [
                Field::toggle('notifiable')->label('Notifiable to a regulator')->col(12),
                Field::enum('regulator', 'regulator')->col(4),
                Field::datetime('notification_due_at')->label('Notify by')->col(4),
                Field::datetime('notified_at')->label('Notified at')->col(4),
            ],
            'Root cause & lessons learned' => [
                Field::enum('rca_method', 'rca_method')->label('RCA method'),
                Field::datetime('closed_at')->label('Closed at'),
                Field::textarea('root_cause')->label('Root cause'),
                Field::textarea('lessons_learned')->label('Lessons learned'),
            ],
        ];
    }

    public function related(Model $record): array
    {
        return [['title' => 'Remediation actions', 'resource' => RemediationActionResource::class, 'query' => $record->actions(), 'create' => ['source_type' => 'incident', 'source_id' => $record->id]]];
    }

    public function actions(): array
    {
        return [
            Action::make('advance', 'Advance status')->icon('bi-skip-forward-circle')->style('primary')
                ->visible(fn (Incident $i) => isset(self::FLOW[$i->status]))
                ->handle(function (Incident $i) {
                    $i->update(['status' => self::FLOW[$i->status]]);

                    return 'Incident is now '.enum_label('incident_status', $i->status).'.';
                }),

            Action::make('notify', 'Mark regulator notified')->icon('bi-megaphone')->style('warning')
                ->visible(fn (Incident $i) => $i->notifiable && ! $i->notified_at)
                ->confirm('Confirm the regulator has been notified?')
                ->handle(fn (Incident $i) => $i->update(['notified_at' => now()]))
                ->success('Regulatory notification recorded.'),

            Action::make('close', 'Close incident')->icon('bi-check2-circle')->style('secondary')
                ->visible(fn (Incident $i) => $i->status !== 'closed')
                ->fields([
                    Field::enum('rca_method', 'rca_method')->label('RCA method')->required()->col(12),
                    Field::textarea('root_cause')->label('Root cause')->required()->rules('min:5'),
                    Field::textarea('lessons_learned')->label('Lessons learned')->required()->rules('min:5'),
                ])
                ->handle(function (Incident $i, array $d) {
                    if ($i->notifiable && ! $i->notified_at) {
                        throw new DomainException('Record the regulatory notification before closing this incident.');
                    }
                    if ($i->actions()->where('status', '!=', 'done')->exists()) {
                        throw new DomainException('All remediation actions must be done before closure.');
                    }
                    $i->update($d + ['status' => 'closed', 'closed_at' => now()]);
                })->success('Incident closed.'),
        ];
    }
}
