<?php

namespace App\Console\Commands;

use App\Services\PaymentAttemptService;
use Illuminate\Console\Command;

class ExpirePendingPayments extends Command
{
    protected $signature = 'payments:expire-pending {--limit=100}';

    protected $description = 'Expire pending SePay attempts and release reserved inventory';

    public function handle(PaymentAttemptService $payments): int
    {
        $expired = $payments->expirePending(max(1, (int) $this->option('limit')));
        $this->info("Expired {$expired} pending payment(s).");

        return self::SUCCESS;
    }
}
