<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\AmlCase;
use App\Models\AuditFinding;
use App\Models\Control;
use App\Models\CsaSubmission;
use App\Models\Employee;
use App\Models\Incident;
use App\Models\Kri;
use App\Models\Obligation;
use App\Models\Policy;
use App\Models\RegulatoryReport;
use App\Models\RemediationAction;
use App\Models\Risk;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        [$from, $to] = $this->range($request);
        $days = max(1, (int) $from->diffInDays($to) + 1);
        [$prevFrom, $prevTo] = [$from->copy()->subDays($days), $from->copy()->subSecond()];

        return view('admin.dashboard', [
            'from' => $from,
            'to' => $to,
            'headline' => $this->headline(),
            'alertsCard' => $this->alertsCard($from, $to, $prevFrom, $prevTo),
            'incidentsCard' => $this->incidentsCard($from, $to, $prevFrom, $prevTo),
            'trend' => $this->alertTrend($to),
            'latestAlerts' => Alert::with('assignee')->latest('detected_at')->limit(6)->get(),
            'posture' => $this->posture(),
            'residualBands' => $this->residualBands(),
            'heatmap' => $this->heatmap(),
            'deadlines' => $this->deadlines(),
            'kris' => Kri::with('risk')->orderByRaw("case status when 'red' then 0 when 'amber' then 1 else 2 end")->limit(5)->get(),
            'aml' => collect(enum_options('aml_case_status'))->map(fn ($label, $status) => [
                'label' => $label, 'count' => AmlCase::where('status', $status)->count(), 'tone' => tone($status),
            ]),
            'boardRisks' => Risk::where('escalated_to_board', true)->count(),
            'counts' => [
                'users' => User::where('active', true)->count(),
                'controls' => Control::count(),
                'risks' => Risk::count(),
                'openActions' => RemediationAction::where('status', '!=', 'done')->count(),
            ],
        ]);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(Request $request): array
    {
        try {
            $from = $request->filled('from') ? Carbon::parse($request->query('from'))->startOfDay() : now()->subDays(29)->startOfDay();
            $to = $request->filled('to') ? Carbon::parse($request->query('to'))->endOfDay() : now()->endOfDay();
        } catch (\Throwable) {
            [$from, $to] = [now()->subDays(29)->startOfDay(), now()->endOfDay()];
        }

        return $from->gt($to) ? [$to->copy()->startOfDay(), $from->copy()->endOfDay()] : [$from, $to];
    }

    /** Green banner: the most important thing needing attention right now. */
    private function headline(): array
    {
        $criticalAlerts = Alert::open()->where('severity', 'critical')->count();
        $sarPending = AmlCase::where('status', 'sar_decided')->count();
        $overdueReports = RegulatoryReport::where('state', '!=', 'submitted')->where('due_at', '<', now())->count();

        return match (true) {
            $criticalAlerts > 0 => ['badge' => 'Attention', 'text' => "{$criticalAlerts} critical ".str('alert')->plural($criticalAlerts).' open and awaiting action', 'link' => route('admin.alerts.index', ['severity' => 'critical', 'view' => 'open']), 'cta' => 'Review alerts'],
            $sarPending > 0 => ['badge' => 'SAR', 'text' => "{$sarPending} SAR ".str('decision')->plural($sarPending).' awaiting NCA submission', 'link' => route('admin.aml-cases.index', ['view' => 'sar']), 'cta' => 'Open cases'],
            $overdueReports > 0 => ['badge' => 'Overdue', 'text' => "{$overdueReports} regulatory ".str('return')->plural($overdueReports).' past due date', 'link' => route('admin.regulatory-reports.index', ['window' => 'overdue']), 'cta' => 'See returns'],
            default => ['badge' => 'Update', 'text' => 'All critical items are under control', 'link' => route('admin.alerts.index'), 'cta' => 'See alerts'],
        };
    }

    private function alertsCard(Carbon $from, Carbon $to, Carbon $prevFrom, Carbon $prevTo): array
    {
        $current = Alert::whereBetween('detected_at', [$from, $to])->count();
        $previous = Alert::whereBetween('detected_at', [$prevFrom, $prevTo])->count();

        return [
            'open' => Alert::open()->count(),
            'raised' => $current,
            'change' => $this->change($current, $previous),
            'spark' => $this->daily(Alert::query(), 'detected_at', $to),
        ];
    }

    private function incidentsCard(Carbon $from, Carbon $to, Carbon $prevFrom, Carbon $prevTo): array
    {
        $current = Incident::whereBetween('reported_at', [$from, $to])->count();
        $previous = Incident::whereBetween('reported_at', [$prevFrom, $prevTo])->count();

        return [
            'open' => Incident::where('status', '!=', 'closed')->count(),
            'raised' => $current,
            'change' => $this->change($current, $previous),
            'spark' => $this->daily(Incident::query(), 'reported_at', $to),
        ];
    }

    private function change(int $current, int $previous): ?int
    {
        return $previous === 0 ? null : (int) round(($current - $previous) / $previous * 100);
    }

    /** Counts per day for the 12 days ending at $to (sparklines). */
    private function daily($query, string $column, Carbon $to): array
    {
        $start = $to->copy()->subDays(11)->startOfDay();
        $rows = $query->where($column, '>=', $start)->where($column, '<=', $to)->pluck($column)
            ->countBy(fn ($d) => Carbon::parse($d)->toDateString());

        return collect(range(0, 11))->map(fn ($i) => $rows[$start->copy()->addDays($i)->toDateString()] ?? 0)->all();
    }

    /** Alerts raised vs closed per month (8 months). */
    private function alertTrend(Carbon $to): array
    {
        $months = collect(range(7, 0))->map(fn ($i) => $to->copy()->startOfMonth()->subMonths($i));
        $start = $months->first();
        $raised = Alert::where('detected_at', '>=', $start)->pluck('detected_at')->countBy(fn ($d) => Carbon::parse($d)->format('Y-m'));
        $closed = Alert::whereNotNull('closed_at')->where('closed_at', '>=', $start)->pluck('closed_at')->countBy(fn ($d) => Carbon::parse($d)->format('Y-m'));

        return [
            'labels' => $months->map->format('M')->all(),
            'raised' => $months->map(fn ($m) => $raised[$m->format('Y-m')] ?? 0)->all(),
            'closed' => $months->map(fn ($m) => $closed[$m->format('Y-m')] ?? 0)->all(),
        ];
    }

    /** Compliance posture progress bars. */
    private function posture(): array
    {
        $pct = fn (int $part, int $total) => $total ? (int) round($part / $total * 100) : 0;
        $policies = Policy::where('status', 'approved')->get(['ack_count', 'ack_target']);
        $csaTotal = CsaSubmission::count();

        return [
            ['label' => 'Obligations compliant', 'value' => $pct(Obligation::where('status', 'compliant')->count(), Obligation::count()), 'link' => route('admin.obligations.index')],
            ['label' => 'Controls effective', 'value' => $pct(Control::where('effectiveness', 'effective')->count(), Control::count()), 'link' => route('admin.controls.index')],
            ['label' => 'Policy attestation', 'value' => $pct((int) $policies->sum('ack_count'), (int) $policies->sum('ack_target')), 'link' => route('admin.policies.index')],
            ['label' => 'CSA submitted', 'value' => $pct(CsaSubmission::whereNotNull('submitted_at')->count(), $csaTotal), 'link' => route('admin.csa.index')],
            ['label' => 'Supplier due diligence', 'value' => $pct(Supplier::where('dd_status', 'complete')->count(), Supplier::count()), 'link' => route('admin.suppliers.index')],
            ['label' => 'Audit findings closed', 'value' => $pct(AuditFinding::where('status', 'closed')->count(), AuditFinding::count()), 'link' => route('admin.audit-findings.index')],
            ['label' => 'Vetting cleared', 'value' => $pct(Employee::where('vetting_status', 'cleared')->count(), Employee::count()), 'link' => route('admin.vetting.index')],
        ];
    }

    private function residualBands(): array
    {
        $bands = Risk::all()->countBy(fn (Risk $r) => $r->residual_band);

        return collect(['critical', 'high', 'moderate', 'low'])
            ->mapWithKeys(fn ($b) => [ucfirst($b) => $bands[$b] ?? 0])->all();
    }

    /** 5x5 inherent risk heatmap: [likelihood][impact] => count. */
    private function heatmap(): array
    {
        $grid = [];
        foreach (Risk::all(['impact', 'likelihood']) as $risk) {
            $grid[$risk->likelihood][$risk->impact] = ($grid[$risk->likelihood][$risk->impact] ?? 0) + 1;
        }

        return $grid;
    }

    /** Upcoming deadlines across modules (next 45 days + overdue). */
    private function deadlines(): array
    {
        $horizon = now()->addDays(45);

        return collect()
            ->merge(RegulatoryReport::where('state', '!=', 'submitted')->where('due_at', '<=', $horizon)->get()
                ->map(fn ($r) => ['icon' => 'bi-send', 'title' => $r->name, 'meta' => $r->regulator.' return', 'due' => $r->due_at, 'url' => route('admin.regulatory-reports.show', $r)]))
            ->merge(AuditFinding::where('status', 'open')->where('due_at', '<=', $horizon)->get()
                ->map(fn ($f) => ['icon' => 'bi-flag', 'title' => $f->title, 'meta' => $f->ref.' audit finding', 'due' => $f->due_at, 'url' => route('admin.audit-findings.show', $f)]))
            ->merge(RemediationAction::where('status', '!=', 'done')->where('due_at', '<=', $horizon)->get()
                ->map(fn ($a) => ['icon' => 'bi-list-check', 'title' => $a->title, 'meta' => $a->ref.' action', 'due' => $a->due_at, 'url' => route('admin.actions.show', $a)]))
            ->merge(Policy::where('status', 'approved')->where('review_date', '<=', $horizon)->get()
                ->map(fn ($p) => ['icon' => 'bi-file-earmark-text', 'title' => $p->title, 'meta' => $p->ref.' policy review', 'due' => $p->review_date, 'url' => route('admin.policies.show', $p)]))
            ->sortBy('due')->take(6)->values()->all();
    }
}
