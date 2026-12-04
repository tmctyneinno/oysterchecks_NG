<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\ObligationResource;
use App\Http\Resources\Api\RegulatoryReportResource;
use App\Models\Obligation;
use App\Models\RegulatoryReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Regulatory obligations register and the regulatory returns calendar.
 */
class ComplianceController extends ApiController
{
    private const WITH = ['owner', 'businessUnit', 'controls'];

    /** GET /api/obligations */
    public function obligations(): AnonymousResourceCollection
    {
        $this->authorizeTo('compliance:read');

        return ObligationResource::collection($this->scoped(Obligation::query()->with(self::WITH))->orderBy('ref')->get());
    }

    /** POST /api/obligations */
    public function storeObligation(Request $request): ObligationResource
    {
        $this->authorizeTo('compliance:write');
        $b = $this->body($request);
        $title = $this->text($b['title'] ?? null, 3, 'Title must be at least 3 characters');
        $this->requireFields($b, 'sourceType', 'framework', 'jurisdiction', 'ownerId', 'status');
        $this->oneOf($b['sourceType'], 'obligation_source', 'source type');
        $this->oneOf($b['status'], 'obligation_status', 'status');

        $obligation = Obligation::create([
            'title' => $title,
            'description' => $b['description'] ?? null,
            'source_type' => $b['sourceType'],
            'framework' => $b['framework'],
            'regulator' => $b['regulator'] ?? null,
            'jurisdiction' => $b['jurisdiction'],
            'business_unit_id' => $this->businessUnitId($b['businessUnit'] ?? null),
            'owner_id' => $this->userExists($b['ownerId'], 'Unknown owner'),
            'status' => $b['status'],
            'last_assessed_at' => $b['status'] === 'not_assessed' ? null : now(),
            'next_review_at' => $b['nextReviewAt'] ?? null,
            'policy_ids' => [],
        ]);
        $obligation->controls()->sync((array) ($b['controlIds'] ?? []));
        $this->logAudit('obligation.created', 'obligation', $obligation->id, ['ref' => $obligation->ref, 'framework' => $obligation->framework]);

        return new ObligationResource($obligation->load(self::WITH));
    }

    /** PATCH /api/obligations/{id} — changing status stamps lastAssessedAt. */
    public function updateObligation(Request $request, int $id): ObligationResource
    {
        $this->authorizeTo('compliance:write');
        /** @var Obligation $obligation */
        $obligation = $this->findOr404(Obligation::class, $id, 'Obligation');
        $b = $this->body($request);

        $map = ['title' => 'title', 'description' => 'description', 'sourceType' => 'source_type', 'framework' => 'framework',
            'regulator' => 'regulator', 'jurisdiction' => 'jurisdiction', 'ownerId' => 'owner_id', 'nextReviewAt' => 'next_review_at',
            'policyIds' => 'policy_ids'];
        foreach ($map as $in => $column) {
            if (array_key_exists($in, $b)) {
                $obligation->{$column} = $b[$in];
            }
        }
        if (isset($b['status']) && $b['status'] !== $obligation->status) {
            $obligation->status = $this->oneOf($b['status'], 'obligation_status', 'status');
            $obligation->last_assessed_at = now();
        }
        if (array_key_exists('businessUnit', $b)) {
            $obligation->business_unit_id = $this->businessUnitId($b['businessUnit']);
        }
        $obligation->save();
        if (array_key_exists('controlIds', $b)) {
            $obligation->controls()->sync((array) $b['controlIds']);
        }
        $this->logAudit('obligation.updated', 'obligation', $obligation->id, ['ref' => $obligation->ref, 'fields' => array_keys($b)]);

        return new ObligationResource($obligation->load(self::WITH));
    }

    /** GET /api/regulatory-reports */
    public function reports(): AnonymousResourceCollection
    {
        $this->authorizeTo('compliance:read');

        return RegulatoryReportResource::collection(RegulatoryReport::with(['owner', 'submittedBy'])->orderBy('due_at')->get());
    }

    /** POST /api/regulatory-reports/{id}/{action}  action: prepare | submit {reference} */
    public function reportAction(Request $request, int $id, string $action): RegulatoryReportResource
    {
        $user = $this->authorizeTo($action === 'submit' ? 'regreport:submit' : 'compliance:write');
        /** @var RegulatoryReport $report */
        $report = $this->findOr404(RegulatoryReport::class, $id, 'Report');
        $report->submitted_at && $this->fail(409, 'Already submitted');
        $b = $this->body($request);

        match ($action) {
            'prepare' => $report->update(['prepared_at' => now(), 'state' => 'prepared']),
            'submit' => $report->update([
                'submitted_at' => now(), 'submitted_by_id' => $user->id, 'state' => 'submitted',
                'reference' => $this->text($b['reference'] ?? null, 3, 'Enter the regulator reference'),
                'prepared_at' => $report->prepared_at ?? now(),
            ]),
            default => $this->fail(404, 'Unknown action'),
        };

        $this->logAudit('regulatory_report.'.($action === 'prepare' ? 'prepared' : 'submitted'), 'regulatory_report', $report->id, [
            'name' => $report->name, 'reference' => $b['reference'] ?? null,
        ]);

        return new RegulatoryReportResource($report->fresh(['owner', 'submittedBy']));
    }
}
