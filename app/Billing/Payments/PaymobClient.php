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
 * Paymob (https://developers.paymob.com), its Intention API and Unified Checkout, for Saudi
 * Arabia (https://ksa.paymob.com): a payment intention is created with the secret key, the member
 * pays on Paymob's own page, and Paymob posts the transaction back to our webhook, signed with the
 * HMAC secret (HMAC-SHA512 over 20 of its fields, in Paymob's order). The keys are entered in
 * Admin → Integrations → Paymob (ADR-013); the integration ids (card, Apple Pay) are settings.
 * With the optional API key a transaction can also be read back (the scheduled check).
 */
class PaymobClient
{
    /** Paymob's transaction fields signed by the HMAC, in the order Paymob concatenates them. */
    public const HMAC_FIELDS = [
        'amount_cents', 'created_at', 'currency', 'error_occured', 'has_parent_transaction', 'id', 'integration_id',
        'is_3d_secure', 'is_auth', 'is_capture', 'is_refunded', 'is_standalone_payment', 'is_voided', 'order.id',
        'owner', 'pending', 'source_data.pan', 'source_data.sub_type', 'source_data.type', 'success',
    ];

    /** Our method codes (PaymentMethods::METHODS) paid through Paymob's card integration. */
    public const CARD_METHODS = ['MADA', 'VISA', 'MASTER', 'AMEX'];

    public function __construct(private readonly SecretStore $secrets, private readonly SettingsService $settings) {}

    /** The keys and the card integration id are saved. */
    public function configured(): bool
    {
        return filled($this->secrets->get('paymob_secret_key')) && filled($this->secrets->get('paymob_public_key'))
            && filled($this->secrets->get('paymob_hmac_secret')) && $this->cardIntegration() !== null;
    }

    /** Switched on in Admin → Integrations → Paymob, and configured. */
    public function enabled(): bool
    {
        return $this->configured() && (bool) $this->settings->get('paymob.enabled');
    }

    /** Apple Pay is offered only with its own integration id. */
    public function supports(string $method): bool
    {
        return $method === 'APPLE_PAY' ? $this->applePayIntegration() !== null : in_array($method, self::CARD_METHODS, true);
    }

    /**
     * The integration ids for this payment: the one for the method chosen at checkout, else all.
     *
     * @return list<int>
     */
    public function integrations(?string $method = null): array
    {
        $card = $this->cardIntegration();
        $apple = $this->applePayIntegration();

        // Every method set up goes with the payment, so Paymob's page and the embedded form offer
        // them all; the one picked at checkout comes first.
        return array_values(array_unique(array_filter($method === 'APPLE_PAY' ? [$apple, $card] : [$card, $apple])));
    }

    /**
     * A new payment intention. Returns Paymob's answer: id, client_secret, intention_order_id, ...
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    public function createIntention(array $fields): array
    {
        $response = $this->send(fn () => $this->http()->withHeaders(['Authorization' => 'Token '.$this->secrets->get('paymob_secret_key')])->post('/v1/intention/', $fields));

        return $this->json($response, 'client_secret');
    }

    /** Paymob's Pixel (embedded checkout), pinned: its card and Apple Pay form inside our own payment page. */
    public const PIXEL_SCRIPT = 'https://cdn.jsdelivr.net/npm/paymob-pixel@1.2.8/main.js';

    /** The public key, for Pixel in the member's browser (never the secret key). */
    public function publicKey(): string
    {
        return (string) $this->secrets->get('paymob_public_key');
    }

    /**
     * The intention's client secret, from its Unified Checkout address (kept as the payment's
     * link); null when the link is not Paymob's. It is valid for an hour after the intention.
     */
    public function clientSecret(?string $checkoutUrl): ?string
    {
        parse_str((string) parse_url((string) $checkoutUrl, PHP_URL_QUERY), $query);
        $secret = $query['clientSecret'] ?? null;

        return is_string($secret) && $secret !== '' ? $secret : null;
    }

    /** Pixel shows the card form on our payment page (Admin → Integrations → Paymob), else Paymob's own page opens. */
    public function embedded(): bool
    {
        return (bool) $this->settings->get('paymob.embedded') && $this->publicKey() !== '';
    }

    /** Apple's domain verification file (Admin → Integrations → Paymob), served for Apple Pay on our own page. */
    public function appleDomainFile(): ?string
    {
        $file = trim((string) $this->settings->get('paymob.apple_domain_file'));

        return $file !== '' ? $file : null;
    }

    /** The secret key is saved, so payments can be refunded through Paymob. */
    public function canRefund(): bool
    {
        return filled($this->secrets->get('paymob_secret_key'));
    }

    /**
     * Refunds a paid transaction (all or part of it, never more than was paid) to the card it was
     * paid with, as Paymob's Refund API reference shows it: the secret key as "Token", and the
     * transaction id and amount in halalas both as text. Returns Paymob's refund transaction.
     *
     * @return array<string, mixed>
     */
    public function refund(string $transactionId, int $amountCents): array
    {
        $body = ['transaction_id' => $transactionId, 'amount_cents' => (string) $amountCents];
        $data = $this->json($this->send(fn () => $this->http()->withHeaders(['Authorization' => 'Token '.$this->secrets->get('paymob_secret_key')])
            ->post('/api/acceptance/void_refund/refund', $body)), 'id');
        if (! in_array($data['success'] ?? false, [true, 'true'], true)) {
            $message = $data['data']['message'] ?? $data['message'] ?? null;
            Log::warning('paymob.refund_declined', ['transaction' => $transactionId, 'message' => $message]);

            throw new PaymobException('refund_declined', null, is_string($message) ? mb_substr($message, 0, 300) : null);
        }

        return $data;
    }

    /** Paymob's page where the member pays this intention. */
    public function checkoutUrl(string $clientSecret): string
    {
        return $this->baseUrl().'/unifiedcheckout/?'.http_build_query(['publicKey' => (string) $this->secrets->get('paymob_public_key'), 'clientSecret' => $clientSecret]);
    }

    /**
     * Whether a transaction callback is Paymob's own: its "hmac" against our HMAC secret.
     *
     * @param  array<string, mixed>  $transaction  the callback's "obj"
     */
    public function signed(array $transaction, string $hmac): bool
    {
        $secret = (string) $this->secrets->get('paymob_hmac_secret');

        return $secret !== '' && $hmac !== '' && hash_equals(self::hmac($transaction, $secret), strtolower($hmac));
    }

    /**
     * Paymob's HMAC of a transaction: its 20 fields' values joined in order (booleans as
     * "true"/"false", missing ones empty), HMAC-SHA512 with the HMAC secret, in hex.
     *
     * @param  array<string, mixed>  $transaction
     */
    public static function hmac(array $transaction, string $secret): string
    {
        $joined = implode('', array_map(function (string $field) use ($transaction): string {
            $value = data_get($transaction, $field);

            return match (true) {
                is_bool($value) => $value ? 'true' : 'false',
                $value === null => '',
                default => (string) $value,
            };
        }, self::HMAC_FIELDS));

        return hash_hmac('sha512', $joined, $secret);
    }

    /** The optional API key is saved, so transactions can be read back. */
    public function canInquire(): bool
    {
        return filled($this->secrets->get('paymob_api_key'));
    }

    /**
     * A transaction as Paymob has it now (the same shape as the callback's "obj").
     *
     * @return array<string, mixed>
     */
    public function transaction(string $transactionId): array
    {
        $response = $this->send(fn () => $this->http()->get('/api/acceptance/transactions/'.rawurlencode($transactionId), ['token' => $this->authToken()]));

        return $this->json($response, 'id');
    }

    /** Signs in with the API key (the Accept API): for the "Test connection" button and transaction reads. */
    public function testConnection(): bool
    {
        Cache::forget($this->tokenKey());

        return $this->authToken() !== '';
    }

    private function authToken(): string
    {
        if (! $this->canInquire()) {
            throw new PaymobException('not_configured');
        }
        $cached = Cache::get($this->tokenKey());
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        $data = $this->json($this->send(fn () => $this->http()->post('/api/auth/tokens', ['api_key' => $this->secrets->get('paymob_api_key')])), 'token');
        // Their tokens last an hour; kept 50 minutes as a plain string.
        Cache::put($this->tokenKey(), (string) $data['token'], now()->addMinutes(50));

        return (string) $data['token'];
    }

    private function cardIntegration(): ?int
    {
        $id = (int) $this->settings->get('paymob.card_integration_id');

        return $id > 0 ? $id : null;
    }

    private function applePayIntegration(): ?int
    {
        $id = (int) $this->settings->get('paymob.applepay_integration_id');

        return $id > 0 ? $id : null;
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.paymob.base_url'), '/');
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl())->acceptJson()->asJson()->timeout(20)->connectTimeout(10);
    }

    /** @param callable(): Response $request */
    private function send(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException $exception) {
            Log::warning('paymob.unreachable', ['message' => $exception->getMessage()]);

            throw new PaymobException('unreachable');
        }
    }

    /**
     * Paymob's answer when it holds the expected field, or an error by its status code.
     *
     * @return array<string, mixed>
     */
    private function json(Response $response, string $expected): array
    {
        $data = $response->json();
        if ($response->successful() && is_array($data) && isset($data[$expected])) {
            return $data;
        }
        $code = match ($response->status()) {
            400 => 'bad_request',
            401, 403 => 'auth_failed',
            404 => 'not_found',
            default => 'provider_error',
        };
        $detail = is_array($data) ? ($data['detail'] ?? $data['message'] ?? $data['error'] ?? null) : null;
        $detail = is_string($detail) ? mb_substr($detail, 0, 300) : (is_array($detail) ? mb_substr((string) json_encode($detail, JSON_UNESCAPED_UNICODE), 0, 300) : null);
        // Never log keys or tokens: only the status, Paymob's message and its request id (for its support).
        Log::warning('paymob.error', ['status' => $response->status(), 'code' => $code, 'detail' => $detail, 'paymob_id' => $response->header('x-paymob-id')]);

        throw new PaymobException($code, $response->status(), $detail);
    }

    private function tokenKey(): string
    {
        return 'saas.paymob.token.'.md5((string) $this->secrets->get('paymob_api_key'));
    }
}
