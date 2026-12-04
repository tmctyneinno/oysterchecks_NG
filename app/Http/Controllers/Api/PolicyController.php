<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\PolicyResource;
use App\Models\Policy;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Governance policies: draft → in_review → approved → (new version | retired),
 * plus staff acknowledgement (attestation).
 */
class PolicyController extends ApiController
{
    private function query()
    {
        return Policy::query()->with(['owner', 'approvedBy'])->withCount('acknowledgedBy');
    }

    /** GET /api/policies */
    public function index(): AnonymousResourceCollection
    {
        $this->authorizeTo('governance:read');

        return PolicyResource::collection($this->query()->orderBy('ref')->get());
    }

    /** GET /api/policies/{id}/history */
    public function history(int $id): JsonResponse
    {
        $this->authorizeTo('governance:read');
        /** @var Policy $policy */
        $policy = $this->findOr404(Policy::class, $id, 'Policy');

        return response()->json($policy->history->map(fn ($h) => [
            'id' => $h->id, 'policyId' => $h->policy_id, 'version' => $h->version, 'status' => $h->status, 'note' => $h->note,
            'actorId' => $h->actor_id, 'at' => iso($h->created_at), 'actorName' => $h->actor_name,
        ])->values());
    }

    /** POST /api/policies — creates a draft. */
    public function store(Request $request): JsonResponse
    {
        $user = $this->authorizeTo('governance:write');
        $b = $this->validated($this->body($request));

        $policy = Policy::create($b + [
            'version' => 1,
            'status' => 'draft',
            'ack_count' => 0,
            'ack_target' => User::where('active', true)->count(),
        ]);
        $this->recordHistory($policy, $user, 'draft', 'Draft created');
        $this->logAudit('policy.created', 'policy', $policy->id, ['ref' => $policy->ref]);

        return (new PolicyResource($this->query()->find($policy->id)))->response()->setStatusCode(201);
    }

    /** PATCH /api/policies/{id} — drafts only. */
    public function update(Request $request, int $id): PolicyResource
    {
        $this->authorizeTo('governance:write');
        /** @var Policy $policy */
        $policy = $this->findOr404(Policy::class, $id, 'Policy');
        $policy->status !== 'draft' && $this->fail(409, 'Only draft policies can be edited. Start a new version first.');

        $current = (new PolicyResource($policy))->resolve(request());
        $policy->update($this->validated(array_merge($current, $this->body($request))));
        $this->logAudit('policy.updated', 'policy', $policy->id, ['ref' => $policy->ref]);

        return new PolicyResource($this->query()->find($policy->id));
    }

    /**
     * POST /api/policies/{id}/{action}
     * action: submit | approve | reject {note} | new-version {note} | retire {note} | acknowledge
     */
    public function action(Request $request, int $id, string $action): PolicyResource
    {
        $permission = match ($action) {
            'acknowledge' => 'governance:read',
            'approve', 'reject' => 'policy:approve',
            default => 'governance:write',
        };
        $user = $this->authorizeTo($permission);
        /** @var Policy $policy */
        $policy = $this->findOr404(Policy::class, $id, 'Policy');
        $note = $this->body($request)['note'] ?? null;

        if (in_array($action, ['reject', 'new-version', 'retire'], true)) {
            $note = $this->text($note, 3, 'Add a note (at least 3 characters)');
        }

        $transition = function (array $from, string $to, array $extra = []) use ($policy, $user, $action, $note) {
            in_array($policy->status, $from, true)
                || $this->fail(409, "Cannot $action a policy that is ".str_replace('_', ' ', $policy->status));
            $policy->update(['status' => $to] + $extra);
            $this->recordHistory($policy, $user, $to, $note);
        };

        switch ($action) {
            case 'submit':
                $transition(['draft'], 'in_review');
                Notifier::role('CCO', ['severity' => 'info', 'title' => "Policy ready for approval: {$policy->ref}", 'body' => $policy->title, 'link' => "/governance?id={$policy->id}"]);
                break;
            case 'approve':
                $policy->owner_id === $user->id && $this->fail(403, 'Policy owners cannot approve their own policy');
                $transition(['in_review'], 'approved', ['approved_by_id' => $user->id, 'approved_at' => now()]);
                break;
            case 'reject':
                $transition(['in_review'], 'draft');
                Notifier::user($policy->owner_id, ['severity' => 'info', 'title' => "Policy returned: {$policy->ref}", 'body' => $note, 'link' => "/governance?id={$policy->id}"]);
                break;
            case 'new-version':
                $transition(['approved'], 'draft', ['version' => $policy->version + 1, 'approved_by_id' => null, 'approved_at' => null]);
                break;
            case 'retire':
                $transition(['approved', 'draft'], 'retired');
                break;
            case 'acknowledge':
                $policy->status !== 'approved' && $this->fail(409, 'Only approved policies can be acknowledged');
                $policy->acknowledgedBy()->syncWithoutDetaching([$user->id => ['acknowledged_at' => now()]]);
                break;
            default:
                $this->fail(404, 'Unknown action');
        }

        $this->logAudit('policy.'.$action, 'policy', $policy->id, array_filter(['ref' => $policy->ref, 'note' => $note]));

        return new PolicyResource($this->query()->find($policy->id));
    }

    private function validated(array $b): array
    {
        $title = $this->text($b['title'] ?? null, 3, 'Title must be at least 3 characters');
        $this->requireFields($b, 'ownerId', 'jurisdiction', 'reviewDate');

        return [
            'title' => $title,
            'summary' => $b['summary'] ?? null,
            'owner_id' => $this->userExists($b['ownerId'], 'Unknown owner'),
            'jurisdiction' => $b['jurisdiction'],
            'frameworks' => array_values((array) ($b['frameworks'] ?? [])),
            'review_date' => $b['reviewDate'],
            'risk_ids' => array_values((array) ($b['riskIds'] ?? [])),
            'control_ids' => array_values((array) ($b['controlIds'] ?? [])),
            'obligation_ids' => array_values((array) ($b['obligationIds'] ?? [])),
        ];
    }

    private function recordHistory(Policy $policy, User $user, string $status, ?string $note): void
    {
        $policy->history()->create([
            'version' => $policy->version, 'status' => $status, 'note' => $note,
            'actor_id' => $user->id, 'actor_name' => $user->name,
        ]);
    }
}
