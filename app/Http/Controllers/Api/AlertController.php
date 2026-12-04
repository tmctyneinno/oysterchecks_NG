<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\AlertDetailResource;
use App\Http\Resources\Api\AlertResource;
use App\Models\Alert;
use App\Models\User;
use App\Services\AlertService;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AlertController extends ApiController
{
    private const WITH = ['ccmRule', 'businessUnit', 'assignee'];

    /** GET /api/alerts?view=open|all|closed&severity= */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizeTo('alerts:read');
        $view = $request->query('view', 'open');

        $query = $this->scoped(Alert::query()->with(self::WITH));
        match ($view) {
            'closed' => $query->where('status', 'closed'),
            'all' => $query->where(fn ($q) => $q->where('status', '!=', 'closed')->orWhere('closed_at', '>=', now()->subDays(30))),
            default => $query->whereIn('status', Alert::OPEN_STATUSES),
        };

        if ($severity = $request->query('severity')) {
            $query->where('severity', $severity);
        }

        return AlertResource::collection($query->latest('detected_at')->get());
    }

    /** GET /api/alerts/{id} */
    public function show(int $id): AlertDetailResource
    {
        $this->authorizeTo('alerts:read');
        $alert = $this->findOr404(Alert::class, $id, 'Alert');
        $this->assertInScope($alert, 'Alert');

        return new AlertDetailResource($alert->load([...self::WITH, 'events', 'closedBy']));
    }

    /** POST /api/alerts — raise a manual alert. */
    public function store(Request $request): AlertResource
    {
        $user = $this->authorizeTo('alerts:act');
        $b = $this->body($request);

        $title = $this->text($b['title'] ?? null, 5, 'Title must be at least 5 characters');
        $this->requireFields($b, 'module', 'severity', 'slaHours');
        $this->oneOf($b['severity'], 'severity', 'severity');
        if (empty($b['escalationPath']) || ! is_array($b['escalationPath'])) {
            $this->fail(400, 'Choose at least one escalation step');
        }
        foreach ($b['escalationPath'] as $step) {
            config("oyster_rules.escalation_steps.$step") ?? $this->fail(400, "Unknown escalation step: $step");
        }

        $alert = AlertService::raise([
            'source' => 'manual',
            'title' => $title,
            'detail' => $b['detail'] ?? null,
            'module' => $b['module'],
            'severity' => $b['severity'],
            'businessUnitId' => $user->isBuScoped() ? $user->business_unit_id : $this->businessUnitId($b['businessUnit'] ?? null),
            'sla' => ['type' => 'minutes', 'minutes' => (int) round(((float) $b['slaHours']) * 60)],
            'escalationPath' => array_values($b['escalationPath']),
        ], $user);

        return new AlertResource($alert->load(self::WITH));
    }

    /** POST /api/alerts/bulk-assign  {ids: [], assigneeId} */
    public function bulkAssign(Request $request): JsonResponse
    {
        $user = $this->authorizeTo('alerts:act');
        $b = $this->body($request);
        $assignee = User::find($b['assigneeId'] ?? null) ?? $this->fail(400, 'Unknown user');

        $alerts = $this->scoped(Alert::query())
            ->whereIn('id', (array) ($b['ids'] ?? []))
            ->where('status', '!=', 'closed')->get();

        foreach ($alerts as $alert) {
            $alert->update(['assignee_id' => $assignee->id]);
            AlertService::event($alert, $user, 'assigned', "Bulk-assigned to {$assignee->name}");
        }

        if ($alerts->isNotEmpty()) {
            Notifier::user($assignee->id, ['severity' => 'info', 'title' => "{$alerts->count()} alerts assigned to you", 'link' => '/alerts']);
        }
        $this->logAudit('alert.bulk_assigned', 'alert', null, ['refs' => $alerts->pluck('ref')->all(), 'assignee' => $assignee->name]);

        return response()->json(['updated' => $alerts->count()]);
    }

    /**
     * POST /api/alerts/{id}/{action}
     * action: acknowledge | assign | note | remediation | escalate | request-closure | sign-off
     */
    public function action(Request $request, int $id, string $action): AlertResource
    {
        $user = $this->authorizeTo($action === 'sign-off' ? 'alerts:close' : 'alerts:act');
        /** @var Alert $alert */
        $alert = $this->findOr404(Alert::class, $id, 'Alert');
        $this->assertInScope($alert, 'Alert');
        if ($alert->status === 'closed') {
            $this->fail(409, 'Alert is already closed');
        }

        $b = $this->body($request);
        $changes = [];
        $note = null;

        switch ($action) {
            case 'acknowledge':
                $alert->acknowledged_at && $this->fail(409, 'Already acknowledged');
                $changes = [
                    'acknowledged_at' => now(),
                    'status' => $alert->status === 'open' ? 'acknowledged' : $alert->status,
                    'assignee_id' => $alert->assignee_id ?? $user->id,
                ];
                $type = 'acknowledged';
                break;

            case 'assign':
                $assignee = User::find($b['assigneeId'] ?? null) ?? $this->fail(400, 'Unknown user');
                $changes = ['assignee_id' => $assignee->id];
                $note = "Assigned to {$assignee->name}";
                Notifier::user($assignee->id, ['severity' => $alert->severity, 'title' => "Alert {$alert->ref} assigned to you", 'body' => $alert->title, 'link' => "/alerts?id={$alert->id}"]);
                $type = 'assigned';
                break;

            case 'note':
                $note = $this->text($b['note'] ?? null, 1, 'Write a note');
                $type = 'note';
                break;

            case 'remediation':
                $note = $this->text($b['plan'] ?? null, 5, 'Describe the remediation plan (at least 5 characters)');
                $changes = ['remediation_plan' => $note, 'status' => 'investigating', 'acknowledged_at' => $alert->acknowledged_at ?? now()];
                $type = 'remediation_plan';
                break;

            case 'escalate':
                $reason = $this->text($b['reason'] ?? null, 3, 'Give a reason for escalating');
                $path = $alert->escalation_path ?? [];
                $level = min($alert->escalation_level + 1, max(count($path) - 1, 0));
                $level === $alert->escalation_level && $this->fail(409, 'Already at the top of the escalation path');
                $target = AlertService::route($path[$level], $alert);
                foreach ($target['userIds'] as $uid) {
                    Notifier::user($uid, ['severity' => $alert->severity, 'title' => "Escalated: {$alert->ref}", 'body' => $alert->title, 'link' => "/alerts?id={$alert->id}"]);
                }
                $changes = ['escalation_level' => $level, 'status' => 'escalated', 'assignee_id' => $target['userIds'][0] ?? $alert->assignee_id];
                $note = "Escalated to {$target['label']}: $reason";
                $type = 'escalated';
                break;

            case 'request-closure':
                $evidence = $this->text($b['evidence'] ?? null, 5, 'Describe the closure evidence (at least 5 characters)');
                $falsePositive = ! empty($b['falsePositive']);
                $changes = [
                    'status' => 'pending_closure', 'closure_evidence' => $evidence, 'false_positive' => $falsePositive,
                    'closure_requested_at' => now(), 'acknowledged_at' => $alert->acknowledged_at ?? now(),
                ];
                $note = ($falsePositive ? 'False positive. ' : '').$evidence;
                Notifier::role('CCO', ['severity' => 'info', 'title' => "Closure sign-off requested: {$alert->ref}", 'body' => $alert->title, 'link' => "/alerts?id={$alert->id}"]);
                $type = 'closure_requested';
                break;

            case 'sign-off':
                $alert->status !== 'pending_closure' && $this->fail(409, 'Closure has not been requested');
                $requester = $alert->events()->where('type', 'closure_requested')->latest('id')->value('actor_id');
                if ($requester === $user->id) {
                    $this->fail(403, 'Four-eyes rule: you requested this closure, so another authorised user must sign it off');
                }
                $approve = ($b['decision'] ?? null) === 'approve';
                $changes = $approve
                    ? ['status' => 'closed', 'closed_at' => now(), 'closed_by_id' => $user->id]
                    : ['status' => 'investigating', 'closure_requested_at' => null];
                $note = $b['note'] ?? null;
                $type = $approve ? 'closed' : 'closure_rejected';
                break;

            default:
                $this->fail(404, 'Unknown action');
        }

        if ($changes) {
            $alert->update($changes);
        }
        AlertService::event($alert, $user, $type, $note);
        $this->logAudit("alert.$type", 'alert', $alert->id, array_filter(['ref' => $alert->ref, 'note' => $note ? mb_substr($note, 0, 200) : null]));

        return new AlertResource($alert->fresh(self::WITH));
    }
}
