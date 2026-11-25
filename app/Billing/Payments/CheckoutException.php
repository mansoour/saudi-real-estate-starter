<?php

namespace App\Billing\Payments;

use RuntimeException;

/**
 * Why a checkout could not start, shown to the member as billing.errors.<code>:
 * unavailable, not_for_sale, currency, provider (with Tuwaiq Pay's reason for staff).
 */
class CheckoutException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly ?string $providerReason = null)
    {
        parent::__construct('Checkout: '.$reason.($providerReason ? " ({$providerReason})" : ''));
    }
}
