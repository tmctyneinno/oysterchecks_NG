<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\ControlResource;
use App\Models\CcmRule;
use App\Models\Control;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Controls library and control testing.
 */
class ControlController extends ApiController
{
    private function query()
    {
        return Control::query()->with(['owner', 'businessUnit', 'ccmRule', 'tests', 'risks'])->withCount('assuranceActivities');
    }

    /** GET /api/controls */
    public function index(): AnonymousResourceCollection
    {
        $this->authorizeTo('controls:read');

        return ControlResource::collection($this->scoped($this->query())->orderBy('ref')->get());
    }

    /** POST /api/controls */
    public function store(Request $request): JsonResponse
    {
        $this->authorizeTo('controls:write');
        $b = $this->body($request);
        $name = $this->text($b['name'] ?? null, 3, 'Name must be at least 3 characters');
        $this->requireFields($b, 'ownerId', 'businessUnit', 'type', 'frequency');
        $this->oneOf($b['type'], 'control_type', 'control type');
        $this->oneOf($b['frequency'], 'control_frequency', 'frequency');

        $control = Control::create([
            'name' => $name,
            'description' => $b['description'] ?? null,
            'owner_id' => $this->userExists($b['ownerId'], 'Unknown owner'),
            'business_unit_id' => $this->businessUnitId($b['businessUnit']),
            'type' => $b['type'],
            'frequency' => $b['frequency'],
            'automated' => ! empty($b['automated']),
            'key_control' => ! empty($b['keyControl']),
            'effectiveness' => 'not_tested',
            'ccm_rule_id' => $this->ruleId($b['ccmRuleId'] ?? null),
        ]);
        $control->risks()->sync((array) ($b['riskIds'] ?? []));
        $this->logAudit('control.created', 'control', $control->id, ['ref' => $control->ref]);

        return (new ControlResource($this->query()->find($control->id)))->response()->setStatusCode(201);
    }

    /** PATCH /api/controls/{id} */
    public function update(Request $request, int $id): ControlResource
    {
        $this->authorizeTo('controls:write');
        /** @var Control $control */
        $control = $this->findOr404(Control::class, $id, 'Control');
        $b = $this->body($request);

        $map = ['name' => 'name', 'description' => 'description', 'ownerId' => 'owner_id', 'type' => 'type',
            'frequency' => 'frequency', 'automated' => 'automated', 'keyControl' => 'key_control', 'effectiveness' => 'effectiveness'];
        foreach ($map as $in => $column) {
            if (array_key_exists($in, $b)) {
                $control->{$column} = $b[$in];
            }
        }
        if (array_key_exists('businessUnit', $b)) {
            $control->business_unit_id = $this->businessUnitId($b['businessUnit']);
        }
        if (array_key_exists('ccmRuleId', $b)) {
            $control->ccm_rule_id = $this->ruleId($b['ccmRuleId']);
        }
        $control->save();
        if (array_key_exists('riskIds', $b)) {
            $control->risks()->sync((array) $b['riskIds']);
        }
        $this->logAudit('control.updated', 'control', $control->id, ['ref' => $control->ref, 'fields' => array_keys($b)]);

        return new ControlResource($this->query()->find($control->id));
    }

    /** POST /api/controls/{id}/tests  {result: pass|fail, notes} → {effectiveness} */
    public function test(Request $request, int $id): JsonResponse
    {
        $user = $this->authorizeTo('controls:write');
        /** @var Control $control */
        $control = $this->findOr404(Control::class, $id, 'Control');
        $b = $this->body($request);
        $notes = $this->text($b['notes'] ?? null, 3, 'Add test notes (at least 3 characters)');
        in_array($b['result'] ?? null, ['pass', 'fail'], true) || $this->fail(400, 'Result must be pass or fail');

        $control->tests()->create([
            'tested_at' => now(), 'result' => $b['result'], 'method' => 'manual', 'notes' => $notes, 'tester' => $user->name,
        ]);
        $effectiveness = $control->recalculateEffectiveness();
        $this->logAudit('control.tested', 'control', $control->id, ['ref' => $control->ref, 'result' => $b['result'], 'effectiveness' => $effectiveness]);

        return response()->json(['effectiveness' => $effectiveness]);
    }

    /** CCM rule code ("CCM-001") → id. */
    private function ruleId(?string $code): ?int
    {
        if (! $code) {
            return null;
        }

        return CcmRule::where('code', $code)->value('id') ?? $this->fail(400, "Unknown CCM rule: $code");
    }
}
