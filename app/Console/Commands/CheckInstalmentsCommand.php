<?php

namespace App\Console\Commands;

use App\Billing\Instalments\InstalmentPayments;
use App\Models\InstalmentPayment;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Asks Tabby and Tamara about payments still open, in case a webhook was missed: often in the
 * first hour (a session lives about 20 minutes), then hourly for a day. After that a payment nobody
 * finished is closed.
 */
#[Signature('requests:check-instalments')]
#[Description('Check open Tabby and Tamara payments with the provider')]
class CheckInstalmentsCommand extends Command
{
    public function handle(InstalmentPayments $instalments): int
    {
        InstalmentPayment::query()
            ->whereIn('status', [InstalmentPayment::PENDING, InstalmentPayment::CANCELLED])
            ->where('created_at', '>', now()->subDay())
            ->where(fn ($query) => $query->where('created_at', '>', now()->subHour())->orWhereNull('last_checked_at')->orWhere('last_checked_at', '<', now()->subHour()))
            ->get()->filter->isOpen()
            ->each(fn (InstalmentPayment $payment) => $instalments->refresh($payment));

        InstalmentPayment::query()->where('status', InstalmentPayment::PENDING)->where('created_at', '<=', now()->subDay())->update(['status' => InstalmentPayment::EXPIRED]);

        return self::SUCCESS;
    }
}
