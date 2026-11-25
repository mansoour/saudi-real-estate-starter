<?php

namespace App\Billing\Payments;

use RuntimeException;

/**
 * A Tuwaiq Pay call that did not succeed, by a stable code (shown to staff as
 * admin.payments.errors.<code>): not_configured, unreachable, bad_request, auth_failed,
 * api_not_enabled, not_found, account_locked, provider_error.
 */
class TuwaiqPayException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly ?int $httpStatus = null)
    {
        parent::__construct('Tuwaiq Pay: '.$reason.($httpStatus ? " (HTTP {$httpStatus})" : ''));
    }
}
