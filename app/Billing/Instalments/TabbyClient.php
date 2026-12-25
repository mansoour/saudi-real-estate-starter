<?php

namespace App\Billing\Instalments;

use App\Settings\SecretStore;
use App\Settings\SettingsService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Tabby pay-in-4 (https://docs.tabby.ai) for requests that cost something: a checkout session is created with
 * the secret key and the customer pays on Tabby's page; the payment is then read back from
 * Tabby (webhooks are not signed) and captured in full once authorized, since only captured
 * payments are paid out. Test keys (sk_test_) use the same host as live ones. The secret key
 * is entered in Admin → Integrations → Tabby (ADR-013); the merchant code is a setting.
 */
class TabbyClient
{
    public function __construct(private readonly SecretStore $secrets, private readonly SettingsService $settings) {}

    /** The secret key and merchant code are saved. */
    public function configured(): bool
    {
        return filled($this->secrets->get('tabby_secret_key')) && filled($this->merchantCode());
    }

    /** Switched on in Admin → Integrations → Tabby, and configured. */
    public function enabled(): bool
    {
        return $this->configured() && (bool) $this->settings->get('tabby.enabled');
    }

    /** Test keys: payments are not real. */
    public function testMode(): bool
    {
        return str_starts_with((string) $this->secrets->get('tabby_secret_key'), 'sk_test_');
    }

    public function merchantCode(): string
    {
        return (string) $this->settings->get('tabby.merchant_code');
    }

    /** The key the page's Tabby messages load with (pk_...): public by design. */
    public function publicKey(): string
    {
        return (string) $this->settings->get('tabby.public_key');
    }

    /**
     * Whether Tabby would take this payment, asked before it is offered: null when it would, or
     * its reason (not_available, order_amount_too_high, order_amount_too_low). No answer in time
     * counts as yes: the real session decides.
     */
    public function rejection(string $amount, string $currency, string $email, string $phone): ?string
    {
        try {
            $data = $this->json($this->send(fn () => $this->http()->timeout(4)->connectTimeout(2)->post('/api/v2/checkout', [
                'payment' => ['amount' => $amount, 'currency' => $currency, 'buyer' => ['email' => $email, 'phone' => $phone]],
                'merchant_code' => $this->merchantCode(),
            ])), 'status');
        } catch (InstalmentException) {
            return null;
        }

        return $data['status'] === 'rejected' ? (string) (data_get($data, 'configuration.products.installments.rejection_reason') ?: 'not_available') : null;
    }

    /**
     * A checkout session. Returns the payment id, the page to send the customer to, and,
     * when Tabby turns the order down, its reason.
     *
     * @param  array<string, mixed>  $payment
     * @param  array{success: string, cancel: string, failure: string}  $urls
     * @return array{status: string, payment_id: ?string, session_id: ?string, web_url: ?string, rejection_reason: ?string}
     */
    public function createSession(array $payment, string $lang, array $urls): array
    {
        $data = $this->json($this->send(fn () => $this->http()->post('/api/v2/checkout', [
            'payment' => $payment,
            'lang' => $lang === 'ar' ? 'ar' : 'en',
            'merchant_code' => $this->merchantCode(),
            'merchant_urls' => $urls,
        ])), 'status');

        return [
            'status' => (string) $data['status'],
            'payment_id' => isset($data['payment']['id']) ? (string) $data['payment']['id'] : null,
            'session_id' => isset($data['id']) ? (string) $data['id'] : null,
            'web_url' => data_get($data, 'configuration.available_products.installments.0.web_url'),
            'rejection_reason' => data_get($data, 'configuration.products.installments.rejection_reason'),
        ];
    }

    /**
     * A payment as Tabby has it now: status (CREATED, AUTHORIZED, CLOSED, REJECTED, EXPIRED),
     * amount, currency, order.reference_id, captures and refunds.
     *
     * @return array<string, mixed>
     */
    public function payment(string $paymentId): array
    {
        return $this->json($this->send(fn () => $this->http()->get('/api/v2/payments/'.rawurlencode($paymentId))), 'status');
    }

    /**
     * Captures the whole amount ($reference makes a retry return the first result).
     *
     * @return array<string, mixed>
     */
    public function capture(string $paymentId, string $amount, string $reference): array
    {
        return $this->json($this->send(fn () => $this->http()->post('/api/v2/payments/'.rawurlencode($paymentId).'/captures', [
            'amount' => $amount,
            'reference_id' => $reference,
        ])), 'status');
    }

    /**
     * Gives money back (all or part of what was captured) to the customer.
     *
     * @return array<string, mixed>
     */
    public function refund(string $paymentId, string $amount, string $reference, ?string $reason = null): array
    {
        return $this->json($this->send(fn () => $this->http()->post('/api/v2/payments/'.rawurlencode($paymentId).'/refunds', array_filter([
            'amount' => $amount,
            'reference_id' => $reference,
            'reason' => $reason !== null ? mb_substr($reason, 0, 255) : null,
        ]))), 'status');
    }

    /**
     * Closes an authorized payment without taking it: the customer gets their money back.
     *
     * @return array<string, mixed>
     */
    public function close(string $paymentId): array
    {
        return $this->json($this->send(fn () => $this->http()->post('/api/v2/payments/'.rawurlencode($paymentId).'/close')), 'status');
    }

    /** Tells Tabby where to post payment updates (one registration per merchant code and key). */
    public function registerWebhook(string $url): void
    {
        $this->json($this->send(fn () => $this->http()->withHeaders(['X-Merchant-Code' => $this->merchantCode()])
            ->post('/api/v1/webhooks', ['url' => $url])), 'url');
    }

    private function http(): PendingRequest
    {
        if (! filled($this->secrets->get('tabby_secret_key'))) {
            throw new InstalmentException('tabby', 'not_configured');
        }

        return Http::baseUrl(rtrim((string) config('services.tabby.base_url'), '/'))
            ->withToken((string) $this->secrets->get('tabby_secret_key'))
            ->acceptJson()->asJson()->timeout(20)->connectTimeout(10);
    }

    /** @param callable(): Response $request */
    private function send(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException $exception) {
            Log::warning('tabby.unreachable', ['message' => $exception->getMessage()]);

            throw new InstalmentException('tabby', 'unreachable');
        }
    }

    /**
     * Tabby's answer when it holds the expected field, or an error by its status code.
     *
     * @return array<string, mixed>
     */
    private function json(Response $response, string $expected): array
    {
        $data = $response->json();
        if ($response->successful() && is_array($data) && array_key_exists($expected, $data)) {
            return $data;
        }
        $code = match ($response->status()) {
            400, 422 => 'bad_request',
            401, 403 => 'auth_failed',
            404 => 'not_found',
            409 => 'conflict',
            default => 'provider_error',
        };
        $detail = is_array($data) ? ($data['error'] ?? $data['message'] ?? $data['errorType'] ?? null) : null;
        $detail = is_string($detail) ? mb_substr($detail, 0, 300) : null;
        // Never log keys: only the status and Tabby's message.
        Log::warning('tabby.error', ['status' => $response->status(), 'code' => $code, 'detail' => $detail]);

        throw new InstalmentException('tabby', $code, $response->status(), $detail);
    }
}
