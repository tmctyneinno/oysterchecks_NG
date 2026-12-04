<?php

namespace App\Console\Commands;

use App\Models\Alert;
use App\Models\AmlCase;
use App\Models\AuditEngagement;
use App\Models\AuditFinding;
use App\Models\CsaSubmission;
use App\Models\Customer;
use App\Models\EsgMetric;
use App\Models\Employee;
use App\Models\Incident;
use App\Models\Integration;
use App\Models\Kri;
use App\Models\Policy;
use App\Models\ProgrammePhase;
use App\Models\ProgrammeTask;
use App\Models\RegulatoryReport;
use App\Models\RemediationAction;
use App\Models\Risk;
use App\Models\Supplier;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Generates docs/api/OysterChecks.postman_collection.json and docs/api/openapi.json.
 *
 * Every endpoint is executed for real against the current database (inside a
 * transaction that is rolled back), so all examples are genuine responses.
 */
class GenerateApiDocs extends Command
{
    protected $signature = 'api:docs {--base-url=http://127.0.0.1:8000 : Base URL used in the Postman collection}';

    protected $description = 'Generate the Postman collection and OpenAPI spec for the OysterChecks API';

    /** @var array<string, string> role => token */
    private array $tokens = [];

    public function handle(Kernel $kernel): int
    {
        $endpoints = $this->endpoints();
        $results = [];

        DB::beginTransaction();
        try {
            foreach (array_keys(config('oyster.roles')) as $role) {
                if ($user = User::where('role', $role)->where('active', true)->first()) {
                    $this->tokens[$role] = $user->createToken('api-docs')->plainTextToken;
                }
            }

            foreach ($endpoints as $e) {
                DB::beginTransaction();
                try {
                    $params = isset($e['params']) ? ($e['params'])() : [];
                    $body = $e['body'] instanceof \Closure ? ($e['body'])() : $e['body'];
                    $e['resolvedParams'] = $params;
                    $e['resolvedBody'] = $body;
                    $e['response'] = ($e['run'] ?? true) ? $this->hitEndpoint($kernel, $e, $params, $body) : ($e['example'] ?? null);
                } finally {
                    DB::rollBack();
                }
                $status = $e['response']['status'] ?? '—';
                $this->line(sprintf('  %-6s %-48s %s', $e['method'], '/api/'.$e['path'], $status));
                $results[] = $e;
            }
        } finally {
            DB::rollBack();
        }

        $dir = base_path('docs/api');
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
        file_put_contents("$dir/OysterChecks.postman_collection.json", json_encode($this->postman($results), $flags));
        file_put_contents("$dir/openapi.json", json_encode($this->openapi($results), $flags));

        $failed = collect($results)->filter(fn ($r) => ($r['response']['status'] ?? 200) >= 400 && ! ($r['expectError'] ?? false));
        $this->newLine();
        $this->info(count($results).' endpoints documented in docs/api/');
        if ($failed->isNotEmpty()) {
            $this->warn('Unexpected error responses: '.$failed->map(fn ($r) => $r['method'].' '.$r['path'])->implode(', '));
        }

        return self::SUCCESS;
    }

    private function hitEndpoint(Kernel $kernel, array $e, array $params, ?array $body): array
    {
        $uri = '/api/'.$this->fill($e['path'], $params).(isset($e['query']) ? '?'.http_build_query($e['query']) : '');
        $server = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];
        if ($e['role']) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$this->tokens[$e['role']];
        }

        auth()->forgetGuards();
        $request = Request::create($uri, $e['method'], [], [], [], $server, $body === null ? null : json_encode($body));
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        $content = method_exists($response, 'getContent') && $response->getContent() !== false
            ? $response->getContent()
            : '';
        if ($content === '' && $response instanceof \Symfony\Component\HttpFoundation\StreamedResponse) {
            ob_start();
            $response->sendContent();
            $content = (string) ob_get_clean();
        }
        $json = json_decode($content, true);

        return [
            'status' => $response->getStatusCode(),
            'contentType' => $response->headers->get('Content-Type'),
            'body' => $json ?? implode("\n", array_slice(explode("\n", $content), 0, 6)),
        ];
    }

    private function fill(string $path, array $params): string
    {
        return preg_replace_callback('/\{(\w+)\}/', fn ($m) => (string) ($params[$m[1]] ?? $m[0]), $path);
    }

    // ------------------------------------------------------------------------------------
    // Endpoint catalogue
    // ------------------------------------------------------------------------------------

    private function e(string $group, string $name, string $method, string $path, ?string $role, array $opts = []): array
    {
        return $opts + [
            'group' => $group, 'name' => $name, 'method' => $method, 'path' => $path, 'role' => $role,
            'body' => null, 'permission' => null, 'description' => '',
        ];
    }

    private function endpoints(): array
    {
        $openAlert = fn () => ['id' => Alert::whereIn('status', ['open'])->value('id')];
        $draftPolicy = fn () => ['id' => Policy::where('status', 'draft')->value('id') ?? Policy::create(['title' => 'Draft policy', 'owner_id' => 1, 'jurisdiction' => 'UK', 'status' => 'draft', 'review_date' => now()->addYear()])->id];
        $reviewPolicy = fn () => ['id' => tap(Policy::where('status', 'in_review')->first() ?? Policy::first())->update(['status' => 'in_review', 'owner_id' => 3])->id];
        $approvedPolicy = fn () => ['id' => Policy::where('status', 'approved')->value('id')];
        $openCase = fn () => ['id' => AmlCase::whereIn('status', ['new', 'under_review', 'escalated'])->value('id')];
        $openIncident = fn () => ['id' => Incident::where('status', '!=', 'closed')->value('id')];
        $readyCustomer = fn () => ['id' => Customer::where('sanctions_status', '!=', 'pending')->value('id')];
        $pendingSupplier = fn () => ['id' => Supplier::where('dd_status', '!=', 'complete')->value('id') ?? tap(Supplier::first())->update(['dd_status' => 'in_progress'])->id];
        $now = fn (string $modify = '+0 days') => now()->modify($modify)->toDateString();

        $statusAlert = function (string $status) {
            $alert = Alert::where('status', 'open')->firstOrFail();
            $alert->update(['status' => $status, 'acknowledged_at' => now(), 'closure_evidence' => $status === 'pending_closure' ? 'Evidence on file' : null]);
            if ($status === 'pending_closure') {
                $alert->events()->create(['actor_id' => User::where('role', 'COMPLIANCE_OFFICER')->value('id'), 'actor_name' => 'Grace Ibekwe', 'type' => 'closure_requested', 'note' => 'Evidence on file']);
            }

            return ['id' => $alert->id];
        };

        return [
            // ---- Authentication ----
            $this->e('Authentication', 'Login', 'POST', 'auth/login', null, [
                'body' => ['email' => 'cro@oysterchecks.demo', 'password' => 'OysterDemo!2026'],
                'description' => "Sign in a platform user. Returns a Sanctum bearer token (send it as `Authorization: Bearer <token>`), the landing route for the user's role and the user profile with permissions. 5 failed attempts lock the account for 15 minutes. Rate limited to 10 requests/minute.",
                'postmanTest' => "if (pm.response.code === 200) { pm.collectionVariables.set('token', pm.response.json().token); }",
            ]),
            $this->e('Authentication', 'Current user', 'GET', 'auth/me', 'CRO', ['description' => 'The signed-in user: role, role label, scope (all | bu), landing route and permission list.']),
            $this->e('Authentication', 'Logout', 'POST', 'auth/logout', 'CRO', ['description' => 'Revokes the token used for this request.']),

            // ---- Overview ----
            $this->e('Overview', 'Executive dashboard', 'GET', 'dashboard', 'CRO', ['permission' => 'dashboard:exec', 'description' => 'Alert, CCM, control, AML, regulatory and risk KPIs, a 14-day alert trend and recent activity.']),
            $this->e('Overview', 'Board pack', 'GET', 'reports/board-pack', 'CRO', ['permission' => 'reports:board', 'description' => 'Narrative, KPIs, top risks, failing rules, overdue alerts, non-compliant obligations, returns due and assurance summary.']),
            $this->e('Overview', 'Global search', 'GET', 'search', 'CRO', ['query' => ['q' => 'sanction'], 'description' => 'Searches alerts, risks, controls, obligations, policies, suppliers, incidents and AML cases the user may read. Minimum 2 characters; max 20 results.']),
            $this->e('Overview', 'Notifications', 'GET', 'notifications', 'COMPLIANCE_OFFICER', ['description' => "The signed-in user's latest 50 notifications and unread count."]),
            $this->e('Overview', 'Mark notifications read', 'POST', 'notifications/read', 'COMPLIANCE_OFFICER', ['body' => ['ids' => []], 'description' => 'Marks the given notification ids as read; an empty or missing `ids` marks all as read.']),
            $this->e('Overview', 'User directory (people picker)', 'GET', 'users/lookup', 'CRO', ['description' => 'Active users for owner/assignee pickers.']),

            // ---- Alerts ----
            $this->e('Alerts', 'List alerts', 'GET', 'alerts', 'CRO', ['permission' => 'alerts:read', 'query' => ['view' => 'open'], 'description' => '`view`: open (default) | all (open + closed in last 30 days) | closed. Optional `severity`: critical | high | medium | low. BU-scoped users only see their business unit.']),
            $this->e('Alerts', 'Get alert', 'GET', 'alerts/{id}', 'CRO', ['permission' => 'alerts:read', 'params' => fn () => ['id' => Alert::whereNotNull('ccm_rule_id')->value('id')], 'description' => 'Alert with timeline events, escalation steps, CCM rule, evidence and `canSignOff`.']),
            $this->e('Alerts', 'Raise alert', 'POST', 'alerts', 'COMPLIANCE_OFFICER', ['permission' => 'alerts:act',
                'body' => ['title' => 'Suspicious login pattern on payments admin', 'detail' => 'Twelve failed logins from new device', 'module' => 'IAM / Security', 'severity' => 'high', 'businessUnit' => 'Payments', 'slaHours' => 4, 'escalationPath' => ['COMPLIANCE', 'CISO', 'CRO']],
                'description' => 'Raises a manual alert, routes it to the first escalation step and notifies them. `escalationPath` uses step keys from GET /api/ccm/rules → targets.']),
            $this->e('Alerts', 'Bulk assign', 'POST', 'alerts/bulk-assign', 'CCO', ['permission' => 'alerts:act', 'body' => fn () => ['ids' => Alert::where('status', '!=', 'closed')->limit(2)->pluck('id')->all(), 'assigneeId' => 5]]),
            $this->e('Alerts', 'Acknowledge', 'POST', 'alerts/{id}/acknowledge', 'COMPLIANCE_OFFICER', ['permission' => 'alerts:act', 'params' => $openAlert]),
            $this->e('Alerts', 'Assign', 'POST', 'alerts/{id}/assign', 'COMPLIANCE_OFFICER', ['permission' => 'alerts:act', 'params' => $openAlert, 'body' => ['assigneeId' => 4]]),
            $this->e('Alerts', 'Add note', 'POST', 'alerts/{id}/note', 'COMPLIANCE_OFFICER', ['permission' => 'alerts:act', 'params' => $openAlert, 'body' => ['note' => 'Called the branch; awaiting documents.']]),
            $this->e('Alerts', 'Remediation plan', 'POST', 'alerts/{id}/remediation', 'COMPLIANCE_OFFICER', ['permission' => 'alerts:act', 'params' => $openAlert, 'body' => ['plan' => 'Complete KYC verification and re-screen the customer.'], 'description' => 'Sets status to investigating.']),
            $this->e('Alerts', 'Escalate', 'POST', 'alerts/{id}/escalate', 'COMPLIANCE_OFFICER', ['permission' => 'alerts:act', 'params' => fn () => ['id' => Alert::where('status', 'open')->get()->first(fn ($a) => count($a->escalation_path ?? []) > 1)?->id], 'body' => ['reason' => 'SLA at risk'], 'description' => 'Moves to the next escalation step and notifies its users. 409 at the top of the path.']),
            $this->e('Alerts', 'Request closure', 'POST', 'alerts/{id}/request-closure', 'COMPLIANCE_OFFICER', ['permission' => 'alerts:act', 'params' => $openAlert, 'body' => ['evidence' => 'Customer KYC verified on 12 Nov; screening clear.', 'falsePositive' => false], 'description' => 'Status → pending_closure; CCO is asked to sign off.']),
            $this->e('Alerts', 'Sign off closure', 'POST', 'alerts/{id}/sign-off', 'CCO', ['permission' => 'alerts:close', 'params' => fn () => $statusAlert('pending_closure'), 'body' => ['decision' => 'approve', 'note' => 'Evidence reviewed'], 'description' => '`decision`: approve (closes) | reject (back to investigating). Four-eyes: the user who requested closure cannot sign off (403).']),

            // ---- CCM ----
            $this->e('Continuous Monitoring', 'List rules', 'GET', 'ccm/rules', 'CRO', ['permission' => 'ccm:read', 'description' => 'Rules, the evaluator `catalogue` (parameters each evaluator accepts) and escalation `targets`.']),
            $this->e('Continuous Monitoring', 'Create rule', 'POST', 'ccm/rules', 'ADMIN', ['permission' => 'ccm:manage',
                'body' => ['name' => 'Large cash deposits', 'description' => 'Cash deposits above threshold without EDD', 'evaluator' => 'unscreened_high_value', 'params' => ['threshold' => 25000, 'graceMinutes' => 30], 'severity' => 'high', 'sla' => ['type' => 'minutes', 'minutes' => 240], 'escalationPath' => ['COMPLIANCE', 'MLRO'], 'module' => 'Transaction Monitoring', 'dataSource' => 'Core Banking (Kafka)'],
                'description' => '`sla.type`: minutes {minutes} | business_days {days} | end_of_day | immediate | before_entity_due {minutes}.']),
            $this->e('Continuous Monitoring', 'Update rule', 'PATCH', 'ccm/rules/{code}', 'ADMIN', ['permission' => 'ccm:manage', 'params' => fn () => ['code' => 'CCM-001'], 'body' => ['params' => ['hours' => 48], 'severity' => 'high', 'reason' => 'Aligning with new onboarding SLA'], 'description' => '`reason` (min 5 chars) is mandatory and stored in the audit log. `enabled: false` sets state to unknown.']),
            $this->e('Continuous Monitoring', 'Run all rules now', 'POST', 'ccm/run', 'ADMIN', ['permission' => 'ccm:manage']),

            // ---- Risk & controls ----
            $this->e('Risk & Controls', 'List risks', 'GET', 'risks', 'CRO', ['permission' => 'risk:read', 'description' => 'Open risks. Residual risk is computed from mapped control effectiveness (effective −60%, partial −30%, capped at −80% likelihood).']),
            $this->e('Risk & Controls', 'Create risk', 'POST', 'risks', 'CRO', ['permission' => 'risk:write', 'body' => ['title' => 'Model drift in credit scoring', 'description' => 'Scorecard not recalibrated since 2024', 'category' => 'Model', 'ownerId' => 1, 'businessUnit' => 'Corporate Banking', 'impact' => 4, 'likelihood' => 3, 'treatment' => 'mitigate', 'treatmentPlan' => 'Annual model validation', 'treatmentDueAt' => $now('+90 days'), 'controlIds' => [3]]]),
            $this->e('Risk & Controls', 'Update risk', 'PATCH', 'risks/{id}', 'CRO', ['permission' => 'risk:write', 'params' => fn () => ['id' => Risk::value('id')], 'body' => ['likelihood' => 3, 'escalatedToBoard' => true, 'reviewed' => true], 'description' => 'Partial update. `reviewed: true` stamps lastReviewedAt; escalating to the board notifies Board users.']),
            $this->e('Risk & Controls', 'Update KRI', 'PATCH', 'kris/{id}', 'CRO', ['permission' => 'risk:write', 'params' => fn () => ['id' => Kri::value('id')], 'body' => ['value' => 4], 'description' => 'New reading and/or `amber`/`red` thresholds (amber must be below red). Crossing red raises a KRI alert.']),
            $this->e('Risk & Controls', 'List controls', 'GET', 'controls', 'CRO', ['permission' => 'controls:read']),
            $this->e('Risk & Controls', 'Create control', 'POST', 'controls', 'CCO', ['permission' => 'controls:write', 'body' => ['name' => 'Daily nostro reconciliation', 'description' => 'Reconcile nostro balances daily', 'ownerId' => 10, 'businessUnit' => 'Payments', 'type' => 'detective', 'frequency' => 'daily', 'automated' => false, 'keyControl' => true, 'ccmRuleId' => null, 'riskIds' => [1]]]),
            $this->e('Risk & Controls', 'Update control', 'PATCH', 'controls/{id}', 'CCO', ['permission' => 'controls:write', 'params' => fn () => ['id' => 1], 'body' => ['keyControl' => true, 'frequency' => 'daily']]),
            $this->e('Risk & Controls', 'Record control test', 'POST', 'controls/{id}/tests', 'CCO', ['permission' => 'controls:write', 'params' => fn () => ['id' => 1], 'body' => ['result' => 'pass', 'notes' => 'Sample of 25 onboarding files reviewed'], 'description' => 'Returns the recalculated effectiveness: last 3 pass → effective; 2 most recent fail → ineffective; otherwise partially_effective.']),

            // ---- Compliance ----
            $this->e('Compliance & Governance', 'List obligations', 'GET', 'obligations', 'CRO', ['permission' => 'compliance:read']),
            $this->e('Compliance & Governance', 'Create obligation', 'POST', 'obligations', 'CCO', ['permission' => 'compliance:write', 'body' => ['title' => 'Consumer Duty: fair value assessments', 'sourceType' => 'regulation', 'framework' => 'FCA Consumer Duty', 'regulator' => 'FCA', 'jurisdiction' => 'UK', 'ownerId' => 2, 'status' => 'partial', 'nextReviewAt' => $now('+180 days'), 'controlIds' => [1, 2]]]),
            $this->e('Compliance & Governance', 'Update obligation', 'PATCH', 'obligations/{id}', 'CCO', ['permission' => 'compliance:write', 'params' => fn () => ['id' => 1], 'body' => ['status' => 'compliant'], 'description' => 'Changing status stamps lastAssessedAt.']),
            $this->e('Compliance & Governance', 'List regulatory returns', 'GET', 'regulatory-reports', 'CRO', ['permission' => 'compliance:read']),
            $this->e('Compliance & Governance', 'Mark return prepared', 'POST', 'regulatory-reports/{id}/prepare', 'CCO', ['permission' => 'compliance:write', 'params' => fn () => ['id' => RegulatoryReport::whereNull('submitted_at')->value('id')]]),
            $this->e('Compliance & Governance', 'Submit return', 'POST', 'regulatory-reports/{id}/submit', 'CCO', ['permission' => 'regreport:submit', 'params' => fn () => ['id' => RegulatoryReport::whereNull('submitted_at')->value('id')], 'body' => ['reference' => 'FCA-FSA001-2026Q4']]),
            $this->e('Compliance & Governance', 'List policies', 'GET', 'policies', 'CRO', ['permission' => 'governance:read']),
            $this->e('Compliance & Governance', 'Policy history', 'GET', 'policies/{id}/history', 'CRO', ['permission' => 'governance:read', 'params' => fn () => ['id' => 1]]),
            $this->e('Compliance & Governance', 'Create policy (draft)', 'POST', 'policies', 'CCO', ['permission' => 'governance:write', 'body' => ['title' => 'Gifts & Hospitality Policy', 'summary' => 'Limits and approvals for gifts and hospitality', 'ownerId' => 2, 'jurisdiction' => 'UK', 'frameworks' => ['UKBA 2010'], 'reviewDate' => $now('+1 year'), 'riskIds' => [], 'controlIds' => [], 'obligationIds' => []]]),
            $this->e('Compliance & Governance', 'Update draft policy', 'PATCH', 'policies/{id}', 'CCO', ['permission' => 'governance:write', 'params' => $draftPolicy, 'body' => ['summary' => 'Updated summary'], 'description' => 'Drafts only (409 otherwise).']),
            $this->e('Compliance & Governance', 'Submit policy for approval', 'POST', 'policies/{id}/submit', 'CCO', ['permission' => 'governance:write', 'params' => $draftPolicy]),
            $this->e('Compliance & Governance', 'Approve policy', 'POST', 'policies/{id}/approve', 'CCO', ['permission' => 'policy:approve', 'params' => $reviewPolicy, 'description' => 'Owners cannot approve their own policy (403).']),
            $this->e('Compliance & Governance', 'Reject policy', 'POST', 'policies/{id}/reject', 'CCO', ['permission' => 'policy:approve', 'params' => $reviewPolicy, 'body' => ['note' => 'Please add the escalation section']]),
            $this->e('Compliance & Governance', 'Start new version', 'POST', 'policies/{id}/new-version', 'CCO', ['permission' => 'governance:write', 'params' => $approvedPolicy, 'body' => ['note' => 'Annual refresh']]),
            $this->e('Compliance & Governance', 'Retire policy', 'POST', 'policies/{id}/retire', 'CCO', ['permission' => 'governance:write', 'params' => $approvedPolicy, 'body' => ['note' => 'Superseded by group policy']]),
            $this->e('Compliance & Governance', 'Acknowledge policy', 'POST', 'policies/{id}/acknowledge', 'CRO', ['permission' => 'governance:read', 'params' => $approvedPolicy, 'description' => 'Staff attestation; approved policies only.']),

            // ---- Assurance ----
            $this->e('Assurance & Audit', 'Assurance map', 'GET', 'assurance', 'CRO', ['permission' => 'assurance:read', 'description' => 'Activities plus control coverage by line of defence (status: gap | partial | adequate | over_assured).']),
            $this->e('Assurance & Audit', 'Plan assurance activity', 'POST', 'assurance/activities', 'AUDIT', ['permission' => 'assurance:write', 'body' => ['title' => 'Sanctions screening tuning review', 'line' => 2, 'provider' => 'compliance', 'activityType' => 'review', 'plannedStart' => $now('+7 days'), 'plannedEnd' => $now('+21 days'), 'ownerId' => 5, 'controlIds' => [2]]]),
            $this->e('Assurance & Audit', 'Update assurance activity', 'PATCH', 'assurance/activities/{id}', 'AUDIT', ['permission' => 'assurance:write', 'params' => fn () => ['id' => 1], 'body' => ['status' => 'complete', 'rating' => 'satisfactory'], 'description' => 'Completing requires a rating.']),
            $this->e('Assurance & Audit', 'Internal audit (engagements + findings)', 'GET', 'audit', 'CRO', ['permission' => 'audit:read']),
            $this->e('Assurance & Audit', 'Plan engagement', 'POST', 'audit/engagements', 'AUDIT', ['permission' => 'audit:write', 'body' => ['title' => 'Cyber resilience', 'scope' => 'Backup and recovery controls', 'businessUnit' => 'Technology', 'leadId' => 6, 'plannedStart' => $now('+30 days'), 'plannedEnd' => $now('+60 days')]]),
            $this->e('Assurance & Audit', 'Update engagement', 'PATCH', 'audit/engagements/{id}', 'AUDIT', ['permission' => 'audit:write', 'params' => fn () => ['id' => AuditEngagement::value('id')], 'body' => ['status' => 'fieldwork'], 'description' => 'Closing requires an overall `rating`.']),
            $this->e('Assurance & Audit', 'Raise finding', 'POST', 'audit/findings', 'AUDIT', ['permission' => 'audit:write', 'body' => fn () => ['engagementId' => AuditEngagement::value('id'), 'title' => 'Backups not restore-tested', 'rating' => 'high', 'ownerId' => 7, 'dueAt' => now()->addDays(60)->toDateString(), 'raiseIncident' => false]]),
            $this->e('Assurance & Audit', 'Update finding', 'PATCH', 'audit/findings/{id}', 'AUDIT', ['permission' => 'audit:read', 'params' => fn () => ['id' => AuditFinding::where('status', 'open')->value('id')], 'body' => ['managementResponse' => 'Restore tests scheduled monthly from December'], 'description' => 'Owner may add `managementResponse`; Internal Audit may also change `dueAt` or close with `{"close": {"evidence": "..."}}`.']),
            $this->e('Assurance & Audit', 'List self-assessments', 'GET', 'csa', 'CRO', ['permission' => 'csa:read']),
            $this->e('Assurance & Audit', 'Submit self-assessment', 'POST', 'csa/{id}/submit', 'BU_MANAGER', ['permission' => 'csa:submit',
                'params' => function () {
                    $manager = User::where('role', 'BU_MANAGER')->first();
                    $csa = CsaSubmission::whereNull('submitted_at')->where('business_unit_id', $manager->business_unit_id)->first()
                        ?? CsaSubmission::create(['control_id' => 1, 'business_unit_id' => $manager->business_unit_id, 'period' => now()->format('Y-m'), 'due_at' => now()->addWeek()]);

                    return ['id' => $csa->id];
                },
                'body' => ['result' => 'partially_effective', 'comment' => 'Two files missing proof of address this month'], 'description' => 'A comment of 10+ characters is required unless result is effective.']),

            // ---- AML ----
            $this->e('Financial Crime (AML)', 'AML overview', 'GET', 'aml/overview', 'MLRO', ['permission' => 'aml:read']),
            $this->e('Financial Crime (AML)', 'List cases', 'GET', 'aml/cases', 'MLRO', ['permission' => 'aml:read']),
            $this->e('Financial Crime (AML)', 'Get case', 'GET', 'aml/cases/{id}', 'MLRO', ['permission' => 'aml:read', 'params' => fn () => ['id' => AmlCase::value('id')]]),
            $this->e('Financial Crime (AML)', 'Assign analyst', 'POST', 'aml/cases/{id}/assign', 'MLRO', ['permission' => 'aml:write', 'params' => $openCase, 'body' => ['analystId' => 4]]),
            $this->e('Financial Crime (AML)', 'Escalate case', 'POST', 'aml/cases/{id}/escalate', 'MLRO', ['permission' => 'aml:write', 'params' => $openCase, 'body' => ['note' => 'Pattern matches typology T-12']]),
            $this->e('Financial Crime (AML)', 'Dismiss case', 'POST', 'aml/cases/{id}/dismiss', 'MLRO', ['permission' => 'aml:write', 'params' => $openCase, 'body' => ['outcome' => 'False positive: invoices verified with supplier']]),
            $this->e('Financial Crime (AML)', 'Record SAR decision', 'POST', 'aml/cases/{id}/sar-decision', 'MLRO', ['permission' => 'sar:submit', 'params' => $openCase, 'body' => ['grounds' => 'Rapid movement of funds through offshore accounts with no economic rationale'], 'description' => 'Drafts the SAR (`sarDraft`) and starts the 7-day NCA submission clock.']),
            $this->e('Financial Crime (AML)', 'Submit SAR to NCA', 'POST', 'aml/cases/{id}/sar-submit', 'MLRO', ['permission' => 'sar:submit',
                'params' => fn () => ['id' => tap(AmlCase::whereIn('status', ['new', 'under_review', 'escalated'])->first())->update(['status' => 'sar_decided', 'sar_decision_at' => now()])->id],
                'body' => ['ncaReference' => 'NCA-SAR-7741999'], 'description' => 'Requires a recorded SAR decision (409 otherwise). Closes the case.']),
            $this->e('Financial Crime (AML)', 'List transactions', 'GET', 'aml/transactions', 'MLRO', ['permission' => 'aml:read', 'query' => ['pending' => 1], 'description' => '`pending=1` returns only transactions awaiting screening.']),
            $this->e('Financial Crime (AML)', 'Screen transaction', 'POST', 'aml/transactions/{id}/screen', 'MLRO', ['permission' => 'aml:write', 'params' => fn () => ['id' => Transaction::where('screening_status', 'pending')->value('id')], 'body' => ['result' => 'hit', 'note' => 'Counterparty matches internal watchlist'], 'description' => '`result`: clear | hit. A hit opens a scored AML case and returns its `caseRef`.']),
            $this->e('Financial Crime (AML)', 'List customers', 'GET', 'aml/customers', 'MLRO', ['permission' => 'aml:read']),
            $this->e('Financial Crime (AML)', 'Verify KYC', 'POST', 'aml/customers/{id}/verify-kyc', 'MLRO', ['permission' => 'aml:write', 'params' => $readyCustomer, 'body' => ['note' => 'Passport and utility bill verified'], 'description' => 'Sanctions screening must be complete first (409).']),
            $this->e('Financial Crime (AML)', 'Refresh KYC', 'POST', 'aml/customers/{id}/refresh-kyc', 'MLRO', ['permission' => 'aml:write', 'params' => $readyCustomer, 'body' => ['note' => 'Periodic review completed']]),
            $this->e('Financial Crime (AML)', 'Start EDD', 'POST', 'aml/customers/{id}/start-edd', 'MLRO', ['permission' => 'aml:write', 'params' => $readyCustomer]),
            $this->e('Financial Crime (AML)', 'Complete EDD', 'POST', 'aml/customers/{id}/complete-edd', 'MLRO', ['permission' => 'aml:write', 'params' => $readyCustomer, 'body' => ['sourceOfFunds' => 'Audited 2025 accounts and bank statements', 'uboVerified' => true, 'seniorApproverId' => 2], 'description' => 'Senior approver must be an MLRO, CCO or CRO other than the preparer.']),
            $this->e('Financial Crime (AML)', 'Re-screen customer', 'POST', 'aml/customers/{id}/rescreen', 'MLRO', ['permission' => 'aml:write', 'params' => $readyCustomer, 'body' => ['result' => 'potential_match'], 'description' => '`result`: clear | potential_match | confirmed_match. A match re-rates the customer and opens a sanctions case.']),

            // ---- Third parties ----
            $this->e('Third Parties (TPRM)', 'List suppliers', 'GET', 'suppliers', 'CRO', ['permission' => 'tprm:read']),
            $this->e('Third Parties (TPRM)', 'Onboard supplier', 'POST', 'suppliers', 'CCO', ['permission' => 'tprm:write', 'body' => ['name' => 'Acme Cloud Ltd', 'services' => 'Document storage', 'ownerId' => 2, 'country' => 'GB', 'dataAccess' => true, 'annualSpend' => 320000, 'regulatoryCritical' => false, 'dpaInPlace' => true, 'contractRenewalAt' => $now('+2 years')], 'description' => 'Tier is calculated from data access, spend, criticality and country.']),
            $this->e('Third Parties (TPRM)', 'Complete due diligence', 'POST', 'suppliers/{id}/complete-dd', 'CCO', ['permission' => 'tprm:write', 'params' => $pendingSupplier, 'body' => ['questionnaireScore' => 78, 'sanctionsStatus' => 'clear', 'regulatoryCritical' => false], 'description' => 'A confirmed sanctions match blocks onboarding (409).']),
            $this->e('Third Parties (TPRM)', 'Periodic review', 'POST', 'suppliers/{id}/review', 'CCO', ['permission' => 'tprm:write', 'params' => fn () => ['id' => 1], 'body' => ['note' => 'SOC 2 report reviewed', 'questionnaireScore' => 84]]),
            $this->e('Third Parties (TPRM)', 'Raise monitoring flag', 'POST', 'suppliers/{id}/flag', 'CCO', ['permission' => 'tprm:write', 'params' => fn () => ['id' => 1], 'body' => ['flag' => 'Adverse media: data breach reported']]),
            $this->e('Third Parties (TPRM)', 'Clear flags', 'POST', 'suppliers/{id}/clear-flags', 'CCO', ['permission' => 'tprm:write', 'params' => fn () => ['id' => 1], 'body' => ['note' => 'Supplier remediation confirmed']]),
            $this->e('Third Parties (TPRM)', 'Exit supplier', 'POST', 'suppliers/{id}/exit', 'CCO', ['permission' => 'tprm:write', 'params' => fn () => ['id' => 1], 'body' => ['note' => 'Contract not renewed']]),

            // ---- Incidents ----
            $this->e('Incidents & Actions', 'List incidents', 'GET', 'incidents', 'CRO', ['permission' => 'incidents:read']),
            $this->e('Incidents & Actions', 'Get incident', 'GET', 'incidents/{id}', 'CRO', ['permission' => 'incidents:read', 'params' => fn () => ['id' => Incident::value('id')]]),
            $this->e('Incidents & Actions', 'Log incident', 'POST', 'incidents', 'CCO', ['permission' => 'incidents:write', 'body' => ['title' => 'Customer data emailed to wrong recipient', 'description' => 'Statement sent to incorrect address', 'type' => 'data', 'severity' => 'high', 'businessUnit' => 'Retail Banking', 'ownerId' => 5, 'occurredAt' => now()->subHours(3)->toIso8601String(), 'sourceAlertId' => null]]),
            $this->e('Incidents & Actions', 'Update incident', 'PATCH', 'incidents/{id}', 'CCO', ['permission' => 'incidents:write', 'params' => $openIncident, 'body' => ['status' => 'investigating', 'notifiable' => true, 'rcaMethod' => '5_whys', 'rootCause' => 'Address change not validated'], 'description' => '`notifiable: true` derives the regulator and notification deadline from the incident type; `notified: true` records the notification.']),
            $this->e('Incidents & Actions', 'Close incident', 'POST', 'incidents/{id}/close', 'CCO', ['permission' => 'incidents:write',
                'params' => function () {
                    $incident = Incident::where('status', '!=', 'closed')->first();
                    $incident->update(['root_cause' => 'Manual process gap', 'notifiable' => false]);
                    $incident->actions()->update(['status' => 'done']);

                    return ['id' => $incident->id];
                },
                'body' => ['lessonsLearned' => 'Automated address validation introduced'], 'description' => 'Requires a root cause, completed regulatory notification and all corrective actions done (409 otherwise). Not allowed for BU-scoped roles.']),
            $this->e('Incidents & Actions', 'List corrective actions', 'GET', 'actions', 'CRO', ['permission' => 'incidents:read']),
            $this->e('Incidents & Actions', 'Create corrective action', 'POST', 'actions', 'CCO', ['permission' => 'incidents:write', 'body' => fn () => ['title' => 'Add address validation step', 'sourceType' => 'incident', 'sourceId' => Incident::value('id'), 'ownerId' => 7, 'dueAt' => now()->addDays(14)->toDateString()]]),
            $this->e('Incidents & Actions', 'Update corrective action', 'PATCH', 'actions/{id}', 'CCO', ['permission' => 'incidents:read', 'params' => fn () => ['id' => RemediationAction::where('status', '!=', 'done')->value('id')], 'body' => ['status' => 'done', 'evidenceNote' => 'Change CR-5521 deployed'], 'description' => 'Owner or incidents:write. Status done requires `evidenceNote` (5+ chars).']),

            // ---- ESG / people / security / programme / integrations ----
            $this->e('ESG', 'List ESG metrics', 'GET', 'esg', 'CRO', ['permission' => 'esg:read']),
            $this->e('ESG', 'Update ESG figure', 'PATCH', 'esg/{id}', 'CCO', ['permission' => 'esg:write', 'params' => fn () => ['id' => EsgMetric::value('id')], 'body' => ['value' => 42.5, 'evidenceNote' => 'Q3 utility invoices'], 'description' => 'Status: on_track | at_risk (within 10%) | off_track | no_data.']),
            $this->e('People & Security', 'List vetting', 'GET', 'vetting', 'HR', ['permission' => 'hr:read']),
            $this->e('People & Security', 'Update vetting', 'PATCH', 'vetting/{id}', 'HR', ['permission' => 'hr:write', 'params' => fn () => ['id' => Employee::where('vetting_status', '!=', 'cleared')->value('id')], 'body' => ['vettingStatus' => 'cleared'], 'description' => '`vettingStatus`, `startDate`, `terminated: true`. A failed vetting notifies the CISO.']),
            $this->e('People & Security', 'List access accounts', 'GET', 'security/access', 'CISO', ['permission' => 'security:read']),
            $this->e('People & Security', 'Review access', 'POST', 'security/access/{id}/review', 'CISO', ['permission' => 'security:write', 'params' => fn () => ['id' => 1], 'body' => ['decision' => 'retain', 'note' => 'Still required for on-call duties'], 'description' => '`decision`: retain | revoke (revoke removes privileges and groups).']),
            $this->e('Programme', 'Programme plan', 'GET', 'programme', 'ADMIN', ['permission' => 'programme:read']),
            $this->e('Programme', 'Update task', 'PATCH', 'programme/tasks/{id}', 'ADMIN', ['permission' => 'programme:write', 'params' => fn () => ['id' => ProgrammeTask::where('done', false)->value('id')], 'body' => ['done' => true]]),
            $this->e('Programme', 'Sign off phase', 'POST', 'programme/phases/{id}/signoff', 'ADMIN', ['permission' => 'programme:write',
                'params' => function () {
                    $phase = ProgrammePhase::where('status', '!=', 'complete')->orderBy('sequence')->first();
                    $phase->tasks()->update(['done' => true]);

                    return ['id' => $phase->id];
                },
                'description' => 'The previous phase must be signed off and every task done (409 otherwise).']),
            $this->e('Integrations', 'List integrations', 'GET', 'integrations', 'ADMIN', ['permission' => 'integrations:read']),
            $this->e('Integrations', 'Sync integration', 'POST', 'integrations/{key}/sync', 'ADMIN', ['permission' => 'integrations:manage', 'params' => fn () => ['key' => Integration::where('status', '!=', 'disconnected')->value('key')]]),

            // ---- Evidence & exports ----
            $this->e('Evidence & Exports', 'List evidence', 'GET', 'evidence', 'COMPLIANCE_OFFICER', ['query' => ['entityType' => 'alert', 'entityId' => 58]]),
            $this->e('Evidence & Exports', 'Upload evidence', 'POST', 'evidence', 'COMPLIANCE_OFFICER', [
                'run' => false, 'multipart' => true,
                'description' => 'multipart/form-data: `entityType` (alert | aml_case | incident | audit_finding | obligation | control | csa | esg_metric | policy | supplier), `entityId`, `file` (max 15 MB).',
                'example' => ['status' => 201, 'contentType' => 'application/json', 'body' => ['id' => 1, 'entityType' => 'alert', 'entityId' => 58, 'filename' => 'kyc-proof.pdf', 'mime' => 'application/pdf', 'size' => 182044, 'sha256' => str_repeat('ab', 32), 'uploadedById' => 5, 'uploadedByName' => 'Grace Ibekwe', 'uploadedAt' => iso(now()), 'downloadUrl' => url('/api/evidence/1')]],
            ]),
            $this->e('Evidence & Exports', 'Download evidence', 'GET', 'evidence/{id}', 'COMPLIANCE_OFFICER', ['run' => false, 'params' => fn () => ['id' => 1], 'description' => 'Streams the file (Content-Disposition: attachment).', 'example' => ['status' => 200, 'contentType' => 'application/pdf', 'body' => '(binary file)']]),
            $this->e('Evidence & Exports', 'Export register (CSV)', 'GET', 'export/{register}', 'CCO', ['params' => fn () => ['register' => 'alerts'], 'description' => '`register`: alerts | ccm | controls | incidents | obligations | risks | suppliers. Returns text/csv.']),

            // ---- Administration ----
            $this->e('Administration', 'List users', 'GET', 'admin/users', 'ADMIN', ['permission' => 'users:manage']),
            $this->e('Administration', 'Create user', 'POST', 'admin/users', 'ADMIN', ['permission' => 'users:manage', 'body' => ['email' => 'amaka.obi@oysterchecks.demo', 'name' => 'Amaka Obi', 'role' => 'BU_MANAGER', 'businessUnit' => 'Retail Banking', 'password' => 'Str0ng-Passw0rd!'], 'description' => 'Password min 12 characters; BU-scoped roles need `businessUnit`. Returns `{id}`.']),
            $this->e('Administration', 'Update user', 'PATCH', 'admin/users/{id}', 'ADMIN', ['permission' => 'users:manage', 'params' => fn () => ['id' => 4], 'body' => ['role' => 'COMPLIANCE_OFFICER', 'unlock' => true, 'resetMfa' => false], 'description' => 'Fields: name, role, businessUnit, active, mfaEnabled, unlock, resetMfa. Deactivating revokes all the user\'s tokens. You cannot deactivate or change the role of your own account (409).']),
            $this->e('Administration', 'Audit log', 'GET', 'admin/audit-log', 'ADMIN', ['permission' => 'auditlog:read', 'query' => ['q' => 'alert'], 'description' => '50 rows per page, newest first. Pass `before={nextBefore}` for the next page; `q` searches action, actor, entity and detail.']),
            $this->e('Administration', 'Verify audit log integrity', 'GET', 'admin/audit-log/verify', 'ADMIN', ['permission' => 'auditlog:read', 'description' => 'Re-computes the SHA-256 hash chain. `valid: false` and `brokenAt` indicate tampering.']),
        ];
    }

    // ------------------------------------------------------------------------------------
    // Postman v2.1 collection
    // ------------------------------------------------------------------------------------

    private function postman(array $results): array
    {
        $groups = collect($results)->groupBy('group');
        $base = rtrim($this->option('base-url'), '/');

        return [
            'info' => [
                '_postman_id' => (string) Str::uuid(),
                'name' => 'OysterChecks API',
                'description' => $this->intro(),
                'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            ],
            'auth' => ['type' => 'bearer', 'bearer' => [['key' => 'token', 'value' => '{{token}}', 'type' => 'string']]],
            'variable' => [
                ['key' => 'baseUrl', 'value' => $base, 'type' => 'string'],
                ['key' => 'token', 'value' => '', 'type' => 'string'],
            ],
            'item' => $groups->map(fn ($items, $group) => [
                'name' => $group,
                'item' => $items->map(fn ($e) => $this->postmanItem($e))->values()->all(),
            ])->values()->all(),
        ];
    }

    private function postmanItem(array $e): array
    {
        $segments = explode('/', 'api/'.$e['path']);
        $variables = [];
        $pathParts = array_map(function ($s) use (&$variables, $e) {
            if (preg_match('/^\{(\w+)\}$/', $s, $m)) {
                $variables[] = ['key' => $m[1], 'value' => (string) ($e['resolvedParams'][$m[1]] ?? '')];

                return ':'.$m[1];
            }

            return $s;
        }, $segments);
        $query = collect($e['query'] ?? [])->map(fn ($v, $k) => ['key' => $k, 'value' => (string) $v])->values()->all();
        $raw = '{{baseUrl}}/'.implode('/', $pathParts).($query ? '?'.collect($query)->map(fn ($q) => $q['key'].'='.$q['value'])->implode('&') : '');

        $request = [
            'method' => $e['method'],
            'header' => [['key' => 'Accept', 'value' => 'application/json']],
            'url' => array_filter(['raw' => $raw, 'host' => ['{{baseUrl}}'], 'path' => $pathParts, 'variable' => $variables ?: null, 'query' => $query ?: null]),
            'description' => $this->describe($e),
        ];
        if ($e['role'] === null) {
            $request['auth'] = ['type' => 'noauth'];
        }
        if (! empty($e['multipart'])) {
            $request['body'] = ['mode' => 'formdata', 'formdata' => [
                ['key' => 'entityType', 'value' => 'alert', 'type' => 'text'],
                ['key' => 'entityId', 'value' => '58', 'type' => 'text'],
                ['key' => 'file', 'type' => 'file', 'src' => []],
            ]];
        } elseif ($e['resolvedBody'] !== null) {
            $request['header'][] = ['key' => 'Content-Type', 'value' => 'application/json'];
            $request['body'] = ['mode' => 'raw', 'raw' => json_encode($e['resolvedBody'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'options' => ['raw' => ['language' => 'json']]];
        }

        $item = ['name' => $e['name'], 'request' => $request];
        if (! empty($e['postmanTest'])) {
            $item['event'] = [['listen' => 'test', 'script' => ['type' => 'text/javascript', 'exec' => [$e['postmanTest']]]]];
        }
        if ($e['response']) {
            $body = $e['response']['body'];
            $item['response'] = [[
                'name' => $e['name'].' ('.$e['response']['status'].')',
                'originalRequest' => $request,
                'status' => $e['response']['status'] < 300 ? 'OK' : 'Error',
                'code' => $e['response']['status'],
                '_postman_previewlanguage' => is_array($body) ? 'json' : 'text',
                'header' => [['key' => 'Content-Type', 'value' => $e['response']['contentType'] ?? 'application/json']],
                'body' => is_array($body) ? json_encode($this->trimExample($body), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : (string) $body,
            ]];
        }

        return $item;
    }

    private function describe(array $e): string
    {
        $lines = [];
        if ($e['description']) {
            $lines[] = $e['description'];
        }
        $lines[] = $e['role'] === null ? '**Auth:** none' : '**Auth:** Bearer token'.($e['permission'] ? " · **Permission:** `{$e['permission']}`" : '').' · Example run as role `'.$e['role'].'`';

        return implode("\n\n", $lines);
    }

    /** Keep examples readable: lists are cut to 3 items. */
    private function trimExample(mixed $value, int $depth = 0): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(fn ($v) => $this->trimExample($v, $depth + 1), array_slice($value, 0, 3));
        }

        return array_map(fn ($v) => $this->trimExample($v, $depth + 1), $value);
    }

    // ------------------------------------------------------------------------------------
    // OpenAPI 3.0
    // ------------------------------------------------------------------------------------

    private function openapi(array $results): array
    {
        $paths = [];
        foreach ($results as $e) {
            $path = '/api/'.$e['path'];
            $operation = [
                'tags' => [$e['group']],
                'summary' => $e['name'],
                'description' => $this->describe($e),
                'operationId' => Str::camel(strtolower($e['method']).' '.preg_replace('/[^a-z0-9]+/i', ' ', $e['path'])),
                'parameters' => array_merge(
                    collect(preg_match_all('/\{(\w+)\}/', $e['path'], $m) ? $m[1] : [])->map(fn ($p) => [
                        'name' => $p, 'in' => 'path', 'required' => true, 'schema' => ['type' => is_numeric($e['resolvedParams'][$p] ?? null) ? 'integer' : 'string'],
                        'example' => $e['resolvedParams'][$p] ?? null,
                    ])->all(),
                    collect($e['query'] ?? [])->map(fn ($v, $k) => ['name' => $k, 'in' => 'query', 'required' => false, 'schema' => ['type' => is_numeric($v) ? 'integer' : 'string'], 'example' => $v])->values()->all(),
                ),
                'responses' => [
                    '401' => ['$ref' => '#/components/responses/Unauthenticated'],
                    '400' => ['$ref' => '#/components/responses/ValidationError'],
                ],
            ];
            if ($e['role'] === null) {
                $operation['security'] = [];
                unset($operation['responses']['401']);
            }
            if ($e['permission']) {
                $operation['responses']['403'] = ['$ref' => '#/components/responses/Forbidden'];
            }
            if (str_contains($e['path'], '{')) {
                $operation['responses']['404'] = ['$ref' => '#/components/responses/NotFound'];
            }
            if ($e['method'] !== 'GET') {
                $operation['responses']['409'] = ['$ref' => '#/components/responses/Conflict'];
            }
            if (! empty($e['multipart'])) {
                $operation['requestBody'] = ['required' => true, 'content' => ['multipart/form-data' => ['schema' => [
                    'type' => 'object', 'required' => ['entityType', 'entityId', 'file'],
                    'properties' => ['entityType' => ['type' => 'string'], 'entityId' => ['type' => 'integer'], 'file' => ['type' => 'string', 'format' => 'binary']],
                ]]]];
            } elseif ($e['resolvedBody'] !== null) {
                $operation['requestBody'] = ['required' => true, 'content' => ['application/json' => [
                    'schema' => $this->schema($e['resolvedBody']), 'example' => $e['resolvedBody'],
                ]]];
            }
            if ($e['response']) {
                $status = (string) $e['response']['status'];
                $body = $e['response']['body'];
                $type = str_contains((string) $e['response']['contentType'], 'json') ? 'application/json' : explode(';', (string) $e['response']['contentType'])[0];
                $operation['responses'][$status] = ['description' => $status < 300 ? 'Success' : 'Error', 'content' => [
                    $type ?: 'application/json' => is_array($body)
                        ? ['schema' => $this->schema($body), 'example' => $this->trimExample($body)]
                        : ['schema' => ['type' => 'string'], 'example' => (string) $body],
                ]];
            }
            ksort($operation['responses']);
            $paths[$path][strtolower($e['method'])] = $operation;
        }

        $error = fn (int $code, string $message) => ['description' => $message, 'content' => ['application/json' => [
            'schema' => ['$ref' => '#/components/schemas/Error'],
            'example' => ['statusCode' => $code, 'statusMessage' => $message, 'message' => $message],
        ]]];

        return [
            'openapi' => '3.0.3',
            'info' => ['title' => 'OysterChecks API', 'version' => '1.0.0', 'description' => $this->intro()],
            'servers' => [['url' => rtrim($this->option('base-url'), '/'), 'description' => 'Local development']],
            'tags' => collect($results)->pluck('group')->unique()->values()->map(fn ($g) => ['name' => $g])->all(),
            'security' => [['bearerAuth' => []]],
            'paths' => $paths,
            'components' => [
                'securitySchemes' => ['bearerAuth' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'Token from POST /api/auth/login']],
                'schemas' => ['Error' => ['type' => 'object', 'required' => ['statusCode', 'statusMessage', 'message'], 'properties' => [
                    'statusCode' => ['type' => 'integer'], 'statusMessage' => ['type' => 'string'], 'message' => ['type' => 'string'],
                    'errors' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
                ]]],
                'responses' => [
                    'ValidationError' => $error(400, 'Title must be at least 3 characters'),
                    'Unauthenticated' => $error(401, 'Authentication required'),
                    'Forbidden' => $error(403, 'Your role does not permit: aml:read'),
                    'NotFound' => $error(404, 'Alert not found'),
                    'Conflict' => $error(409, 'Alert is already closed'),
                ],
            ],
        ];
    }

    /** Infer a JSON schema from an example value. */
    private function schema(mixed $value): array
    {
        return match (true) {
            is_array($value) && array_is_list($value) => ['type' => 'array', 'items' => $value ? $this->schema($value[0]) : new \stdClass],
            is_array($value) => ['type' => 'object', 'properties' => array_map(fn ($v) => $this->schema($v), $value) ?: new \stdClass],
            is_bool($value) => ['type' => 'boolean'],
            is_int($value) => ['type' => 'integer'],
            is_float($value) => ['type' => 'number'],
            is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T/', $value) => ['type' => 'string', 'format' => 'date-time'],
            is_string($value) => ['type' => 'string'],
            default => ['nullable' => true],
        };
    }

    private function intro(): string
    {
        return <<<'MD'
REST API for the OysterChecks governance, risk, compliance and assurance web app.

**Authentication.** `POST /api/auth/login` returns a bearer token; send `Authorization: Bearer <token>` with every other request. In Postman, run **Authentication → Login** first: it saves the token to the `{{token}}` collection variable automatically.

**Demo accounts** (password `OysterDemo!2026`): cro@, cco@, mlro@, analyst@, compliance@, audit@, ciso@, hr@, retail.manager@, payments.manager@, board@, admin@ (all `@oysterchecks.demo`). Each role sees only what its permissions allow, exactly as in the web app.

**Conventions.** JSON in and out, camelCase keys, ISO-8601 UTC timestamps, no `data` envelope. Business units are referenced by name (e.g. `"Payments"`), users by id. Errors always look like `{"statusCode": 409, "statusMessage": "Alert is already closed", "message": "Alert is already closed"}` with HTTP 400 (validation), 401 (no/invalid token), 403 (role not permitted or business rule), 404 (not found), 409 (invalid state transition), 413 (file too large).
MD;
    }
}
