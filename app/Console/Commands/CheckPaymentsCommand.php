<?php

namespace App\Console\Commands;

use App\Billing\Payments\PaymentSync;
use App\Billing\Payments\Renewals;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('saas:check-payments')]
#[Description('Ask Tuwaiq Pay about payments still waiting (webhooks can be missed) and expire old ones')]
class CheckPaymentsCommand extends Command
{
    public function handle(Renewals $renewals, PaymentSync $sync): int
    {
        $this->info($renewals->checkPending($sync).' pending payments checked.');

        return self::SUCCESS;
    }
}
