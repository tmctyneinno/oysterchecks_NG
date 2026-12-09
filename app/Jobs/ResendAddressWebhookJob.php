<?php

namespace App\Jobs;

use App\Models\AddressVerificationDetail;
use App\Services\Base;
use App\Support\AddressStatus;
use Illuminate\Support\Facades\DB;
use GuzzleHttp\Client;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ResendAddressWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 30;
    public $tries = 3;
    public $backoff = 60;

    public function __construct(public $customerRef)
    {
    }

    /**
     * Queue a resend for every request still waiting on a result.
     *
     * @param  int|null  $minAgeDays  only requests created at least this many days ago
     * @return int number of jobs queued
     */
    public static function dispatchForOpenVerifications(?int $minAgeDays = null): int
    {
        $count = 0;
        AddressVerificationDetail::select('id', 'reference_id')
            ->whereIn(DB::raw('UPPER(status)'), array_merge(AddressStatus::RAW_PENDING, AddressStatus::RAW_IN_PROGRESS))
            ->when($minAgeDays !== null, fn ($q) => $q->where('created_at', '<=', now()->subDays($minAgeDays)))
            ->chunkById(100, function ($addresses) use (&$count) {
                foreach ($addresses as $address) {
                    static::dispatch($address->reference_id);
                    $count++;
                }
            });

        return $count;
    }

    public function handle(Base $base)
    {
        // Token is resolved at run time: a token captured at dispatch time expired
        // before most queued jobs ran (401 "Expired Session").
        $token = $base->cachedAccessToken();

        (new Client())->request('post', 'https://api.qoreid.com/v1/webhooks/collection/address', [
            'query' => ['customerReference' => $this->customerRef],
            'headers' => [
                'accept' => 'application/json',
                'authorization' => "Bearer {$token}",
                'content-type' => 'application/json',
            ],
        ]);
    }
}
