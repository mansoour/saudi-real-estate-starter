<?php

namespace App\Services\Auth;

use RuntimeException;

/**
 * Tawked refused a call: $reason is Tawked's error code (rate_limited, invalid_destination,
 * insufficient_credits…), $retryAfter the seconds it asked to wait, when it said.
 */
class TawkedException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly ?int $retryAfter = null)
    {
        parent::__construct('Tawked: '.$reason);
    }
}
