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
 * Tamara instalments (https://docs.tamara.co) for requests that cost something: a checkout session is created
 * with the API token and the customer pays on Tamara's page. An approved order must be
 * authorised by us (else it expires), then captured, which is what Tamara settles. Its
 * notifications carry a JWT (HS256) signed with the notification token. The tokens are entered
 * in Admin → Integrations → Tamara (ADR-013); the environment (sandbox or live) is a setting.
 */
class TamaraClient
{
    /** The order events Tamara posts to our notification address. */
    public const EVENTS = ['order_approved', 'order_declined', 'order_authorised', 'order_canceled', 'order_captured', 'order_refunded', 'order_expired'];

    public function __construct(private readonly SecretStore $secrets, private readonly SettingsService $settings) {}

    /** Both tokens are saved. */
    public function configured(): bool
    {
        return filled($this->secrets->get('tamara_api_token')) && filled($this->secrets->get('tamara_notification_token'));
    }

    /** Switched on in Admin → Integrations → Tamara, and configured. */
    public function enabled(): bool
    {
        return $this->configured() && (bool) $this->settings->get('tamara.enabled');
    }

    public function environment(): string
    {
        return $this->settings->get('tamara.environment') === 'production' ? 'production' : 'sandbox';
    }

    /** Sandbox: payments are not real. */
    public function testMode(): bool
    {
        return $this->environment() === 'sandbox';
    }

    /** The key the page's Tamara messages load with: public by design. */
    public function publicKey(): string
    {
        return (string) $this->settings->get('tamara.public_key');
    }

    /** Whether Tamara would take this customer, asked before it is offered. Without an answer within a second, it is offered. */
    public function eligible(float $amount, string $currency, string $email, string $phone): bool
    {
        try {
            $data = $this->json($this->send(fn () => $this->http()->timeout(1)->connectTimeout(1)->post('/pre-checkout/v1/eligibility', [
                'order' => ['amount' => round($amount, 2), 'currency' => $currency],
                'customer' => ['phone_number' => $phone, 'email' => $email],
            ])), 'is_eligible');
        } catch (InstalmentException) {
            return true;
        }

        return $data['is_eligible'] !== false;
    }

    /**
     * A checkout session. Returns Tamara's order id, the checkout id and the page to send the
     * customer to.
     *
     * @param  array<string, mixed>  $session
     * @return array{order_id: string, checkout_id: ?string, checkout_url: string}
     */
    public function createCheckout(array $session): array
    {
        $data = $this->json($this->send(fn () => $this->http()->post('/checkout', $session)), 'checkout_url');

        return ['order_id' => (string) ($data['order_id'] ?? ''), 'checkout_id' => isset($data['checkout_id']) ? (string) $data['checkout_id'] : null, 'checkout_url' => (string) $data['checkout_url']];
    }

    /**
     * The order as Tamara has it now: status (new, approved, authorised, fully_captured,
     * declined, expired, ...), order_reference_id, total_amount, captured and refunded amounts.
     *
     * @return array<string, mixed>
     */
    public function order(string $orderId): array
    {
        return $this->json($this->send(fn () => $this->http()->get('/orders/'.rawurlencode($orderId))), 'status');
    }

    /**
     * Confirms an approved order (required unless Tamara authorises automatically).
     *
     * @return array<string, mixed>
     */
    public function authorise(string $orderId): array
    {
        return $this->json($this->send(fn () => $this->http()->post('/orders/'.rawurlencode($orderId).'/authorise')), 'status');
    }

    /**
     * Cancels an authorised order before it is captured: the customer gets their money back.
     *
     * @param  array{amount: float, currency: string}  $total
     * @return array<string, mixed>
     */
    public function cancel(string $orderId, array $total): array
    {
        return $this->json($this->send(fn () => $this->http()->post('/orders/'.rawurlencode($orderId).'/cancel', ['total_amount' => $total])), 'status');
    }

    /**
     * Captures the whole amount, which is what Tamara settles.
     *
     * @param  array{amount: float, currency: string}  $total
     * @return array<string, mixed>
     */
    public function capture(string $orderId, array $total, string $shippingCompany): array
    {
        return $this->json($this->send(fn () => $this->http()->post('/payments/capture', [
            'order_id' => $orderId,
            'total_amount' => $total,
            'shipping_info' => ['shipped_at' => now()->toIso8601String(), 'shipping_company' => mb_substr($shippingCompany, 0, 100)],
        ])), 'status');
    }

    /**
     * Gives money back (all or part of what was captured).
     *
     * @param  array{amount: float, currency: string}  $total
     * @return array<string, mixed>
     */
    public function refund(string $orderId, array $total, string $comment, string $reference): array
    {
        return $this->json($this->send(fn () => $this->http()->post('/payments/simplified-refund/'.rawurlencode($orderId), [
            'total_amount' => $total,
            'comment' => mb_substr($comment, 0, 255),
            'merchant_refund_id' => $reference,
        ])), 'status');
    }

    /** Tells Tamara where to post order events. */
    public function registerWebhook(string $url): void
    {
        $this->json($this->send(fn () => $this->http()->post('/webhooks', ['type' => 'order', 'events' => self::EVENTS, 'url' => $url])), 'webhook_id');
    }

    /**
     * A notification's token (tamaraToken) is Tamara's: a JWT signed (HS256) with our
     * notification token, not expired.
     */
    public function verifyNotification(string $token): bool
    {
        $secret = (string) $this->secrets->get('tamara_notification_token');
        $parts = explode('.', $token);
        if ($secret === '' || count($parts) !== 3) {
            return false;
        }
        [$header, $payload, $signature] = $parts;
        $expected = rtrim(strtr(base64_encode(hash_hmac('sha256', $header.'.'.$payload, $secret, true)), '+/', '-_'), '=');
        $head = json_decode((string) base64_decode(strtr($header, '-_', '+/')), true);
        $claims = json_decode((string) base64_decode(strtr($payload, '-_', '+/')), true);
        if (! hash_equals($expected, $signature) || ! is_array($head) || ($head['alg'] ?? null) !== 'HS256' || ! is_array($claims)) {
            return false;
        }

        return ! isset($claims['exp']) || (int) $claims['exp'] >= now()->getTimestamp() - 60;
    }

    private function http(): PendingRequest
    {
        if (! filled($this->secrets->get('tamara_api_token'))) {
            throw new InstalmentException('tamara', 'not_configured');
        }

        return Http::baseUrl(rtrim((string) config('services.tamara.base_urls.'.$this->environment()), '/'))
            ->withToken((string) $this->secrets->get('tamara_api_token'))
            ->acceptJson()->asJson()->timeout(20)->connectTimeout(10);
    }

    /** @param callable(): Response $request */
    private function send(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException $exception) {
            Log::warning('tamara.unreachable', ['message' => $exception->getMessage()]);

            throw new InstalmentException('tamara', 'unreachable');
        }
    }

    /**
     * Tamara's answer when it holds the expected field, or an error by its status code.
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
        $detail = is_array($data) ? ($data['message'] ?? $data['error_code'] ?? null) : null;
        $detail = is_string($detail) ? mb_substr($detail, 0, 300) : null;
        // Never log tokens: only the status and Tamara's message.
        Log::warning('tamara.error', ['status' => $response->status(), 'code' => $code, 'detail' => $detail]);

        throw new InstalmentException('tamara', $code, $response->status(), $detail);
    }
}
