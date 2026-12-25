<?php

namespace App\Billing\Instalments;

use RuntimeException;

/**
 * A Tabby or Tamara call that did not succeed, by a stable code (shown to staff as
 * admin.integrations.instalments.reasons.<code>): not_configured, unreachable, bad_request,
 * auth_failed, not_found, conflict, provider_error, rejected, refund_declined.
 */
class InstalmentException extends RuntimeException
{
    /** @param  string|null  $detail  the provider's own message, for staff */
    public function __construct(
        public readonly string $provider,
        public readonly string $reason,
        public readonly ?int $httpStatus = null,
        public readonly ?string $detail = null,
    ) {
        parent::__construct(ucfirst($provider).': '.$reason.($httpStatus ? " (HTTP {$httpStatus})" : ''));
    }
}
