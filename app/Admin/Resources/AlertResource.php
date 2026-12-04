<?php

namespace App\Admin\Resources;

use App\Admin\Action;
use App\Admin\Column;
use App\Admin\Concerns\CommonFields;
use App\Admin\Field;
use App\Admin\Filter;
use App\Admin\Resource;
use App\Models\Alert;
use App\Models\CcmRule;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class AlertResource extends Resource
{
    use CommonFields;

    public static string $model = Alert::class;

    public static string $slug = 'alerts';

    public static string $label = 'Alerts';

    public static string $singular = 'Alert';

    public static string $icon = 'bi-bell';

    public static string $description = 'Breaches raised by CCM rules and KRIs, with SLA tracking and escalation.';

    public static array $search = ['ref', 'title', 'module', 'detail'];

    public static array $with = ['assignee', 'businessUnit'];

    public static array $defaultSort = ['detected_at', 'desc'];

    public function columns(): array
    {
        return [
            Column::make('ref', 'Alert')->ref()->sortable('id'),
            Column::make('title')->title('module'),
            Column::make('severity')->badge('severity')->sortable(),
            Column::make('status')->badge('alert_status')->sortable(),
            $this->ownerColumn('assignee', 'Assignee'),
            Column::make('current_level_label', 'Escalation')->using(fn ($r) => $r->current_level_label ?? '—'),
            Column::make('due_at', 'Due')->using(fn (Alert $r) => $r->due_at
                ? new HtmlString('<span class="'.($r->is_overdue ? 'text-danger fw-bold' : '').'">'.e($r->due_at->diffForHumans()).'</span>')
                : '—')->sortable(),
            Column::make('detected_at', 'Detected')->datetime()->sortable(),
        ];
    }

    public function filters(): array
    {
        return [
            Filter::options('view', 'View', ['open' => 'All open', 'overdue' => 'Overdue', 'closed' => 'Closed'])
                ->icon('bi-eye')
                ->query(fn (Builder $q, $v) => match ($v) {
                    'open' => $q->open(),
                    'overdue' => $q->overdue(),
                    default => $q->where('status', 'closed'),
                }),
            Filter::enum('status', 'Status', 'alert_status'),
            Filter::enum('severity', 'Severity', 'severity')->icon('bi-exclamation-triangle'),
            Filter::enum('module', 'Module', 'alert_module')->icon('bi-grid'),
            $this->businessUnitFilter(),
        ];
    }

    public function stats(): array
    {
        return [
            ['label' => 'Open alerts', 'value' => Alert::open()->count(), 'icon' => 'bi-bell', 'tone' => 'primary'],
            ['label' => 'Overdue', 'value' => Alert::overdue()->count(), 'icon' => 'bi-alarm', 'tone' => 'danger'],
            ['label' => 'Critical open', 'value' => Alert::open()->where('severity', 'critical')->count(), 'icon' => 'bi-exclamation-octagon', 'tone' => 'warning'],
            ['label' => 'Pending closure', 'value' => Alert::where('status', 'pending_closure')->count(), 'icon' => 'bi-hourglass-split', 'tone' => 'info'],
        ];
    }

    public function form(): array
    {
        return [
            'Alert details' => [
                Field::text('title')->required()->col(12),
                Field::enum('module', 'alert_module')->required(),
                Field::enum('severity', 'severity')->required(),
                Field::enum('source', 'alert_source')->default('manual')->required(),
                Field::belongsTo('ccm_rule_id', CcmRule::class)->label('CCM rule')->placeholder('Not rule-driven'),
                $this->businessUnitField(),
                Field::datetime('detected_at')->label('Detected at')->default(now()->format('Y-m-d\TH:i'))->required(),
                Field::textarea('detail')->placeholder('What was detected and why it matters...'),
            ],
            'Workflow & SLA' => [
                Field::enum('status', 'alert_status')->default('open')->required(),
                Field::belongsTo('assignee_id', User::class)->label('Assignee')->placeholder('Unassigned'),
                Field::datetime('ack_due_at')->label('Acknowledge by'),
                Field::datetime('due_at')->label('Resolve by'),
                Field::enumMany('escalation_path', 'escalation_role')->label('Escalation path')->help('Tick the roles in escalation order.'),
                Field::textarea('remediation_plan')->label('Remediation plan'),
                Field::textarea('closure_evidence')->label('Closure evidence'),
                Field::toggle('false_positive')->label('Mark as false positive')->col(12),
            ],
        ];
    }

    public function summary(Model $record): array
    {
        return [
            'Escalation path' => $record->escalation_path
                ? collect($record->escalation_path)->map(fn ($r, $i) => ($i === $record->escalation_level ? '● ' : '').enum_label('escalation_role', $r))->implode(' → ')
                : '—',
            'Acknowledged' => $record->acknowledged_at?->format('M d, Y H:i') ?? 'Not yet',
            'Overdue' => $record->is_overdue ? 'Yes' : 'No',
        ];
    }

    public function actions(): array
    {
        $open = fn (Alert $a) => $a->status !== 'closed';

        return [
            Action::make('acknowledge', 'Acknowledge')->icon('bi-check2-circle')->style('primary')
                ->visible(fn (Alert $a) => $a->status === 'open')
                ->handle(function (Alert $a) {
                    $a->update(['status' => 'acknowledged', 'acknowledged_at' => now()]);
                })->success('Alert acknowledged.'),

            Action::make('assign', 'Assign')->icon('bi-person-check')
                ->visible($open)
                ->fields([Field::belongsTo('assignee_id', User::class)->label('Assign to')->required()->col(12)])
                ->handle(fn (Alert $a, array $d) => $a->update(['assignee_id' => $d['assignee_id']]))
                ->success('Alert assigned.'),

            Action::make('remediation', 'Remediation plan')->icon('bi-tools')
                ->visible($open)
                ->fields([Field::textarea('plan')->label('Remediation plan')->required()->rules('min:5')])
                ->handle(fn (Alert $a, array $d) => $a->update([
                    'remediation_plan' => $d['plan'], 'status' => 'investigating', 'acknowledged_at' => $a->acknowledged_at ?? now(),
                ]))->success('Remediation plan recorded. Alert is now under investigation.'),

            Action::make('escalate', 'Escalate')->icon('bi-arrow-up-right-circle')->style('warning')
                ->visible(fn (Alert $a) => $open($a) && $a->escalation_level < count($a->escalation_path ?? []) - 1)
                ->fields([Field::textarea('reason')->label('Reason for escalating')->required()->rules('min:3')])
                ->handle(function (Alert $a) {
                    $a->update(['escalation_level' => $a->escalation_level + 1]);

                    return 'Escalated to '.$a->current_level_label.'.';
                }),

            Action::make('request-closure', 'Request closure')->icon('bi-send-check')
                ->visible(fn (Alert $a) => in_array($a->status, ['acknowledged', 'investigating'], true))
                ->fields([Field::textarea('evidence')->label('Closure evidence')->required()->rules('min:10')])
                ->handle(fn (Alert $a, array $d) => $a->update([
                    'status' => 'pending_closure', 'closure_evidence' => $d['evidence'], 'closure_requested_at' => now(),
                ]))->success('Closure requested. Awaiting sign-off.'),

            Action::make('sign-off', 'Sign off & close')->icon('bi-shield-check')->style('secondary')
                ->visible(fn (Alert $a) => $a->status === 'pending_closure')
                ->confirm('Sign off the closure evidence and close this alert?')
                ->handle(function (Alert $a) {
                    if (blank($a->closure_evidence)) {
                        throw new DomainException('Closure evidence is required before sign-off.');
                    }
                    $a->update(['status' => 'closed', 'closed_at' => now()]);
                })->success('Alert closed.'),

            Action::make('reopen', 'Reopen')->icon('bi-arrow-counterclockwise')->style('outline-danger')
                ->visible(fn (Alert $a) => $a->status === 'closed')
                ->confirm('Reopen this alert?')
                ->handle(fn (Alert $a) => $a->update(['status' => 'open', 'closed_at' => null, 'closure_requested_at' => null]))
                ->success('Alert reopened.'),
        ];
    }
}
