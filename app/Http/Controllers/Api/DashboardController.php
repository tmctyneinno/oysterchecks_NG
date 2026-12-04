<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\AuditLogResource;
use App\Models\Alert;
use App\Models\AmlCase;
use App\Models\AssuranceActivity;
use App\Models\AuditLog;
use App\Models\CcmRule;
use App\Models\Control;
use App\Models\Incident;
use App\Models\Obligation;
use App\Models\Policy;
use App\Models\RegulatoryReport;
use App\Models\Risk;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Executive dashboard, board pack and global search.
 */
class DashboardController extends ApiController
{
    /** GET /api/dashboard */
    public function dashboard(): JsonResponse
    {
        $user = $this->authorizeTo('dashboard:exec');
        $open = $this->scoped(Alert::query())->whereIn('status', Alert::OPEN_STATUSES)->get();
        $risks = $this->risks();
        $rules = CcmRule::orderBy('code')->get();
        $controls = Control::all();
        $cases = AmlCase::all();
        $reports = RegulatoryReport::whereNull('submitted_at')->orderBy('due_at')->get();

        return response()->json([
            'generatedAt' => iso(now()),
            'alerts' => [
                'open' => $open->count(),
                'overdue' => $open->filter->is_overdue->count(),
                'pendingClosure' => $open->where('status', 'pending_closure')->count(),
                'bySeverity' => $this->bySeverity($open),
            ],
            'trend' => $this->trend(),
            'ccm' => [
                'total' => $rules->count(),
                'pass' => $rules->where('state', 'pass')->count(),
                'warn' => $rules->where('state', 'warn')->count(),
                'fail' => $rules->where('state', 'fail')->count(),
                'lastRunAt' => iso($rules->max('last_run_at')),
                'coverage' => $controls->count() ? (int) round($controls->whereNotNull('ccm_rule_id')->count() / $controls->count() * 100) : 0,
                'rules' => $rules->map(fn ($r) => ['id' => $r->code, 'name' => $r->name, 'state' => $r->state, 'module' => $r->module, 'breaches' => $r->last_breaches])->values(),
            ],
            'controls' => [
                'total' => $controls->count(),
                'effective' => $controls->where('effectiveness', 'effective')->count(),
                'partially' => $controls->where('effectiveness', 'partially_effective')->count(),
                'ineffective' => $controls->where('effectiveness', 'ineffective')->count(),
                'notTested' => $controls->where('effectiveness', 'not_tested')->count(),
            ],
            'aml' => [
                'open' => $cases->where('status', '!=', 'closed')->count(),
                'sarPending' => $cases->where('status', 'sar_decided')->count(),
            ],
            'reports' => [
                'due' => $reports->count(),
                'dueSoon' => $reports->filter(fn ($r) => $r->due_at->between(now(), now()->addDays(7)))->count(),
                'overdue' => $reports->filter(fn ($r) => $r->due_at->isPast())->count(),
                'next' => $reports->take(3)->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'regulator' => $r->regulator, 'dueAt' => iso($r->due_at)])->values(),
            ],
            'risks' => [
                'total' => $risks->count(),
                'residualBands' => collect(['critical', 'high', 'moderate', 'low'])->mapWithKeys(fn ($b) => [$b => $risks->where('residual.band', $b)->count()]),
                'categories' => $risks->groupBy('category')->map(fn ($g, $name) => [
                    'name' => $name, 'count' => $g->count(), 'critical' => $g->where('residual.band', 'critical')->count(),
                ])->values(),
                'top' => $this->topRisks($risks)->map(fn ($r) => [
                    'id' => $r['id'], 'ref' => $r['ref'], 'title' => $r['title'], 'inherent' => $r['inherent']['score'],
                    'residual' => $r['residual']['score'], 'band' => $r['residual']['band'], 'ownerName' => $r['ownerName'],
                ])->values(),
                'controlGaps' => $risks->where('controlGap', true)->count(),
            ],
            'activity' => AuditLogResource::collection(
                AuditLog::where('action', 'not like', 'auth.%')->where('action', 'not like', 'auditlog.%')
                    ->where('action', '!=', 'evidence.downloaded')->latest('id')->limit(25)->get()
            )->resolve(),
            'showFinancials' => $user->hasPermission('finance:read'),
        ]);
    }

    /** GET /api/reports/board-pack */
    public function boardPack(): JsonResponse
    {
        $user = $this->authorizeTo('reports:board');
        $open = Alert::whereIn('status', Alert::OPEN_STATUSES)->get();
        $closed = Alert::where('status', 'closed')->whereNotNull('closed_at')->get();
        $rules = CcmRule::all();
        $obligations = Obligation::all();
        $risks = $this->risks();
        $critical = $open->where('severity', 'critical')->count();
        $overdue = $open->filter->is_overdue;
        $complianceRate = $obligations->count() ? (int) round($obligations->where('status', 'compliant')->count() / $obligations->count() * 100) : 0;
        $sars = AmlCase::where('status', 'sar_submitted')->where('sar_submitted_at', '>=', now()->subDays(30))->count();
        $failing = $rules->where('state', 'fail');

        return response()->json([
            'generatedAt' => iso(now()),
            'generatedBy' => $user->name,
            'narrative' => array_values(array_filter([
                "{$open->count()} control alerts are open, of which $critical are critical and {$overdue->count()} are past their SLA.",
                "{$failing->count()} of {$rules->count()} continuous monitoring rules are failing.",
                "Regulatory compliance stands at $complianceRate% across {$obligations->count()} obligations.",
                $risks->where('residual.band', 'critical')->count() || $risks->where('residual.band', 'high')->count()
                    ? 'Residual risk: '.$risks->where('residual.band', 'critical')->count().' critical and '.$risks->where('residual.band', 'high')->count().' high risks after controls.'
                    : 'No risks remain critical or high after controls.',
                $sars ? "$sars suspicious activity ".($sars === 1 ? 'report was' : 'reports were').' submitted to the NCA in the last 30 days.' : null,
            ])),
            'kpis' => [
                'openAlerts' => $open->count(),
                'criticalAlerts' => $critical,
                'overdueAlerts' => $overdue->count(),
                'mttrHours' => $closed->isEmpty() ? null : (int) round($closed->avg(fn ($a) => $a->detected_at->diffInHours($a->closed_at, true))),
                'falsePositiveRate' => $closed->isEmpty() ? 0 : (int) round($closed->where('false_positive', true)->count() / $closed->count() * 100),
                'rulesPassing' => $rules->where('state', 'pass')->count(),
                'rulesTotal' => $rules->count(),
                'complianceRate' => $complianceRate,
                'sarsSubmitted30d' => $sars,
            ],
            'topRisks' => $this->topRisks($risks)->map(fn ($r) => [
                'ref' => $r['ref'], 'title' => $r['title'], 'category' => $r['category'], 'inherent' => $r['inherent']['score'],
                'residual' => $r['residual']['score'], 'band' => $r['residual']['band'], 'owner' => $r['ownerName'], 'treatment' => $r['treatment'],
            ])->values(),
            'failingRules' => $failing->sortBy('code')->map(fn ($r) => ['id' => $r->code, 'name' => $r->name, 'breaches' => $r->last_breaches])->values(),
            'overdueAlerts' => $overdue->map(fn ($a) => ['ref' => $a->ref, 'title' => $a->title, 'severity' => $a->severity, 'detectedAt' => iso($a->detected_at)])->values(),
            'nonCompliant' => $obligations->whereIn('status', ['non_compliant', 'partial'])->map(fn ($o) => ['ref' => $o->ref, 'title' => $o->title, 'framework' => $o->framework])->values(),
            'reportsDue' => RegulatoryReport::whereNull('submitted_at')->where('due_at', '<=', now()->addDays(30))->orderBy('due_at')->get()
                ->map(fn ($r) => ['name' => $r->name, 'regulator' => $r->regulator, 'dueAt' => iso($r->due_at)])->values(),
            'assurance' => collect([1, 2, 3])->map(fn ($line) => [
                'line' => $line,
                'complete' => AssuranceActivity::where('line', $line)->where('status', 'complete')->count(),
                'total' => AssuranceActivity::where('line', $line)->count(),
            ]),
        ]);
    }

    /** GET /api/search?q= → [{domain, ref, title, to}] (max 20, filtered by the user's permissions). */
    public function search(Request $request): JsonResponse
    {
        $user = $this->user();
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $like = "%$q%";
        $sources = [
            ['alerts:read', 'Alert', 6, fn () => $this->scoped(Alert::query())->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('ref', 'like', $like)), fn ($r) => $r->title, fn ($r) => "/alerts?id={$r->id}"],
            ['risk:read', 'Risk', 5, fn () => $this->scoped(Risk::query())->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('ref', 'like', $like)), fn ($r) => $r->title, fn ($r) => "/risks?id={$r->id}"],
            ['controls:read', 'Control', 5, fn () => $this->scoped(Control::query())->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('ref', 'like', $like)), fn ($r) => $r->name, fn ($r) => "/controls?id={$r->id}"],
            ['compliance:read', 'Obligation', 5, fn () => Obligation::where(fn ($w) => $w->where('title', 'like', $like)->orWhere('framework', 'like', $like)), fn ($r) => $r->title, fn ($r) => "/compliance?id={$r->id}"],
            ['governance:read', 'Policy', 4, fn () => Policy::where('title', 'like', $like), fn ($r) => $r->title, fn ($r) => "/governance?id={$r->id}"],
            ['tprm:read', 'Supplier', 4, fn () => Supplier::where('name', 'like', $like), fn ($r) => $r->name, fn ($r) => "/tprm?id={$r->id}"],
            ['incidents:read', 'Incident', 4, fn () => $this->scoped(Incident::query())->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('ref', 'like', $like)), fn ($r) => $r->title, fn ($r) => "/incidents?id={$r->id}"],
            ['aml:read', 'AML case', 4, fn () => AmlCase::where('ref', 'like', $like), fn ($r) => "{$r->type} case", fn ($r) => "/aml?case={$r->id}"],
        ];

        $results = collect();
        foreach ($sources as [$permission, $domain, $limit, $query, $title, $to]) {
            if ($user->hasPermission($permission)) {
                $query()->limit($limit)->get()->each(fn ($r) => $results->push([
                    'domain' => $domain, 'ref' => $r->ref, 'title' => $title($r), 'to' => $to($r),
                ]));
            }
        }

        return response()->json($results->take(20)->values());
    }

    /** Open risks with assessment, as arrays. */
    private function risks(): Collection
    {
        return $this->scoped(Risk::with(['owner', 'controls']))->where('status', 'open')->get()->map(fn (Risk $r) => [
            'id' => $r->id, 'ref' => $r->ref, 'title' => $r->title, 'category' => $r->category, 'treatment' => $r->treatment,
            'ownerName' => $r->owner?->name, ...$r->assessment(),
        ]);
    }

    private function topRisks(Collection $risks): Collection
    {
        return $risks->sort(fn ($a, $b) => [$b['residual']['score'], $b['inherent']['score']] <=> [$a['residual']['score'], $a['inherent']['score']])->take(5);
    }

    private function bySeverity(Collection $alerts): array
    {
        return collect(['critical', 'high', 'medium', 'low'])->mapWithKeys(fn ($s) => [$s => $alerts->where('severity', $s)->count()])->all();
    }

    /** Alerts detected per day for the last 14 days, by severity. */
    private function trend(): array
    {
        $start = now()->subDays(13)->startOfDay();
        $alerts = $this->scoped(Alert::query())->where('detected_at', '>=', $start)->get(['detected_at', 'severity']);

        return collect(range(0, 13))->map(function ($i) use ($start, $alerts) {
            $day = $start->copy()->addDays($i)->toDateString();

            return ['date' => $day] + $this->bySeverity($alerts->filter(fn ($a) => $a->detected_at->toDateString() === $day));
        })->all();
    }
}
