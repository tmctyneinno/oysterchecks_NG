<?php

namespace Database\Seeders;

use App\Models\AccessAccount;
use App\Models\Alert;
use App\Models\AlertEvent;
use App\Models\AuditLog;
use App\Models\BusinessUnit;
use App\Models\Employee;
use App\Models\Integration;
use App\Models\Policy;
use App\Models\PolicyHistory;
use App\Models\ProgrammePhase;
use App\Models\ProgrammeTask;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\Seeder;

/**
 * Remaining modules from the web app snapshot: workforce vetting, access
 * reviews, implementation programme, integrations, alert timelines, policy
 * history and in-app notifications.
 */
class OperationsSeeder extends Seeder
{
    use Concerns\LoadsSnapshot;

    public function run(): void
    {
        $this->units = BusinessUnit::pluck('id', 'name')->all();

        $this->vetting();
        $this->accessReviews();
        $this->programme();
        $this->integrations();
        $this->alertEvents();
        $this->policyHistory();
        $this->notifications();

        AuditLog::create([
            'actor_type' => 'system', 'actor_name' => 'Seeder', 'action' => 'platform.seeded',
            'entity_type' => 'platform', 'detail' => ['source' => 'OysterChecks demo snapshot'],
        ]);
    }

    private function vetting(): void
    {
        foreach ($this->data('vetting') as $e) {
            $this->make(Employee::class, [
                'id' => $e['id'], 'ref' => $e['ref'], 'name' => $e['name'], 'dob' => $e['dob'], 'job_title' => $e['jobTitle'],
                'department' => $e['department'], 'business_unit_id' => $this->unit($e['businessUnit']),
                'start_date' => substr((string) $e['startDate'], 0, 10), 'vetting_type' => $e['vettingType'] ?? 'BPSS',
                'vetting_status' => $e['vettingStatus'], 'terminated_at' => $e['terminatedAt'],
                'regulated_role' => in_array($e['vettingType'], ['SMCR', 'Enhanced'], true),
                'checks_completed' => $e['vettingStatus'] === 'cleared' ? array_keys(enum_options('vetting_check')) : [],
            ]);
            if ($e['vettingClearedAt']) {
                Employee::whereKey($e['id'])->update(['vetting_cleared_at' => $e['vettingClearedAt']]);
            }
        }
    }

    private function accessReviews(): void
    {
        foreach ($this->data('access_accounts') as $a) {
            $this->make(AccessAccount::class, [
                'id' => $a['id'], 'account' => $a['account'], 'holder_name' => $a['holder'], 'system' => $a['system'],
                'groups' => $a['groups'], 'privileged' => $a['privileged'], 'last_reviewed_at' => $a['lastReviewedAt'],
                'reviewed_by_id' => $a['reviewedById'],
            ]);
        }
    }

    private function programme(): void
    {
        foreach ($this->data('programme') as $p) {
            $this->make(ProgrammePhase::class, [
                'id' => $p['id'], 'sequence' => $p['id'], 'start_week' => $p['startWeek'], 'end_week' => $p['endWeek'],
                'name' => $p['name'], 'gate' => $p['gate'], 'description' => $p['scope'], 'status' => $p['status'],
                'signed_off_at' => $p['signedOffAt'], 'signed_off_by' => $p['signedOffAt'] ? 'Adaeze Okonkwo' : null,
            ]);
            foreach ($p['tasks'] as $t) {
                $task = $this->make(ProgrammeTask::class, [
                    'id' => $t['id'], 'programme_phase_id' => $p['id'], 'title' => $t['title'], 'done' => $t['done'],
                ]);
                $task->forceFill(['done_at' => $t['doneAt']])->saveQuietly();
            }
        }
    }

    private function integrations(): void
    {
        foreach ($this->data('integrations') as $i) {
            $this->make(Integration::class, [
                'key' => $i['id'], 'name' => $i['name'], 'vendor' => null, 'category' => $this->category($i['id']),
                'method' => $i['method'], 'direction' => $i['direction'], 'frequency' => $i['frequency'],
                'data_elements' => $i['dataElements'], 'status' => $i['status'], 'last_sync_at' => $i['lastSyncAt'],
                'records_synced' => $i['recordsIngested'], 'data_quality' => $i['dataQuality'],
                'description' => $i['dataElements'],
            ]);
        }
    }

    private function category(string $key): string
    {
        return match (true) {
            str_contains($key, 'directory') => 'Identity',
            str_contains($key, 'workday'), str_contains($key, 'hr') => 'HR',
            str_contains($key, 'crm'), str_contains($key, 'salesforce') => 'CRM',
            str_contains($key, 'core'), str_contains($key, 'bank') => 'Core banking',
            str_contains($key, 'aml'), str_contains($key, 'case') => 'Case management',
            str_contains($key, 'screen') => 'Screening',
            default => 'Data warehouse',
        };
    }

    private function alertEvents(): void
    {
        foreach ($this->data('alert_events') as $e) {
            if (Alert::whereKey($e['alertId'])->exists()) {
                $this->make(AlertEvent::class, [
                    'alert_id' => $e['alertId'], 'actor_id' => $e['actorId'], 'actor_name' => $e['actorName'],
                    'type' => $e['type'], 'note' => $e['note'], 'created_at' => $e['at'],
                ]);
            }
        }
    }

    private function policyHistory(): void
    {
        foreach ($this->data('policy_history') as $h) {
            if (Policy::whereKey($h['policyId'])->exists()) {
                $this->make(PolicyHistory::class, [
                    'policy_id' => $h['policyId'], 'version' => $h['version'], 'status' => $h['status'], 'note' => $h['note'],
                    'actor_id' => $h['actorId'], 'actor_name' => $h['actorName'], 'created_at' => $h['at'],
                ]);
            }
        }
    }

    private function notifications(): void
    {
        foreach ($this->data('notifications') as $n) {
            if (User::whereKey($n['userId'])->exists()) {
                $this->make(UserNotification::class, [
                    'user_id' => $n['userId'], 'severity' => $n['severity'], 'title' => $n['title'], 'body' => $n['body'],
                    'link' => $n['link'], 'read_at' => $n['readAt'], 'created_at' => $n['at'],
                ]);
            }
        }
    }
}
