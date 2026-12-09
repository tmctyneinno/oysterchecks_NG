<?php

namespace App\Console\Commands;

use App\Jobs\ResendAddressWebhookJob;
use Illuminate\Console\Command;

/**
 * Safety net for missed QoreID webhooks: asks QoreID to resend the webhook for
 * every address request that is still open after a few days. Scheduled daily.
 */
class ResendStuckAddressWebhooks extends Command
{
    protected $signature = 'address:resend-stuck {--days=4 : Only requests at least this many days old}';

    protected $description = 'Queue QoreID webhook resends for address verifications still in progress';

    public function handle()
    {
        $days = (int) $this->option('days');
        $count = ResendAddressWebhookJob::dispatchForOpenVerifications($days);
        $this->info("Queued {$count} webhook resend(s) for requests older than {$days} day(s).");
        return 0;
    }
}
