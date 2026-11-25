<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * An expected API failure with a stable error code. Clients branch on `code`
 * and resolve `errors.{code}` in their own catalog; `params` fill placeholders.
 */
class ApiException extends HttpException
{
    /**
     * @param  array<string, scalar>  $params
     */
    public function __construct(
        public readonly string $errorCode,
        int $status,
        public readonly array $params = [],
    ) {
        parent::__construct($status, $errorCode);
    }

    public static function staleRevision(int $currentRevision): self
    {
        return new self('stale_revision', 409, ['current_revision' => $currentRevision]);
    }

    public static function emailUnverified(): self
    {
        return new self('email_unverified', 403);
    }
}
