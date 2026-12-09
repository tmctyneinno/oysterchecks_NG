<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\AddressVerificationDetail;
use App\Models\AddressVerification;
use App\Support\AddressStatus;
use Illuminate\Support\Facades\Log;
use Spatie\WebhookClient\Jobs\ProcessWebhookJob as SpatieProcessWebhookJob;

class HandleAddressVerifications extends SpatieProcessWebhookJob
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle()
    {
        $payload = $this->webhookCall->payload;
        $reference = data_get($payload, 'data.customerReference');
        $address = data_get($payload, 'data.address');

        // Legacy (YouVerify v2) or malformed payloads: nothing we can map.
        if (empty($reference) || !is_array($address)) {
            Log::warning('Address webhook skipped: unsupported payload', ['webhook_call_id' => $this->webhookCall->id]);
            return;
        }

        $detail = AddressVerificationDetail::where('reference_id', $reference)->first();
        if (!$detail) {
            Log::warning('Address webhook skipped: unknown customerReference', [
                'webhook_call_id' => $this->webhookCall->id,
                'customerReference' => $reference,
            ]);
            return;
        }

        $status = self::normalizeStatus(data_get($address, 'status.state'));
        $taskStatus = data_get($address, 'status.status');

        if ($status === null) {
            Log::warning('Address webhook skipped: missing status', ['webhook_call_id' => $this->webhookCall->id]);
            return;
        }

        // Out-of-order webhooks must not move a finished record back to "in progress".
        $isDowngrade = AddressStatus::isFinal($detail->status) && !AddressStatus::isFinal($status);
        if ($isDowngrade) {
            Log::info('Address webhook ignored: would downgrade a final status', [
                'webhook_call_id' => $this->webhookCall->id,
                'current' => $detail->status,
                'incoming' => $status,
            ]);
            return;
        }

        $agentComment = data_get($address, 'agentComment');
        $neighbor = data_get($address, 'neighbor');
        $location = data_get($address, 'location', []);
        $basic = data_get($address, 'addressBasic', []);
        $requestedAt = data_get($address, 'requestedAt');
        $neighborName = trim(data_get($neighbor, 'firstname', '') . ' ' . data_get($neighbor, 'lastname', ''));

        // forceFill: same attribute/cast path as the previous per-property assignments.
        $detail->forceFill([
            'status' => $status,
            'task_status' => $taskStatus ?? $detail->task_status,
            'agent' => json_encode($agentComment),
            'reasons' => json_encode($agentComment),
            'notes' => json_encode($neighbor),
            'business' => json_encode(data_get($address, 'business')),
            'images' => json_encode(data_get($address, 'exteriorPhotos')),
            'address' => json_encode($location),
            'execution_date' => data_get($address, 'approvedAt'),
            'completed_at' => $requestedAt,
            'accepted_at' => data_get($address, 'agentSubmittedAt'),
            'agent_submitted_longitude' => data_get($location, 'longitude'),
            'agent_submitted_latitude' => data_get($location, 'latitude'),
            'report_geolocation_url' => data_get($location, 'locationUrl'),
            'map_address_url' => data_get($location, 'locationUrl'),
            'closest_landmark' => data_get($location, 'landmark'),
            'availability_confirmed_by' => $neighborName,
            'submission_distance_in_meters' => '',
            'signature' => '',
            'building_type' => data_get($basic, 'buildingType') ?? data_get($basic, 'buildingPurpose'),
            'building_color' => data_get($basic, 'buildingColour'),
            'gate_present' => data_get($basic, 'hasGate'),
            'gate_color' => '',
            'additional_info' => data_get($basic, 'buildingStatus'),
            'report_agent_access' => '',
            'incident_report' => '',
            // data.reportURL is not stored: it exceeds varchar(255) and expires after ~2 days.
            'download_url' => '',
            'start_date' => $requestedAt,
            'end_date' => $requestedAt,
            'submitted_at' => $requestedAt,
            'revalidation_date' => $requestedAt,
            'is_flagged' => (bool) data_get($address, 'isLive', false),
        ]);
        $detail->save();

        // Candidate-level status follows its most recent request, not whichever webhook arrived last.
        $latestStatus = AddressVerificationDetail::where('address_verification_id', $detail->address_verification_id)
            ->orderByDesc('id')->value('status');
        AddressVerification::where('id', $detail->address_verification_id)->update(['status' => $latestStatus ?? $status]);
    }

    /** QoreID sends state "COMPLETE"; the app has always stored "COMPLETED". */
    public static function normalizeStatus($state): ?string
    {
        if (empty($state) || !is_string($state)) {
            return null;
        }
        $state = strtoupper($state);
        return $state === 'COMPLETE' ? 'COMPLETED' : $state;
    }
}
