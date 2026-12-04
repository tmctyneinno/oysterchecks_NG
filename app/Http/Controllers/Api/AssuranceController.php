<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\AssuranceActivityResource;
use App\Http\Resources\Api\AuditEngagementResource;
use App\Http\Resources\Api\AuditFindingResource;
use App\Http\Resources\Api\CsaResource;
use App\Models\AssuranceActivity;
use App\Models\AuditEngagement;
use App\Models\AuditFinding;
use App\Models\Control;
use App\Models\CsaSubmission;
use App\Models\Incident;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Combined assurance (three lines), internal audit and control self-assessment.
 */
class AssuranceController extends ApiController
{
    /** GET /api/assurance → {activities, coverage, lineSummary, csaCompletion, gaps, overAssured} */
    public function assurance(): JsonResponse
    {
        $this->authorizeTo('assurance:read');
        $activities = AssuranceActivity::with(['owner', 'controls'])->orderByDesc('planned_start')->get();
        $controls = Control::with(['businessUnit', 'assuranceActivities'])->orderBy('ref')->get();
        $totalControls = max($controls->count(), 1);

        $coverage = $controls->map(function (Control $c) {
            $lines = $c->assuranceActivities->pluck('line')->unique();
            $count = $c->assuranceActivities->count();

            return [
                'controlId' => $c->id, 'ref' => $c->ref, 'name' => $c->name, 'businessUnit' => $c->businessUnit?->name,
                'effectiveness' => $c->effectiveness,
                'lines' => ['1' => $lines->contains(1), '2' => $lines->contains(2), '3' => $lines->contains(3)],
                'activityCount' => $count,
                'status' => match (true) {
                    $count === 0 => 'gap',
                    $count >= 4 => 'over_assured',
                    $lines->count() >= 2 => 'adequate',
                    default => 'partial',
                },
            ];
        });

        $lineSummary = collect([1, 2, 3])->map(function ($line) use ($activities, $controls, $totalControls) {
            $acts = $activities->where('line', $line);
            $covered = $controls->filter(fn ($c) => $c->assuranceActivities->contains('line', $line))->count();

            return [
                'line' => $line,
                'total' => $acts->count(),
                'complete' => $acts->where('status', 'complete')->count(),
                'inProgress' => $acts->where('status', 'in_progress')->count(),
                'satisfactory' => $acts->where('rating', 'satisfactory')->count(),
                'rated' => $acts->whereNotNull('rating')->count(),
                'coverage' => (int) round($covered / $totalControls * 100),
            ];
        });

        $csaTotal = CsaSubmission::count();

        return response()->json([
            'activities' => AssuranceActivityResource::collection($activities)->resolve(),
            'coverage' => $coverage->values(),
            'lineSummary' => $lineSummary->values(),
            'csaCompletion' => $csaTotal ? (int) round(CsaSubmission::whereNotNull('submitted_at')->count() / $csaTotal * 100) : 0,
            'gaps' => $coverage->where('status', 'gap')->count(),
            'overAssured' => $coverage->where('status', 'over_assured')->count(),
        ]);
    }

    /** POST /api/assurance/activities */
    public function storeActivity(Request $request): AssuranceActivityResource
    {
        $this->authorizeTo('assurance:write');
        $b = $this->body($request);
        $title = $this->text($b['title'] ?? null, 3, 'Title must be at least 3 characters');
        $this->requireFields($b, 'line', 'provider', 'activityType', 'plannedStart', 'plannedEnd', 'ownerId');
        strtotime($b['plannedEnd']) < strtotime($b['plannedStart']) && $this->fail(400, 'End must be after start');

        $activity = AssuranceActivity::create([
            'line' => (int) $b['line'],
            'provider' => $this->oneOf($b['provider'], 'assurance_provider', 'provider'),
            'title' => $title,
            'activity_type' => $this->oneOf($b['activityType'], 'assurance_type', 'activity type'),
            'planned_start' => $b['plannedStart'],
            'planned_end' => $b['plannedEnd'],
            'status' => 'planned',
            'owner_id' => $this->userExists($b['ownerId'], 'Unknown owner'),
        ]);
        $activity->controls()->sync((array) ($b['controlIds'] ?? []));
        $this->logAudit('assurance.planned', 'assurance_activity', $activity->id, ['title' => $activity->title, 'line' => $activity->line]);

        return new AssuranceActivityResource($activity->load(['owner', 'controls']));
    }

    /** PATCH /api/assurance/activities/{id} — completing requires a rating. */
    public function updateActivity(Request $request, int $id): AssuranceActivityResource
    {
        $this->authorizeTo('assurance:write');
        /** @var AssuranceActivity $activity */
        $activity = $this->findOr404(AssuranceActivity::class, $id, 'Activity');
        $b = $this->body($request);
        ($b['status'] ?? null) === 'complete' && empty($b['rating']) && $this->fail(400, 'A completed activity needs a rating');

        $map = ['title' => 'title', 'line' => 'line', 'provider' => 'provider', 'activityType' => 'activity_type',
            'plannedStart' => 'planned_start', 'plannedEnd' => 'planned_end', 'status' => 'status', 'rating' => 'rating', 'ownerId' => 'owner_id'];
        foreach ($map as $in => $column) {
            if (array_key_exists($in, $b)) {
                $activity->{$column} = $b[$in];
            }
        }
        $activity->save();
        if (array_key_exists('controlIds', $b)) {
            $activity->controls()->sync((array) $b['controlIds']);
        }
        $this->logAudit('assurance.updated', 'assurance_activity', $activity->id, $b);

        return new AssuranceActivityResource($activity->load(['owner', 'controls']));
    }

    /** GET /api/audit → {engagements, findings} */
    public function audit(): JsonResponse
    {
        $this->authorizeTo('audit:read');

        return response()->json([
            'engagements' => AuditEngagementResource::collection(
                AuditEngagement::with(['lead', 'businessUnit', 'findings'])->orderByDesc('planned_start')->get()
            )->resolve(),
            'findings' => AuditFindingResource::collection(
                $this->scoped(AuditFinding::with(['owner', 'businessUnit', 'engagement']))->orderBy('due_at')->get()
            )->resolve(),
        ]);
    }

    /** POST /api/audit/engagements */
    public function storeEngagement(Request $request): AuditEngagementResource
    {
        $this->authorizeTo('audit:write');
        $b = $this->body($request);
        $title = $this->text($b['title'] ?? null, 3, 'Title must be at least 3 characters');
        $this->requireFields($b, 'businessUnit', 'leadId', 'plannedStart', 'plannedEnd');
        strtotime($b['plannedEnd']) < strtotime($b['plannedStart']) && $this->fail(400, 'End must be after start');

        $year = date('Y', strtotime($b['plannedStart']));
        $last = AuditEngagement::where('ref', 'like', "IA-$year-%")->orderByDesc('ref')->value('ref');
        $engagement = AuditEngagement::create([
            'ref' => sprintf('IA-%s-%02d', $year, $last ? ((int) substr($last, -2)) + 1 : 1),
            'title' => $title,
            'scope' => $b['scope'] ?? null,
            'business_unit_id' => $this->businessUnitId($b['businessUnit']),
            'lead_id' => $this->userExists($b['leadId'], 'Unknown lead auditor'),
            'status' => 'planned',
            'planned_start' => $b['plannedStart'],
            'planned_end' => $b['plannedEnd'],
        ]);
        $this->logAudit('audit.engagement_planned', 'audit_engagement', $engagement->id, ['ref' => $engagement->ref]);

        return new AuditEngagementResource($engagement->load(['lead', 'businessUnit', 'findings']));
    }

    /** PATCH /api/audit/engagements/{id} — closing requires an overall rating. */
    public function updateEngagement(Request $request, int $id): AuditEngagementResource
    {
        $this->authorizeTo('audit:write');
        /** @var AuditEngagement $engagement */
        $engagement = $this->findOr404(AuditEngagement::class, $id, 'Engagement');
        $b = $this->body($request);
        ($b['status'] ?? null) === 'closed' && empty($b['rating']) && $this->fail(400, 'Closing an engagement requires an overall rating');

        $map = ['title' => 'title', 'scope' => 'scope', 'leadId' => 'lead_id', 'status' => 'status',
            'plannedStart' => 'planned_start', 'plannedEnd' => 'planned_end', 'rating' => 'rating'];
        foreach ($map as $in => $column) {
            if (array_key_exists($in, $b)) {
                $engagement->{$column} = $b[$in];
            }
        }
        if (array_key_exists('businessUnit', $b)) {
            $engagement->business_unit_id = $this->businessUnitId($b['businessUnit']);
        }
        $engagement->save();
        $this->logAudit('audit.engagement_updated', 'audit_engagement', $engagement->id, ['ref' => $engagement->ref] + $b);

        return new AuditEngagementResource($engagement->load(['lead', 'businessUnit', 'findings']));
    }

    /** POST /api/audit/findings  (raiseIncident: true also logs an incident) */
    public function storeFinding(Request $request): AuditFindingResource
    {
        $user = $this->authorizeTo('audit:write');
        $b = $this->body($request);
        $title = $this->text($b['title'] ?? null, 5, 'Title must be at least 5 characters');
        $this->requireFields($b, 'engagementId', 'rating', 'ownerId', 'dueAt');
        /** @var AuditEngagement $engagement */
        $engagement = $this->findOr404(AuditEngagement::class, $b['engagementId'], 'Engagement');

        $finding = AuditFinding::create([
            'audit_engagement_id' => $engagement->id,
            'title' => $title,
            'rating' => $this->oneOf($b['rating'], 'finding_rating', 'rating'),
            'owner_id' => $this->userExists($b['ownerId'], 'Unknown owner'),
            'business_unit_id' => $engagement->business_unit_id,
            'due_at' => $b['dueAt'],
            'status' => 'open',
        ]);
        Notifier::user($finding->owner_id, [
            'severity' => $finding->rating === 'high' ? 'high' : 'info', 'title' => "Audit finding {$finding->ref} assigned",
            'body' => $finding->title, 'link' => '/audit',
        ]);

        if (! empty($b['raiseIncident'])) {
            Incident::create([
                'title' => $finding->title, 'type' => 'regulatory', 'severity' => $finding->rating === 'high' ? 'high' : $finding->rating,
                'status' => 'open', 'business_unit_id' => $engagement->business_unit_id, 'reported_by_id' => $user->id,
                'owner_id' => $finding->owner_id, 'occurred_at' => now(), 'reported_at' => now(),
                'description' => "Raised from audit finding {$finding->ref} ({$engagement->ref}).",
            ]);
        }
        $this->logAudit('audit.finding_raised', 'audit_finding', $finding->id, ['ref' => $finding->ref, 'rating' => $finding->rating]);

        return new AuditFindingResource($finding->load(['owner', 'businessUnit', 'engagement']));
    }

    /**
     * PATCH /api/audit/findings/{id}
     * {managementResponse} owner or audit; {dueAt} and {close: {evidence}} Internal Audit only.
     */
    public function updateFinding(Request $request, int $id): AuditFindingResource
    {
        $user = $this->authorizeTo('audit:read');
        /** @var AuditFinding $finding */
        $finding = $this->findOr404(AuditFinding::class, $id, 'Finding');
        $b = $this->body($request);
        $isAudit = $user->hasPermission('audit:write');

        ! $isAudit && $finding->owner_id !== $user->id && $this->fail(403, 'Only the finding owner or Internal Audit can update this finding');
        ! empty($b['dueAt']) && ! $isAudit && $this->fail(403, 'Only Internal Audit can change agreed due dates');
        ! empty($b['close']) && ! $isAudit && $this->fail(403, 'Closure is validated by Internal Audit');

        if (! empty($b['managementResponse'])) {
            $finding->management_response = $this->text($b['managementResponse'], 5, 'Response must be at least 5 characters');
        }
        if (! empty($b['dueAt'])) {
            $finding->due_at = $b['dueAt'];
        }
        if (! empty($b['close'])) {
            $finding->closure_evidence = $this->text($b['close']['evidence'] ?? null, 10, 'Describe the closure evidence (at least 10 characters)');
            $finding->status = 'closed';
            $finding->closed_at = now();
        }
        $finding->save();
        $this->logAudit(! empty($b['close']) ? 'audit.finding_closed' : 'audit.finding_updated', 'audit_finding', $finding->id, [
            'ref' => $finding->ref, 'dueChanged' => ! empty($b['dueAt']),
        ]);

        return new AuditFindingResource($finding->load(['owner', 'businessUnit', 'engagement']));
    }

    /** GET /api/csa */
    public function csa(): AnonymousResourceCollection
    {
        $this->authorizeTo('csa:read');

        return CsaResource::collection(
            $this->scoped(CsaSubmission::with(['control', 'businessUnit', 'submittedBy']))->orderByDesc('due_at')->get()
        );
    }

    /** POST /api/csa/{id}/submit  {result, comment} — a comment is required unless "effective". */
    public function submitCsa(Request $request, int $id): CsaResource
    {
        $user = $this->authorizeTo('csa:submit');
        /** @var CsaSubmission $csa */
        $csa = $this->findOr404(CsaSubmission::class, $id, 'Assessment');
        $this->assertInScope($csa, 'Assessment');
        $csa->submitted_at && $this->fail(409, 'Already submitted');

        $b = $this->body($request);
        $result = $this->oneOf($b['result'] ?? null, 'csa_result', 'result');
        $comment = trim((string) ($b['comment'] ?? ''));
        $result !== 'effective' && mb_strlen($comment) < 10 && $this->fail(400, 'Explain why the control is not fully effective');

        $csa->update(['result' => $result, 'comment' => $comment ?: null, 'submitted_at' => now(), 'submitted_by_id' => $user->id]);
        $this->logAudit('csa.submitted', 'csa', $csa->id, ['result' => $result, 'period' => $csa->period]);

        return new CsaResource($csa->load(['control', 'businessUnit', 'submittedBy']));
    }
}
