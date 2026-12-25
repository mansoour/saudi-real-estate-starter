<?php

namespace App\Billing\Instalments;

/**
 * Tabby with test keys, and Tamara's sandbox, approve payments that move no money. On the live
 * site they are offered only in a browser that opened the private testing link (Admin >
 * Integrations), so staff and the provider's reviewers can try them and no visitor can.
 */
class InstalmentTesting
{
    private const SESSION_KEY = 'instalments.testing';

    public function open(): bool
    {
        return ! app()->isProduction()
            || (request()->hasSession() && request()->session()->get(self::SESSION_KEY) === $this->token());
    }

    /** Opens testing in this browser when the link's token is right. */
    public function start(string $token): bool
    {
        if (! hash_equals($this->token(), $token)) {
            return false;
        }
        request()->session()->put(self::SESSION_KEY, $token);

        return true;
    }

    public function link(): string
    {
        return route('requests.instalments.test', $this->token());
    }

    private function token(): string
    {
        return substr(hash_hmac('sha256', 'requests.instalments.test', (string) config('app.key')), 0, 32);
    }
}
