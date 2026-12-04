<?php

namespace Database\Seeders;

use App\Models\Alert;
use App\Models\AmlCase;
use App\Models\AssuranceActivity;
use App\Models\AuditEngagement;
use App\Models\AuditFinding;
use App\Models\BusinessUnit;
use App\Models\CcmRule;
use App\Models\Control;
use App\Models\ControlTest;
use App\Models\CsaSubmission;
use App\Models\Customer;
use App\Models\EsgMetric;
use App\Models\Incident;
use App\Models\Kri;
use App\Models\Obligation;
use App\Models\Policy;
use App\Models\RegulatoryReport;
use App\Models\RemediationAction;
use App\Models\Risk;
use App\Models\Supplier;
use App\Models\Transaction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Loads the OysterChecks web app's demo snapshot (database/seeders/data/*.json)
 * into every GRC module. Like the web app, all timestamps are shifted so the
 * snapshot looks "live" relative to today.
 */
class GrcDemoSeeder extends Seeder
{
    use Concerns\LoadsSnapshot;

    private array $ruleIds = [];

    public function run(): void
    {
        $this->units = BusinessUnit::pluck('id', 'name')->all();

        $this->ccmRules();
        $this->risks();
        $this->controls();
        $this->kris();
        $this->alerts();
        $this->compliance();
        $this->assurance();
        $this->financialCrime();
        $this->operations();
    }

    private function ccmRules(): void
    {
        foreach ($this->data('ccm_rules') as $r) {
            $sla = $r['sla'] ?? [];
            $rule = $this->make(CcmRule::class, [
                'code' => $r['id'], 'name' => $r['name'], 'description' => $r['description'],
                'evaluator' => $r['evaluator'], 'params' => $r['params'], 'severity' => $r['severity'],
                'sla_type' => $sla['type'] ?? 'minutes',
                'sla_value' => $sla['minutes'] ?? $sla['days'] ?? 0,
                'escalation_path' => $r['escalationPath'] ?? [], 'module' => $r['module'], 'data_source' => $r['dataSource'],
                'enabled' => $r['enabled'] ?? true, 'state' => $r['state'] ?? 'pass', 'last_run_at' => $r['lastRunAt'],
                'last_breaches' => $r['lastBreaches'] ?? 0, 'last_warnings' => $r['lastWarnings'] ?? 0,
            ]);
            $this->ruleIds[$r['id']] = $rule->id;
        }
    }

    private function risks(): void
    {
        foreach ($this->data('risks') as $r) {
            $this->make(Risk::class, [
                'id' => $r['id'], 'ref' => $r['ref'], 'title' => $r['title'], 'description' => $r['description'],
                'category' => $r['category'], 'owner_id' => $r['ownerId'], 'business_unit_id' => $this->unit($r['businessUnit']),
                'impact' => $r['impact'], 'likelihood' => $r['likelihood'],
                'treatment' => $r['treatment'], 'treatment_plan' => $r['treatmentPlan'], 'treatment_due_at' => $r['treatmentDueAt'],
                'source' => $r['source'], 'status' => $r['status'], 'escalated_to_board' => $r['escalatedToBoard'],
                'last_reviewed_at' => $r['lastReviewedAt'], 'created_at' => $r['createdAt'],
            ]);
        }
    }

    private function controls(): void
    {
        foreach ($this->data('controls') as $c) {
            $this->make(Control::class, [
                'id' => $c['id'], 'ref' => $c['ref'], 'name' => $c['name'], 'description' => $c['description'],
                'owner_id' => $c['ownerId'], 'business_unit_id' => $this->unit($c['businessUnit']),
                'type' => $c['type'], 'frequency' => $c['frequency'], 'automated' => $c['automated'], 'key_control' => $c['keyControl'],
                'effectiveness' => $c['effectiveness'], 'ccm_rule_id' => $this->ruleIds[$c['ccmRuleId'] ?? ''] ?? null,
                'last_tested_at' => $c['lastTestedAt'], 'created_at' => $c['createdAt'],
            ]);
        }

        // Risk ↔ control mappings come from each risk's "controls" list.
        foreach ($this->data('risks') as $r) {
            foreach ($r['controls'] ?? [] as $c) {
                if (Control::whereKey($c['id'])->exists()) {
                    DB::table('control_risk')->insertOrIgnore(['risk_id' => $r['id'], 'control_id' => $c['id']]);
                }
            }
        }

        foreach ($this->data('control_tests') as $t) {
            if (Control::whereKey($t['controlId'])->exists()) {
                $this->make(ControlTest::class, [
                    'control_id' => $t['controlId'], 'tested_at' => $t['at'], 'result' => $t['result'],
                    'method' => $t['method'], 'notes' => $t['notes'], 'tester' => $t['method'] === 'automated' ? null : 'Grace Ibekwe',
                ]);
            }
        }
    }

    private function kris(): void
    {
        foreach ($this->data('kris') as $k) {
            $this->make(Kri::class, [
                'id' => $k['id'], 'risk_id' => $k['riskId'], 'name' => $k['name'], 'unit' => trim((string) $k['unit']) ?: null,
                'value' => $k['value'], 'amber' => $k['amber'], 'red' => $k['red'], 'history' => $k['history'],
                'updated_at' => $k['updatedAt'],
            ]);
        }
    }

    private function alerts(): void
    {
        foreach ($this->data('alerts') as $a) {
            $this->make(Alert::class, [
                'id' => $a['id'], 'ref' => $a['ref'], 'source' => $a['source'],
                'ccm_rule_id' => $this->ruleIds[$a['ruleId'] ?? ''] ?? null, 'dedupe_key' => $a['dedupeKey'],
                'entity_type' => $a['entityType'], 'entity_id' => $a['entityId'], 'title' => $a['title'], 'detail' => $a['detail'],
                'module' => $a['module'], 'business_unit_id' => $this->unit($a['businessUnit']), 'severity' => $a['severity'],
                'status' => $a['status'], 'assignee_id' => $a['assigneeId'], 'owner_user_id' => $a['ownerUserId'],
                'sla' => $a['sla'], 'escalation_path' => $a['escalationPath'],
                'escalation_level' => $a['escalationLevel'], 'detected_at' => $a['detectedAt'], 'ack_due_at' => $a['ackDueAt'],
                'acknowledged_at' => $a['acknowledgedAt'], 'due_at' => $a['dueAt'], 'remediation_plan' => $a['remediationPlan'],
                'closure_evidence' => $a['closureEvidence'], 'closure_requested_at' => $a['closureRequestedAt'],
                'closed_at' => $a['closedAt'], 'closed_by_id' => $a['closedById'], 'false_positive' => $a['falsePositive'],
                'created_at' => $a['detectedAt'],
            ]);
        }
    }

    private function compliance(): void
    {
        foreach ($this->data('obligations') as $o) {
            $this->make(Obligation::class, [
                'id' => $o['id'], 'ref' => $o['ref'], 'title' => $o['title'], 'source_type' => $o['sourceType'],
                'framework' => $o['framework'], 'regulator' => $o['regulator'], 'jurisdiction' => $o['jurisdiction'],
                'business_unit_id' => $this->unit($o['businessUnit']), 'owner_id' => $o['ownerId'], 'status' => $o['status'],
                'last_assessed_at' => $o['lastAssessedAt'], 'next_review_at' => $o['nextReviewAt'], 'policy_ids' => $o['policyIds'] ?? [],
            ]);
            foreach ($o['controlIds'] ?? [] as $controlId) {
                if (Control::whereKey($controlId)->exists()) {
                    DB::table('control_obligation')->insertOrIgnore(['obligation_id' => $o['id'], 'control_id' => $controlId]);
                }
            }
        }

        foreach ($this->data('regulatory_reports') as $r) {
            $this->make(RegulatoryReport::class, [
                'id' => $r['id'], 'name' => $r['name'], 'regulator' => $r['regulator'], 'frequency' => $r['frequency'],
                'due_at' => $r['dueAt'], 'automated' => $r['automated'], 'prepared_at' => $r['preparedAt'],
                'submitted_at' => $r['submittedAt'], 'submitted_by_id' => $r['submittedById'], 'reference' => $r['reference'],
                'owner_id' => $r['ownerId'], 'state' => $r['state'],
            ]);
        }

        foreach ($this->data('policies') as $p) {
            $this->make(Policy::class, [
                'id' => $p['id'], 'ref' => $p['ref'], 'title' => $p['title'], 'summary' => $p['summary'], 'owner_id' => $p['ownerId'],
                'version' => $p['version'], 'status' => $p['status'], 'jurisdiction' => $p['jurisdiction'], 'frameworks' => $p['frameworks'],
                'review_date' => $p['reviewDate'], 'approved_by_id' => $p['approvedById'], 'approved_at' => $p['approvedAt'],
                'ack_count' => $p['ackCount'], 'ack_target' => $p['ackTarget'], 'created_at' => $p['createdAt'],
                'risk_ids' => $p['riskIds'] ?? [], 'control_ids' => $p['controlIds'] ?? [], 'obligation_ids' => $p['obligationIds'] ?? [],
            ]);
        }
    }

    private function assurance(): void
    {
        foreach ($this->data('assurance_activities') as $a) {
            $activity = $this->make(AssuranceActivity::class, [
                'id' => $a['id'], 'line' => $a['line'], 'provider' => $a['provider'], 'title' => $a['title'],
                'activity_type' => $a['activityType'], 'planned_start' => $a['plannedStart'], 'planned_end' => $a['plannedEnd'],
                'status' => $a['status'], 'rating' => $a['rating'], 'owner_id' => $a['ownerId'],
            ]);
            $activity->controls()->sync(Control::whereIn('id', $a['controlIds'] ?? [])->pluck('id'));
        }

        foreach ($this->data('audit_engagements') as $e) {
            $this->make(AuditEngagement::class, [
                'id' => $e['id'], 'ref' => $e['ref'], 'title' => $e['title'], 'scope' => $e['scope'],
                'business_unit_id' => $this->unit($e['businessUnit']), 'lead_id' => $e['leadId'], 'status' => $e['status'],
                'planned_start' => $e['plannedStart'], 'planned_end' => $e['plannedEnd'], 'rating' => $e['rating'],
            ]);
        }

        foreach ($this->data('audit_findings') as $f) {
            if (! AuditEngagement::whereKey($f['engagementId'])->exists()) {
                continue;
            }
            $this->make(AuditFinding::class, [
                'id' => $f['id'], 'ref' => $f['ref'], 'audit_engagement_id' => $f['engagementId'], 'title' => $f['title'],
                'rating' => $f['rating'], 'owner_id' => $f['ownerId'], 'business_unit_id' => $this->unit($f['businessUnit']),
                'management_response' => $f['managementResponse'], 'due_at' => $f['dueAt'], 'status' => $f['status'],
                'closed_at' => $f['closedAt'], 'closure_evidence' => $f['closureEvidence'],
            ]);
        }

        foreach ($this->data('csa_submissions') as $s) {
            $this->make(CsaSubmission::class, [
                'id' => $s['id'], 'control_id' => $s['controlId'], 'business_unit_id' => $this->unit($s['businessUnit']),
                'period' => $s['period'], 'due_at' => $s['dueAt'], 'submitted_at' => $s['submittedAt'],
                'submitted_by_id' => $s['submittedById'], 'result' => $s['result'], 'comment' => $s['comment'],
            ]);
        }
    }

    private function financialCrime(): void
    {
        foreach ($this->data('customers') as $c) {
            $this->make(Customer::class, [
                'id' => $c['id'], 'ref' => $c['ref'], 'name' => $c['name'], 'type' => $c['type'], 'dob' => $c['dob'],
                'country' => $c['country'], 'business_type' => $c['businessType'], 'risk_rating' => $c['riskRating'],
                'kyc_status' => $c['kycStatus'], 'kyc_verified_at' => $c['kycVerifiedAt'], 'kyc_expires_at' => $c['kycExpiresAt'],
                'pep' => $c['pep'], 'sanctions_status' => $c['sanctionsStatus'], 'adverse_media' => $c['adverseMedia'],
                'edd_status' => $c['eddStatus'], 'edd_completed_at' => $c['eddCompletedAt'],
                'business_unit_id' => $this->unit($c['businessUnit']), 'created_at' => $c['createdAt'],
            ]);
        }

        foreach ($this->data('transactions') as $t) {
            if (! Customer::whereKey($t['customerId'])->exists()) {
                continue;
            }
            $this->make(Transaction::class, [
                'id' => $t['id'], 'ref' => $t['ref'], 'customer_id' => $t['customerId'], 'amount' => $t['amount'],
                'currency' => $t['currency'], 'direction' => $t['direction'], 'counterparty' => $t['counterparty'],
                'counterparty_country' => $t['counterpartyCountry'], 'occurred_at' => $t['at'], 'screening_status' => $t['screeningStatus'],
            ]);
        }

        foreach ($this->data('aml_cases') as $c) {
            $this->make(AmlCase::class, [
                'id' => $c['id'], 'ref' => $c['ref'], 'customer_id' => $c['customerId'],
                'transaction_id' => $c['transactionId'] && Transaction::whereKey($c['transactionId'])->exists() ? $c['transactionId'] : null,
                'alert_id' => $c['alertId'] && Alert::whereKey($c['alertId'])->exists() ? $c['alertId'] : null,
                'type' => $c['type'], 'score' => $c['score'], 'score_factors' => $c['scoreFactors'], 'status' => $c['status'],
                'analyst_id' => $c['analystId'], 'opened_at' => $c['openedAt'], 'sar_grounds' => $c['sarDraft'],
                'sar_decision_at' => $c['sarDecisionAt'], 'sar_submitted_at' => $c['sarSubmittedAt'],
                'nca_reference' => $c['ncaReference'], 'outcome' => $c['outcome'], 'closed_at' => $c['closedAt'],
            ]);
        }
    }

    private function operations(): void
    {
        foreach ($this->data('incidents') as $i) {
            $this->make(Incident::class, [
                'id' => $i['id'], 'ref' => $i['ref'], 'title' => $i['title'], 'description' => $i['description'],
                'type' => $i['type'], 'severity' => $i['severity'], 'status' => $i['status'],
                'business_unit_id' => $this->unit($i['businessUnit']), 'reported_by_id' => $i['reportedById'], 'owner_id' => $i['ownerId'],
                'occurred_at' => $i['occurredAt'], 'reported_at' => $i['reportedAt'], 'rca_method' => $i['rcaMethod'],
                'root_cause' => $i['rootCause'], 'notifiable' => $i['notifiable'], 'regulator' => $i['regulator'],
                'notification_due_at' => $i['notificationDueAt'], 'notified_at' => $i['notifiedAt'],
                'lessons_learned' => $i['lessonsLearned'],
                'source_alert_id' => $i['sourceAlertId'] && Alert::whereKey($i['sourceAlertId'])->exists() ? $i['sourceAlertId'] : null,
                'closed_at' => $i['closedAt'], 'closed_by_id' => $i['closedById'], 'created_at' => $i['reportedAt'],
                'risk_ids' => $i['riskIds'] ?? collect($i['risks'] ?? [])->pluck('id')->all(),
                'control_ids' => $i['controlIds'] ?? collect($i['controls'] ?? [])->pluck('id')->all(),
                'obligation_ids' => $i['obligationIds'] ?? collect($i['obligations'] ?? [])->pluck('id')->all(),
            ]);
        }

        foreach ($this->data('actions') as $a) {
            $this->make(RemediationAction::class, [
                'id' => $a['id'], 'ref' => $a['ref'], 'title' => $a['title'], 'source_type' => $a['sourceType'],
                'source_id' => $a['sourceId'], 'owner_id' => $a['ownerId'], 'due_at' => $a['dueAt'], 'status' => $a['status'],
                'completed_at' => $a['completedAt'], 'evidence_note' => $a['evidenceNote'],
            ]);
        }

        foreach ($this->data('suppliers') as $s) {
            $this->make(Supplier::class, [
                'id' => $s['id'], 'ref' => $s['ref'], 'name' => $s['name'], 'services' => $s['services'], 'owner_id' => $s['ownerId'],
                'country' => $s['country'], 'tier' => $s['tier'], 'data_access' => $s['dataAccess'], 'annual_spend' => $s['annualSpend'],
                'dd_status' => $s['ddStatus'], 'questionnaire_score' => $s['questionnaireScore'], 'sanctions_status' => $s['sanctionsStatus'],
                'monitoring_flags' => $s['monitoringFlags'], 'status' => $s['status'], 'last_review_at' => $s['lastReviewAt'],
                'next_review_at' => $s['nextReviewAt'], 'contract_renewal_at' => $s['contractRenewalAt'], 'dpa_in_place' => $s['dpaInPlace'],
            ]);
        }

        foreach ($this->data('esg_metrics') as $m) {
            $this->make(EsgMetric::class, [
                'id' => $m['id'], 'framework' => $m['framework'], 'pillar' => $m['pillar'], 'name' => $m['name'],
                'unit' => trim((string) $m['unit']) ?: null, 'value' => $m['value'], 'target' => $m['target'],
                'lower_is_better' => $m['lowerIsBetter'], 'period' => $m['period'], 'evidence_note' => $m['evidenceNote'],
                'owner_id' => $m['ownerId'] ?? 1,
            ]);
        }
    }
}
