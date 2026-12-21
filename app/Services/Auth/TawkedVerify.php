<?php

namespace App\Services\Auth;

use App\Settings\SecretStore;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Phone sign-in codes by SMS through Tawked Verify (https://docs.tawked.com), with the key entered in
 * Admin → Integrations. Tawked makes the code, sends it and checks it: start() returns its
 * verification, check() what the customer typed. Tawked sends to Saudi, Kuwaiti, Qatari and Omani
 * mobiles only. A refused call throws TawkedException with Tawked's error code.
 */
class TawkedVerify
{
    private const BASE = 'https://tawked.com/v1/verify';

    /** The countries Tawked sends codes to (ISO code => dialling code). */
    public const COUNTRIES = ['SA' => '+966', 'KW' => '+965', 'QA' => '+974', 'OM' => '+968'];

    public function __construct(private readonly SecretStore $secrets) {}

    public function configured(): bool
    {
        return filled($this->secrets->get('tawked_api_key'));
    }

    /** Whether the saved key is a sandbox key (codes reach only the Tawked account owner's phone). */
    public function testMode(): bool
    {
        return str_starts_with((string) $this->secrets->get('tawked_api_key'), 'tk_test_');
    }

    /**
     * Sends a code to the phone (+9665…).
     *
     * @return array{id: string, expires_at: ?string}
     */
    public function start(string $to, string $language, ?string $ip): array
    {
        $body = $this->call('start', array_filter([
            'to' => $to,
            'channel' => 'sms',
            'lang' => $language === 'en' ? 'en' : 'ar',
            'client_ip' => $ip,
            'autofill' => 'web',
        ]), ['Idempotency-Key' => (string) Str::uuid()]);
        if (! is_string($body['id'] ?? null) || $body['id'] === '') {
            throw new TawkedException('invalid_response');
        }

        return ['id' => $body['id'], 'expires_at' => is_string($body['expires_at'] ?? null) ? $body['expires_at'] : null];
    }

    /**
     * What Tawked says of the typed code: verified, invalid_code, too_many_attempts, expired,
     * failed or canceled.
     */
    public function check(string $id, string $code): string
    {
        $body = $this->call('check', ['id' => $id, 'code' => $code]);

        return ($body['verified'] ?? false) === true ? 'verified' : (string) ($body['status'] ?? 'failed');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    private function call(string $action, array $payload, array $headers = []): array
    {
        try {
            $response = Http::timeout(15)->acceptJson()->asJson()->withHeaders($headers)
                ->withToken((string) $this->secrets->get('tawked_api_key'))
                ->post(self::BASE.'/'.$action, $payload);
        } catch (ConnectionException) {
            throw new TawkedException('connection_failed');
        }
        if ($response->failed()) {
            throw new TawkedException((string) ($response->json('error') ?: 'http_'.$response->status()), (int) $response->header('Retry-After') ?: null);
        }

        return (array) $response->json();
    }
}
