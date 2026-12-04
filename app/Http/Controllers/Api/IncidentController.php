<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\IncidentDetailResource;
use App\Http\Resources\Api\IncidentResource;
use App\Http\Resources\Api\RemediationActionResource;
use App\Models\Alert;
use App\Models\Incident;
use App\Models\RemediationAction;
use App\Services\AlertService;
use App\Services\Notifier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Incidents and corrective (remediation) actions.
 */
class IncidentController extends ApiController
{
    private const WITH = ['owner', 'reportedBy', 'businessUnit', 'actions', 'closedBy'];

    /** GET /api/incidents */
    public function index(): AnonymousResourceCollection
    {
        $this->authorizeTo('incidents:read');

        return IncidentResource::collection($this->scoped(Incident::with(self::WITH))->latest('reported_at')->get());
    }

    /** GET /api/incidents/{id} */
    public function show(int $id): IncidentDetailResource
    {
        $this->authorizeTo('incidents:read');
        $incident = $this->findOr404(Incident::class, $id, 'Incident');
        $this->assertInScope($incident, 'Incident');

        return new IncidentDetailResource($incident->load(self::WITH));
    }

    /** POST /api/incidents */
    public function store(Request $request): IncidentResource
    {
        $user = $this->authorizeTo('incidents:write');
        $b = $this->body($request);
        $title = $this->text($b['title'] ?? null, 3, 'Title must be at least 3 characters');
        $this->requireFields($b, 'type', 'severity', 'businessUnit', 'occurredAt');

        $incident = Incident::create([
            'title' => $title,
            'description' => $b['description'] ?? null,
            'type' => $this->oneOf($b['type'], 'incident_type', 'incident type'),
            'severity' => $this->oneOf($b['severity'], 'severity', 'severity'),
            'status' => 'open',
            'business_unit_id' => $user->isBuScoped() ? $user->business_unit_id : $this->businessUnitId($b['businessUnit']),
            'reported_by_id' => $user->id,
            'owner_id' => isset($b['ownerId']) ? $this->userExists($b['ownerId'], 'Unknown owner') : null,
            'occurred_at' => $b['occurredAt'],
            'reported_at' => now(),
            'source_alert_id' => isset($b['sourceAlertId']) ? $this->findOr404(Alert::class, $b['sourceAlertId'], 'Alert')->id : null,
            'risk_ids' => [], 'control_ids' => [], 'obligation_ids' => [],
        ]);

        if ($incident->source_alert_id) {
            AlertService::event($incident->sourceAlert, $user, 'incident_raised', "Incident {$incident->ref} raised from this alert");
        }
        if (in_array($incident->severity, ['critical', 'high'], true)) {
            Notifier::role('CRO', ['severity' => $incident->severity, 'title' => strtoupper($incident->severity)." incident logged: {$incident->ref}", 'body' => $incident->title, 'link' => "/incidents?id={$incident->id}"]);
        }
        $this->logAudit('incident.logged', 'incident', $incident->id, ['ref' => $incident->ref, 'severity' => $incident->severity, 'type' => $incident->type]);

        return new IncidentResource($incident->load(self::WITH));
    }

    /**
     * PATCH /api/incidents/{id}
     * Setting notifiable=true derives regulator + deadline from the incident type; notified=true stamps notifiedAt.
     */
    public function update(Request $request, int $id): IncidentResource
    {
        $this->authorizeTo('incidents:write');
        /** @var Incident $incident */
        $incident = $this->findOr404(Incident::class, $id, 'Incident');
        $this->assertInScope($incident, 'Incident');
        $incident->status === 'closed' && $this->fail(409, 'Incident is closed');
        $b = $this->body($request);

        $map = ['title' => 'title', 'description' => 'description', 'type' => 'type', 'severity' => 'severity', 'status' => 'status',
            'ownerId' => 'owner_id', 'occurredAt' => 'occurred_at', 'rcaMethod' => 'rca_method', 'rootCause' => 'root_cause',
            'riskIds' => 'risk_ids', 'controlIds' => 'control_ids', 'obligationIds' => 'obligation_ids'];
        foreach ($map as $in => $column) {
            if (array_key_exists($in, $b)) {
                $incident->{$column} = $b[$in];
            }
        }

        if (($b['notifiable'] ?? null) === true && ! $incident->notifiable) {
            $rule = config("oyster_rules.incident_notification.{$incident->type}");
            $incident->fill([
                'notifiable' => true, 'regulator' => $rule['regulator'],
                'notification_due_at' => $incident->reported_at->copy()->addHours($rule['hours']),
            ]);
            Notifier::role('CCO', ['severity' => 'high', 'title' => "Regulatory notification required: {$incident->ref} → {$rule['regulator']}", 'body' => $rule['basis'], 'link' => "/incidents?id={$incident->id}"]);
        } elseif (($b['notifiable'] ?? null) === false) {
            $incident->fill(['notifiable' => false, 'regulator' => null, 'notification_due_at' => null]);
        }
        if (! empty($b['notified'])) {
            $incident->notified_at = now();
        }
        $incident->save();
        $this->logAudit(! empty($b['notified']) ? 'incident.regulator_notified' : 'incident.updated', 'incident', $incident->id, [
            'ref' => $incident->ref, 'fields' => array_keys($b),
        ]);

        return new IncidentResource($incident->load(self::WITH));
    }

    /** POST /api/incidents/{id}/close {lessonsLearned} — needs root cause, notification and all actions done. */
    public function close(Request $request, int $id): IncidentResource
    {
        $user = $this->authorizeTo('incidents:write');
        $user->isBuScoped() && $this->fail(403, 'Incident closure requires second-line sign-off');
        /** @var Incident $incident */
        $incident = $this->findOr404(Incident::class, $id, 'Incident');
        $lessons = $this->text($this->body($request)['lessonsLearned'] ?? null, 10, 'Record the lessons learned (at least 10 characters)');

        $incident->root_cause || $this->fail(409, 'Record the root cause before closing');
        $incident->notifiable && ! $incident->notified_at && $this->fail(409, "Regulatory notification to {$incident->regulator} is outstanding");
        $open = $incident->actions()->where('status', '!=', 'done')->count();
        $open && $this->fail(409, $open.' corrective '.($open === 1 ? 'action is' : 'actions are').' still open');

        $incident->update(['status' => 'closed', 'lessons_learned' => $lessons, 'closed_at' => now(), 'closed_by_id' => $user->id]);
        $this->logAudit('incident.closed', 'incident', $incident->id, ['ref' => $incident->ref]);

        return new IncidentResource($incident->load(self::WITH));
    }

    /** GET /api/actions */
    public function actions(): AnonymousResourceCollection
    {
        $this->authorizeTo('incidents:read');

        return RemediationActionResource::collection(RemediationAction::with('owner')->orderBy('due_at')->get());
    }

    /** POST /api/actions */
    public function storeAction(Request $request): RemediationActionResource
    {
        $this->authorizeTo('incidents:write');
        $b = $this->body($request);
        $title = $this->text($b['title'] ?? null, 5, 'Title must be at least 5 characters');
        $this->requireFields($b, 'sourceType', 'sourceId', 'ownerId', 'dueAt');

        $action = RemediationAction::create([
            'title' => $title,
            'source_type' => $this->oneOf($b['sourceType'], 'action_source', 'source type'),
            'source_id' => (int) $b['sourceId'],
            'owner_id' => $this->userExists($b['ownerId'], 'Unknown owner'),
            'due_at' => $b['dueAt'],
            'status' => 'open',
        ]);
        Notifier::user($action->owner_id, ['severity' => 'info', 'title' => "Corrective action assigned: {$action->ref}", 'body' => $action->title, 'link' => '/incidents?tab=actions']);
        $this->logAudit('action.created', 'action', $action->id, ['ref' => $action->ref, 'source' => "{$action->source_type}:{$action->source_id}"]);

        return new RemediationActionResource($action->load('owner'));
    }

    /** PATCH /api/actions/{id} {status, evidenceNote} — owner or incidents:write; "done" needs evidence. */
    public function updateAction(Request $request, int $id): RemediationActionResource
    {
        $user = $this->authorizeTo('incidents:read');
        /** @var RemediationAction $action */
        $action = $this->findOr404(RemediationAction::class, $id, 'Action');
        $action->owner_id !== $user->id && ! $user->hasPermission('incidents:write') && $this->fail(403, 'Only the action owner can update it');

        $b = $this->body($request);
        $status = $this->oneOf($b['status'] ?? null, 'action_status', 'status');
        $evidence = trim((string) ($b['evidenceNote'] ?? ''));
        $status === 'done' && mb_strlen($evidence) < 5 && $this->fail(400, 'Closure evidence is required');

        $action->update(array_filter(['status' => $status, 'evidence_note' => $evidence ?: null], fn ($v) => $v !== null));
        $this->logAudit('action.updated', 'action', $action->id, ['ref' => $action->ref, 'status' => $status]);

        return new RemediationActionResource($action->load('owner'));
    }
}
