<?php

namespace App\Http\Controllers\Api;

use App\Models\Alert;
use App\Models\CcmRule;
use App\Models\Control;
use App\Models\Incident;
use App\Models\Obligation;
use App\Models\Risk;
use App\Models\Supplier;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GET /api/export/{register} — CSV download of a register (same columns as the web app).
 * register: alerts | ccm | controls | incidents | obligations | risks | suppliers
 */
class ExportController extends ApiController
{
    public function __invoke(string $register): StreamedResponse
    {
        $permission = config("oyster_rules.export_permissions.$register");
        (! $permission || ! $this->user()->hasPermission($permission)) && $this->fail(403, 'Your role cannot export this register');

        [$headers, $rows] = $this->{$register}();
        $this->logAudit('register.exported', $register, null, ['rows' => count($rows)]);

        return Response::streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => is_bool($v) ? ($v ? 'true' : 'false') : $v, $row));
            }
            fclose($out);
        }, 'oysterchecks-'.$register.'-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv']);
    }

    private function alerts(): array
    {
        $rows = $this->scoped(Alert::with(['ccmRule', 'businessUnit']))->latest('detected_at')->get()->map(fn (Alert $a) => [
            $a->ref, $a->ccmRule?->code, $a->severity, $a->status, $a->title, $a->module, $a->businessUnit?->name,
            iso($a->detected_at), iso($a->acknowledged_at), iso($a->due_at), (bool) $a->is_overdue, iso($a->closed_at), $a->false_positive,
        ])->all();

        return [['ref', 'ruleId', 'severity', 'status', 'title', 'module', 'businessUnit', 'detectedAt', 'acknowledgedAt', 'dueAt', 'overdue', 'closedAt', 'falsePositive'], $rows];
    }

    private function ccm(): array
    {
        $rows = CcmRule::orderBy('code')->get()->map(fn (CcmRule $r) => [
            $r->code, $r->name, $r->description, $r->severity, $r->state, $r->enabled, iso($r->last_run_at),
            $r->last_breaches, $r->last_warnings, $r->module, $r->data_source,
        ])->all();

        return [['id', 'name', 'description', 'severity', 'state', 'enabled', 'lastRunAt', 'lastBreaches', 'lastWarnings', 'module', 'dataSource'], $rows];
    }

    private function controls(): array
    {
        $rows = $this->scoped(Control::with(['businessUnit', 'ccmRule']))->orderBy('ref')->get()->map(fn (Control $c) => [
            $c->ref, $c->name, $c->businessUnit?->name, $c->type, $c->frequency, $c->automated, $c->key_control,
            $c->effectiveness, $c->ccmRule?->code, iso($c->last_tested_at),
        ])->all();

        return [['ref', 'name', 'businessUnit', 'type', 'frequency', 'automated', 'keyControl', 'effectiveness', 'ccmRuleId', 'lastTestedAt'], $rows];
    }

    private function incidents(): array
    {
        $rows = $this->scoped(Incident::with('businessUnit'))->latest('reported_at')->get()->map(fn (Incident $i) => [
            $i->ref, $i->title, $i->type, $i->severity, $i->status, $i->businessUnit?->name, iso($i->occurred_at), iso($i->reported_at),
            $i->notifiable, $i->regulator, iso($i->notification_due_at), iso($i->notified_at), iso($i->closed_at),
        ])->all();

        return [['ref', 'title', 'type', 'severity', 'status', 'businessUnit', 'occurredAt', 'reportedAt', 'notifiable', 'regulator', 'notificationDueAt', 'notifiedAt', 'closedAt'], $rows];
    }

    private function obligations(): array
    {
        $rows = Obligation::orderBy('ref')->get()->map(fn (Obligation $o) => [
            $o->ref, $o->title, $o->source_type, $o->framework, $o->regulator, $o->jurisdiction, $o->status,
            iso($o->last_assessed_at), iso($o->next_review_at),
        ])->all();

        return [['ref', 'title', 'sourceType', 'framework', 'regulator', 'jurisdiction', 'status', 'lastAssessedAt', 'nextReviewAt'], $rows];
    }

    private function risks(): array
    {
        $rows = $this->scoped(Risk::with(['owner', 'controls']))->orderBy('ref')->get()->map(function (Risk $r) {
            $a = $r->assessment();

            return [
                $r->ref, $r->title, $r->category, $r->owner?->name, $r->impact, $r->likelihood, $a['inherent']['score'],
                $a['residual']['score'], $a['residual']['band'], $r->treatment, $r->controls->pluck('ref')->implode('; '),
            ];
        })->all();

        return [['ref', 'title', 'category', 'ownerName', 'impact', 'likelihood', 'inherentScore', 'residualScore', 'residualBand', 'treatment', 'controls'], $rows];
    }

    private function suppliers(): array
    {
        $rows = Supplier::orderBy('ref')->get()->map(fn (Supplier $s) => [
            $s->ref, $s->name, $s->services, $s->country, $s->tier, $s->data_access, $s->dd_status, $s->questionnaire_score,
            $s->sanctions_status, $s->status, iso($s->next_review_at), iso($s->contract_renewal_at),
        ])->all();

        return [['ref', 'name', 'services', 'country', 'tier', 'dataAccess', 'ddStatus', 'questionnaireScore', 'sanctionsStatus', 'status', 'nextReviewAt', 'contractRenewalAt'], $rows];
    }
}
