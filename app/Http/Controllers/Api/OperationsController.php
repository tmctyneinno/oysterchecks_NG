<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\AccessAccountResource;
use App\Http\Resources\Api\EsgMetricResource;
use App\Http\Resources\Api\IntegrationResource;
use App\Http\Resources\Api\ProgrammePhaseResource;
use App\Http\Resources\Api\VettingResource;
use App\Models\AccessAccount;
use App\Models\Employee;
use App\Models\EsgMetric;
use App\Models\Integration;
use App\Models\ProgrammePhase;
use App\Models\ProgrammeTask;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * ESG, workforce vetting, access reviews, implementation programme and integrations.
 */
class OperationsController extends ApiController
{
    /** GET /api/esg */
    public function esg(): AnonymousResourceCollection
    {
        $this->authorizeTo('esg:read');

        return EsgMetricResource::collection(EsgMetric::with('owner')->orderBy('pillar')->orderBy('id')->get());
    }

    /** PATCH /api/esg/{id} {value, evidenceNote} — status recalculated against target. */
    public function updateEsg(Request $request, int $id): EsgMetricResource
    {
        $this->authorizeTo('esg:write');
        /** @var EsgMetric $metric */
        $metric = $this->findOr404(EsgMetric::class, $id, 'Metric');
        $b = $this->body($request);
        $evidence = $this->text($b['evidenceNote'] ?? null, 5, 'Cite the evidence source for this figure');
        $from = $metric->value;

        $metric->update(['value' => isset($b['value']) ? (float) $b['value'] : null, 'evidence_note' => $evidence]);
        $this->logAudit('esg.metric_updated', 'esg_metric', $metric->id, ['name' => $metric->name, 'from' => $from, 'to' => $metric->value, 'status' => $metric->status]);

        return new EsgMetricResource($metric->load('owner'));
    }

    /** GET /api/vetting */
    public function vetting(): AnonymousResourceCollection
    {
        $this->authorizeTo('hr:read');

        return VettingResource::collection($this->scoped(Employee::with('businessUnit'))->orderBy('start_date')->get());
    }

    /** PATCH /api/vetting/{id} {vettingStatus?, startDate?, terminated?} */
    public function updateVetting(Request $request, int $id): VettingResource
    {
        $this->authorizeTo('hr:write');
        /** @var Employee $employee */
        $employee = $this->findOr404(Employee::class, $id, 'Employee');
        $b = $this->body($request);
        $from = $employee->vetting_status;

        if (isset($b['vettingStatus'])) {
            $employee->vetting_status = $this->oneOf($b['vettingStatus'], 'vetting_status', 'vetting status');
        }
        if (! empty($b['startDate'])) {
            $employee->start_date = $b['startDate'];
        }
        if (! empty($b['terminated'])) {
            $employee->terminated_at = now();
        }
        $employee->save();

        if (($b['vettingStatus'] ?? null) === 'failed') {
            Notifier::role('CISO', ['severity' => 'high', 'title' => "Vetting failed: {$employee->ref}", 'body' => 'Ensure no system access is provisioned.', 'link' => '/vetting']);
        }
        $this->logAudit('employee.vetting_updated', 'employee', $employee->id, ['ref' => $employee->ref, 'from' => $from, 'to' => $employee->vetting_status]);

        return new VettingResource($employee->load('businessUnit'));
    }

    /** GET /api/security/access */
    public function access(): AnonymousResourceCollection
    {
        $this->authorizeTo('security:read');

        return AccessAccountResource::collection(AccessAccount::with('reviewedBy')->orderBy('id')->get());
    }

    /** POST /api/security/access/{id}/review {decision: retain|revoke, note} */
    public function reviewAccess(Request $request, int $id): AccessAccountResource
    {
        $user = $this->authorizeTo('security:write');
        /** @var AccessAccount $account */
        $account = $this->findOr404(AccessAccount::class, $id, 'Account');
        $b = $this->body($request);
        $decision = $this->oneOf($b['decision'] ?? null, 'access_decision', 'decision');
        $note = $this->text($b['note'] ?? null, 5, 'Add a review note (at least 5 characters)');

        $account->update([
            'last_reviewed_at' => now(), 'reviewed_by_id' => $user->id, 'review_note' => $note,
            ...($decision === 'revoke' ? ['privileged' => false, 'groups' => []] : []),
        ]);
        $this->logAudit("access.$decision", 'access_account', $account->id, ['account' => $account->account, 'system' => $account->system, 'note' => $note]);

        return new AccessAccountResource($account->load('reviewedBy'));
    }

    /** GET /api/programme */
    public function programme(): AnonymousResourceCollection
    {
        $this->authorizeTo('programme:read');

        return ProgrammePhaseResource::collection(ProgrammePhase::with('tasks')->orderBy('sequence')->get());
    }

    /** PATCH /api/programme/tasks/{id} {done} */
    public function updateTask(Request $request, int $id): JsonResponse
    {
        $this->authorizeTo('programme:write');
        /** @var ProgrammeTask $task */
        $task = $this->findOr404(ProgrammeTask::class, $id, 'Task');
        $phase = $task->phase;
        $phase->status === 'complete' && $this->fail(409, 'Phase already signed off');

        $done = (bool) ($this->body($request)['done'] ?? false);
        $task->update(['done' => $done]);
        if ($done && $phase->status === 'not_started') {
            $phase->update(['status' => 'in_progress']);
        }
        $this->logAudit('programme.task_updated', 'programme_task', $task->id, ['title' => $task->title, 'done' => $done]);

        return response()->json(ProgrammePhaseResource::task($task->fresh()));
    }

    /** POST /api/programme/phases/{id}/signoff — previous phase signed off and no open tasks. */
    public function signOff(int $id): ProgrammePhaseResource
    {
        $user = $this->authorizeTo('programme:write');
        /** @var ProgrammePhase $phase */
        $phase = $this->findOr404(ProgrammePhase::class, $id, 'Phase');
        $phase->status === 'complete' && $this->fail(409, 'Already signed off');

        $previous = ProgrammePhase::where('sequence', '<', $phase->sequence)->orderByDesc('sequence')->first();
        $previous && $previous->status !== 'complete' && $this->fail(409, "Phase {$previous->id} ({$previous->name}) must be signed off first");
        $open = $phase->tasks()->where('done', false)->count();
        $open && $this->fail(409, $open.' '.($open === 1 ? 'task' : 'tasks').' outstanding');

        $phase->update(['status' => 'complete', 'signed_off_at' => now(), 'signed_off_by' => $user->name]);
        $this->logAudit('programme.phase_signed_off', 'programme_phase', $phase->id, ['name' => $phase->name, 'gate' => $phase->gate]);

        return new ProgrammePhaseResource($phase->load('tasks'));
    }

    /** GET /api/integrations → {demoSimulator, integrations} */
    public function integrations(): JsonResponse
    {
        $this->authorizeTo('integrations:read');

        return response()->json([
            'demoSimulator' => Integration::where('status', 'simulated')->exists(),
            'integrations' => IntegrationResource::collection(Integration::orderBy('name')->get())->resolve(),
        ]);
    }

    /** POST /api/integrations/{key}/sync */
    public function sync(string $key): IntegrationResource
    {
        $this->authorizeTo('integrations:manage');
        $integration = Integration::where('key', $key)->first() ?? $this->fail(404, 'Integration not found');
        $integration->status === 'disconnected'
            && $this->fail(409, "{$integration->name} is disconnected. Check credentials in the connector configuration");

        $integration->update(['last_sync_at' => now()]);
        $this->logAudit('integration.sync_requested', 'integration', $key, ['name' => $integration->name]);

        return new IntegrationResource($integration);
    }
}
