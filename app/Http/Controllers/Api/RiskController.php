<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\KriResource;
use App\Http\Resources\Api\RiskResource;
use App\Models\Kri;
use App\Models\Risk;
use App\Services\AlertService;
use App\Services\Notifier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Risk register and key risk indicators.
 */
class RiskController extends ApiController
{
    private const WITH = ['owner', 'businessUnit', 'controls.ccmRule', 'kris'];

    /** GET /api/risks — open risks with inherent/residual scoring. */
    public function index(): AnonymousResourceCollection
    {
        $this->authorizeTo('risk:read');

        return RiskResource::collection(
            $this->scoped(Risk::query()->with(self::WITH))->where('status', 'open')->orderBy('ref')->get()
        );
    }

    /** POST /api/risks */
    public function store(Request $request): RiskResource
    {
        $user = $this->authorizeTo('risk:write');
        $b = $this->body($request);
        $title = $this->text($b['title'] ?? null, 3, 'Title must be at least 3 characters');
        $this->requireFields($b, 'category', 'ownerId', 'impact', 'likelihood', 'treatment');
        $this->scale($b['impact'], 'Impact');
        $this->scale($b['likelihood'], 'Likelihood');
        $this->oneOf($b['treatment'], 'risk_treatment', 'treatment');

        $risk = Risk::create([
            'title' => $title,
            'description' => $b['description'] ?? null,
            'category' => $b['category'],
            'owner_id' => $this->userExists($b['ownerId'], 'Unknown owner'),
            'business_unit_id' => $user->isBuScoped() ? $user->business_unit_id : $this->businessUnitId($b['businessUnit'] ?? null),
            'impact' => (int) $b['impact'],
            'likelihood' => (int) $b['likelihood'],
            'treatment' => $b['treatment'],
            'treatment_plan' => $b['treatmentPlan'] ?? null,
            'treatment_due_at' => $b['treatmentDueAt'] ?? null,
            'source' => 'manual',
            'status' => 'open',
            'last_reviewed_at' => now(),
        ]);
        $risk->controls()->sync((array) ($b['controlIds'] ?? []));

        $this->logAudit('risk.created', 'risk', $risk->id, ['ref' => $risk->ref, 'inherent' => $risk->inherent_score]);

        return new RiskResource($risk->load(self::WITH));
    }

    /** PATCH /api/risks/{id} — any risk field; "reviewed": true stamps the review date. */
    public function update(Request $request, int $id): RiskResource
    {
        $this->authorizeTo('risk:write');
        /** @var Risk $risk */
        $risk = $this->findOr404(Risk::class, $id, 'Risk');
        $this->assertInScope($risk, 'Risk');
        $b = $this->body($request);
        $wasEscalated = $risk->escalated_to_board;

        $map = ['title' => 'title', 'description' => 'description', 'category' => 'category', 'ownerId' => 'owner_id',
            'impact' => 'impact', 'likelihood' => 'likelihood', 'treatment' => 'treatment', 'treatmentPlan' => 'treatment_plan',
            'treatmentDueAt' => 'treatment_due_at', 'status' => 'status', 'escalatedToBoard' => 'escalated_to_board'];
        foreach ($map as $in => $column) {
            if (array_key_exists($in, $b)) {
                $risk->{$column} = $b[$in];
            }
        }
        isset($b['impact']) && $this->scale($b['impact'], 'Impact');
        isset($b['likelihood']) && $this->scale($b['likelihood'], 'Likelihood');
        if (array_key_exists('businessUnit', $b)) {
            $risk->business_unit_id = $this->businessUnitId($b['businessUnit']);
        }
        if (! empty($b['reviewed'])) {
            $risk->last_reviewed_at = now();
        }
        $risk->save();
        if (array_key_exists('controlIds', $b)) {
            $risk->controls()->sync((array) $b['controlIds']);
        }

        if ($risk->escalated_to_board && ! $wasEscalated) {
            Notifier::role('BOARD', ['severity' => 'high', 'title' => "Material risk escalated: {$risk->ref}", 'body' => $risk->title, 'link' => "/risks?id={$risk->id}"]);
        }
        $this->logAudit('risk.updated', 'risk', $risk->id, ['ref' => $risk->ref, 'fields' => array_keys($b), 'reviewed' => ! empty($b['reviewed'])]);

        return new RiskResource($risk->load(self::WITH));
    }

    /** PATCH /api/kris/{id} — new reading and/or thresholds. A new red breach raises an alert. */
    public function updateKri(Request $request, int $id): KriResource
    {
        $user = $this->authorizeTo('risk:write');
        /** @var Kri $kri */
        $kri = $this->findOr404(Kri::class, $id, 'KRI');
        $b = $this->body($request);

        $amber = $b['amber'] ?? $kri->amber;
        $red = $b['red'] ?? $kri->red;
        $amber >= $red && $this->fail(400, 'Amber threshold must be below red');
        $previous = $kri->value;

        foreach (['name' => 'name', 'unit' => 'unit', 'amber' => 'amber', 'red' => 'red'] as $in => $column) {
            if (array_key_exists($in, $b)) {
                $kri->{$column} = $b[$in];
            }
        }
        if (array_key_exists('value', $b)) {
            $kri->value = (float) $b['value'];
            $kri->history = array_slice([...($kri->history ?? []), (float) $b['value']], -12);
        }
        $kri->save();
        $this->logAudit('kri.updated', 'kri', $kri->id, ['name' => $kri->name, 'from' => $previous, 'to' => $kri->value]);

        if ($kri->value >= $red && $previous < $red) {
            $risk = $kri->risk;
            AlertService::raise([
                'source' => 'kri', 'module' => 'Enterprise Risk', 'severity' => 'high',
                'sla' => ['type' => 'business_days', 'days' => 1], 'escalationPath' => ['CONTROL_OWNER', 'CRO'],
                'dedupeKey' => "KRI:kri:{$kri->id}", 'entityType' => 'risk', 'entityId' => $risk?->id,
                'businessUnitId' => $risk?->business_unit_id, 'ownerUserId' => $risk?->owner_id,
                'title' => "KRI limit breached: {$kri->name}",
                'detail' => "{$kri->value}{$kri->unit} against red limit {$red}{$kri->unit} (risk {$risk?->ref}: {$risk?->title}).",
            ], null);
        }

        return new KriResource($kri);
    }

    private function scale(mixed $value, string $label): void
    {
        if (! is_numeric($value) || (int) $value < 1 || (int) $value > 5) {
            $this->fail(400, "$label must be between 1 and 5");
        }
    }
}
