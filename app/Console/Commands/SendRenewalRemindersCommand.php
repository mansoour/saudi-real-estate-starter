<?php

namespace App\Console\Commands;

use App\Billing\Payments\Renewals;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('saas:send-renewal-reminders')]
#[Description('Before a paid plan ends: send the renewal bill (auto-renew, when recurring payments are on) or a reminder to renew')]
class SendRenewalRemindersCommand extends Command
{
    public function handle(Renewals $renewals): int
    {
        $this->info($renewals->run().' members reminded.');

        return self::SUCCESS;
    }
}
