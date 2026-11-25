<?php

namespace App\Billing\Payments;

use RuntimeException;

/**
 * A Paymob call that did not succeed, by a stable code (shown to staff as
 * admin.payments.errors.<code>): not_configured, unreachable, bad_request, auth_failed,
 * not_found, provider_error, refund_declined.
 */
class PaymobException extends RuntimeException
{
    /** @param  string|null  $detail  Paymob's own message, for staff */
    public function __construct(public readonly string $reason, public readonly ?int $httpStatus = null, public readonly ?string $detail = null)
    {
        parent::__construct('Paymob: '.$reason.($httpStatus ? " (HTTP {$httpStatus})" : ''));
    }
}
