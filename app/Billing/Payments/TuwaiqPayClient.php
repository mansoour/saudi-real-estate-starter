<?php

namespace App\Billing\Payments;

use App\Settings\SecretStore;
use App\Settings\SettingsService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Tuwaiq Pay API v2.0 (https://tuwaiqpay.com.sa/docs): sign in for a bearer token, create
 * a one-time bill (a payment link), and read a transaction's status. The login is entered
 * in Admin → Integrations; the token is cached as a plain string until shortly before it
 * expires. Tuwaiq Pay has no refund or recurring-payment API yet.
 */
class TuwaiqPayClient
{
    /** Their currency ids: 1 = SAR, 2 = USD, 3 = EUR. */
    public const CURRENCIES = ['SAR' => 1, 'USD' => 2, 'EUR' => 3];

    public const METHODS = ['MADA', 'VISA', 'MASTER', 'APPLE_PAY', 'STC_PAY', 'AMEX'];

    public function __construct(private readonly SecretStore $secrets, private readonly SettingsService $settings) {}

    public function configured(): bool
    {
        return filled($this->secrets->get('tuwaiqpay_username')) && filled($this->secrets->get('tuwaiqpay_password'));
    }

    /** Switched on in Admin → Integrations and signed in with a saved login. */
    public function enabled(): bool
    {
        return $this->configured() && (bool) $this->settings->get('payments.enabled');
    }

    public function environment(): string
    {
        return $this->settings->get('payments.environment') === 'production' ? 'production' : 'uat';
    }

    /** Signs in once; true when the login is accepted. For the "Test connection" button. */
    public function testConnection(): bool
    {
        Cache::forget($this->tokenCacheKey());

        return $this->token() !== '';
    }

    /**
     * A new bill. Returns Tuwaiq Pay's data: transactionId, merchantTransactionId, billId,
     * link, qrCode, amount, currency, expireDate, status.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    public function createBill(array $fields): array
    {
        return $this->authorized(fn (PendingRequest $http) => $http->post('/integration/bills', $fields));
    }

    /**
     * A transaction's current state: transactionStatus, merchantTransactionId, bill (amount,
     * currency), paymentMethod (code), paidAt.
     *
     * @return array<string, mixed>
     */
    public function transaction(string $transactionId): array
    {
        return $this->authorized(fn (PendingRequest $http) => $http->get('/integration/bills/transaction/'.rawurlencode($transactionId)));
    }

    /**
     * Calls with the cached token; signs in again once if the token was rejected.
     *
     * @param  callable(PendingRequest): Response  $call
     * @return array<string, mixed>
     */
    private function authorized(callable $call): array
    {
        $response = $this->send(fn () => $call($this->http()->withToken($this->token())));
        if ($response->status() === 401) {
            Cache::forget($this->tokenCacheKey());
            $response = $this->send(fn () => $call($this->http()->withToken($this->token())));
        }

        return $this->data($response);
    }

    private function token(): string
    {
        if (! $this->configured()) {
            throw new TuwaiqPayException('not_configured');
        }

        $cached = Cache::get($this->tokenCacheKey());
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = $this->send(fn () => $this->http()->post('/auth/authenticate', [
            'username' => $this->secrets->get('tuwaiqpay_username'),
            'userNameType' => $this->settings->get('payments.username_type') === 'EMAIL' ? 'EMAIL' : 'MOBILE',
            'password' => $this->secrets->get('tuwaiqpay_password'),
        ]));
        $data = $this->data($response);
        $token = (string) ($data['access_token'] ?? '');
        if ($token === '') {
            throw new TuwaiqPayException('auth_failed');
        }
        // Their tokens last expires_in seconds (3600); refresh 100 seconds early.
        Cache::put($this->tokenCacheKey(), $token, max(60, (int) ($data['expires_in'] ?? 3600) - 100));

        return $token;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl((string) config('services.tuwaiqpay.base_urls.'.$this->environment()))
            ->acceptJson()
            ->asJson()
            ->withHeaders(['X-Language' => app()->getLocale() === 'ar' ? 'ar' : 'en'])
            ->timeout(20)
            ->connectTimeout(10);
    }

    /** @param callable(): Response $request */
    private function send(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException $exception) {
            Log::warning('tuwaiqpay.unreachable', ['environment' => $this->environment(), 'message' => $exception->getMessage()]);

            throw new TuwaiqPayException('unreachable');
        }
    }

    /**
     * The response's "data", or an error by Tuwaiq Pay's documented status codes.
     *
     * @return array<string, mixed>
     */
    private function data(Response $response): array
    {
        if ($response->successful() && is_array($response->json('data'))) {
            return $response->json('data');
        }

        $code = match ($response->status()) {
            400 => 'bad_request',
            401 => 'auth_failed',
            403 => 'api_not_enabled',
            404 => 'not_found',
            423 => 'account_locked',
            default => 'provider_error',
        };
        // Never log credentials or tokens: only the status and Tuwaiq Pay's message.
        Log::warning('tuwaiqpay.error', ['status' => $response->status(), 'code' => $code, 'message' => $response->json('message')]);

        throw new TuwaiqPayException($code, $response->status());
    }

    private function tokenCacheKey(): string
    {
        return 'saas.tuwaiqpay.token.'.$this->environment().'.'.md5((string) $this->secrets->get('tuwaiqpay_username'));
    }
}
