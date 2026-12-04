<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\CcmRuleResource;
use App\Models\Alert;
use App\Models\CcmRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Continuous controls monitoring rules.
 */
class CcmController extends ApiController
{
    private function query()
    {
        return CcmRule::query()->withCount(['alerts as open_alerts_count' => fn ($q) => $q->whereIn('status', Alert::OPEN_STATUSES)]);
    }

    /** GET /api/ccm/rules → {rules, catalogue, targets} */
    public function index(): JsonResponse
    {
        $this->authorizeTo('ccm:read');

        return response()->json([
            'rules' => CcmRuleResource::collection($this->query()->orderBy('code')->get())->resolve(),
            'catalogue' => config('oyster_rules.ccm_catalogue'),
            'targets' => collect(config('oyster_rules.escalation_steps'))
                ->map(fn ($def, $key) => ['key' => $key, 'label' => $def['label']])->values(),
        ]);
    }

    /** POST /api/ccm/rules */
    public function store(Request $request): JsonResponse
    {
        $this->authorizeTo('ccm:manage');
        $b = $this->body($request);

        $name = $this->text($b['name'] ?? null, 3, 'Name must be at least 3 characters');
        $description = $this->text($b['description'] ?? null, 3, 'Description must be at least 3 characters');
        array_key_exists($b['evaluator'] ?? '', config('oyster_rules.ccm_catalogue')) || $this->fail(400, 'Unknown evaluator');
        $this->requireFields($b, 'severity', 'sla', 'module');
        $this->oneOf($b['severity'], 'severity', 'severity');
        $this->validSla($b['sla']);

        $next = (int) CcmRule::query()->get('code')->map(fn ($r) => (int) substr($r->code, 4))->max() + 1;
        $rule = new CcmRule([
            'code' => sprintf('CCM-%03d', $next),
            'name' => $name,
            'description' => $description,
            'evaluator' => $b['evaluator'],
            'params' => $b['params'] ?? [],
            'severity' => $b['severity'],
            'escalation_path' => array_values($b['escalationPath'] ?? []),
            'module' => $b['module'],
            'data_source' => $b['dataSource'] ?? null,
            'enabled' => true,
            'state' => 'pass',
            'last_run_at' => now(),
        ]);
        $rule->setSlaFromArray($b['sla']);
        $rule->save();

        $this->logAudit('ccm.rule_created', 'ccm_rule', $rule->code, ['name' => $rule->name, 'evaluator' => $rule->evaluator]);

        return (new CcmRuleResource($this->query()->find($rule->id)))->response()->setStatusCode(201);
    }

    /** PATCH /api/ccm/rules/{code}  — every change needs a "reason" (kept in the audit log). */
    public function update(Request $request, string $code): CcmRuleResource
    {
        $this->authorizeTo('ccm:manage');
        $b = $this->body($request);
        $reason = $this->text($b['reason'] ?? null, 5, 'Give a reason for the change (recorded in the audit log)');
        $rule = CcmRule::where('code', $code)->first() ?? $this->fail(404, 'Rule not found');
        $before = (new CcmRuleResource($rule))->resolve();

        $map = ['name' => 'name', 'description' => 'description', 'severity' => 'severity', 'escalationPath' => 'escalation_path',
            'module' => 'module', 'dataSource' => 'data_source', 'enabled' => 'enabled'];
        foreach ($map as $in => $column) {
            if (array_key_exists($in, $b)) {
                $rule->{$column} = $b[$in];
            }
        }
        if (isset($b['params'])) {
            $rule->params = array_merge($rule->params ?? [], (array) $b['params']);
        }
        if (isset($b['sla'])) {
            $this->validSla($b['sla']);
            $rule->setSlaFromArray($b['sla']);
        }
        $rule->save();

        $changed = collect($b)->except('reason')->keys()
            ->mapWithKeys(fn ($k) => [$k => ['from' => $before[$k] ?? null, 'to' => $b[$k]]])->all();
        $this->logAudit('ccm.rule_changed', 'ccm_rule', $code, ['reason' => $reason, 'changed' => $changed]);

        return new CcmRuleResource($this->query()->find($rule->id));
    }

    /** POST /api/ccm/run — evaluate all enabled rules now. */
    public function run(): JsonResponse
    {
        $this->authorizeTo('ccm:manage');
        $started = microtime(true);
        $rules = CcmRule::all();

        foreach ($rules as $rule) {
            $open = $rule->alerts()->whereIn('status', Alert::OPEN_STATUSES)->count();
            $rule->update([
                'last_run_at' => now(),
                'last_breaches' => $open,
                'state' => ! $rule->enabled ? $rule->state : ($open > 0 ? 'fail' : ($rule->last_warnings > 0 ? 'warn' : 'pass')),
            ]);
        }

        $result = [
            'rulesEvaluated' => $rules->count(),
            'alertsCreated' => 0,
            'escalated' => 0,
            'durationMs' => max(1, (int) round((microtime(true) - $started) * 1000)),
            'at' => iso(now()),
        ];
        $this->logAudit('ccm.manual_run', 'ccm', null, $result);

        return response()->json($result);
    }

    private function validSla(mixed $sla): void
    {
        $types = ['minutes', 'business_days', 'end_of_day', 'immediate', 'before_entity_due'];
        if (! is_array($sla) || ! in_array($sla['type'] ?? null, $types, true)) {
            $this->fail(400, 'SLA type must be one of: '.implode(', ', $types));
        }
    }
}
