<?php

namespace App\Console\Commands;

use App\Jobs\HandleAddressVerifications;
use Illuminate\Console\Command;
use Spatie\WebhookClient\Models\WebhookCall;

/**
 * Re-runs stored QoreID address webhooks that previously failed (e.g. the
 * "Data too long for column 'reasons'" error), so stuck statuses catch up
 * without asking QoreID to resend anything.
 */
class ReprocessFailedAddressWebhooks extends Command
{
    protected $signature = 'address:reprocess-webhooks {--dry-run : Only report what would be reprocessed}';

    protected $description = 'Reprocess failed address-verification webhook calls (latest per reference only)';

    public function handle()
    {
        // Per customerReference: newest failed call id, and newest successful call id.
        $latestFailed = [];
        $latestSuccess = [];

        WebhookCall::select('id', 'payload', 'exception')->chunkById(500, function ($calls) use (&$latestFailed, &$latestSuccess) {
            foreach ($calls as $call) {
                $ref = data_get($call->payload, 'data.customerReference');
                if (!$ref) {
                    continue;
                }
                if ($call->exception) {
                    $latestFailed[$ref] = max($latestFailed[$ref] ?? 0, $call->id);
                } else {
                    $latestSuccess[$ref] = max($latestSuccess[$ref] ?? 0, $call->id);
                }
            }
        });

        // Skip references whose newest webhook already succeeded.
        $toProcess = array_filter($latestFailed, fn ($id, $ref) => $id > ($latestSuccess[$ref] ?? 0), ARRAY_FILTER_USE_BOTH);
        ksort($toProcess);

        $this->info(count($toProcess) . ' reference(s) to reprocess.');
        if ($this->option('dry-run')) {
            return 0;
        }

        $ok = 0;
        $failed = 0;
        foreach (array_values($toProcess) as $id) {
            $call = WebhookCall::find($id);
            try {
                (new HandleAddressVerifications($call))->handle();
                $call->clearException();
                $ok++;
            } catch (\Throwable $e) {
                $call->saveException($e instanceof \Exception ? $e : new \Exception($e->getMessage(), 0, $e));
                $failed++;
                $this->warn("Webhook call {$id}: " . \Illuminate\Support\Str::before($e->getMessage(), ' (SQL:'));
            }
        }

        $this->info("Done. Succeeded: {$ok}, failed: {$failed}.");
        return $failed > 0 ? 1 : 0;
    }
}
