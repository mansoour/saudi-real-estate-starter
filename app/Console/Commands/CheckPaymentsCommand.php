<?php

namespace App\Console\Commands;

use App\Billing\Payments\PaymentSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('saas:check-payments')]
#[Description('Ask the payment provider about payments still waiting (webhooks can be missed) and expire old ones')]
class CheckPaymentsCommand extends Command
{
    public function handle(PaymentSync $sync): int
    {
        $this->info($sync->checkPending().' pending payments checked.');

        return self::SUCCESS;
    }
}
