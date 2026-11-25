<?php

namespace Tests\Unit;

use App\Security\Totp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    // RFC 6238 appendix B, SHA-1 key "12345678901234567890" (base32 below). The RFC lists
    // 8-digit codes; 6-digit codes are their last six digits.
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    /**
     * @return array<string, array{int, string}>
     */
    public static function rfcVectors(): array
    {
        return [
            't=59' => [59, '287082'],
            't=1111111109' => [1111111109, '081804'],
            't=1111111111' => [1111111111, '050471'],
            't=1234567890' => [1234567890, '005924'],
            't=2000000000' => [2000000000, '279037'],
        ];
    }

    #[DataProvider('rfcVectors')]
    public function test_codes_match_the_rfc_6238_test_vectors(int $timestamp, string $expected): void
    {
        $totp = new Totp;

        $this->assertSame($expected, $totp->codeAt(self::RFC_SECRET, $totp->timeStep($timestamp)));
    }

    public function test_base32_round_trips(): void
    {
        $totp = new Totp;

        $this->assertSame(self::RFC_SECRET, $totp->base32Encode('12345678901234567890'));
        $this->assertSame('12345678901234567890', $totp->base32Decode(strtolower(self::RFC_SECRET)));
        $this->assertSame(32, strlen($totp->generateSecret()));
    }

    public function test_verify_allows_one_step_of_drift_and_rejects_older_or_replayed_codes(): void
    {
        $totp = new Totp;
        $now = 1_900_000_000;
        $step = $totp->timeStep($now);

        $this->assertSame($step - 1, $totp->verify(self::RFC_SECRET, $totp->codeAt(self::RFC_SECRET, $step - 1), timestamp: $now));
        $this->assertSame($step + 1, $totp->verify(self::RFC_SECRET, $totp->codeAt(self::RFC_SECRET, $step + 1), timestamp: $now));
        $this->assertNull($totp->verify(self::RFC_SECRET, $totp->codeAt(self::RFC_SECRET, $step - 2), timestamp: $now));

        $code = $totp->codeAt(self::RFC_SECRET, $step);
        $this->assertNull($totp->verify(self::RFC_SECRET, $code, lastUsedStep: $step, timestamp: $now));
    }

    public function test_verify_rejects_malformed_input(): void
    {
        $totp = new Totp;

        $this->assertNull($totp->verify(self::RFC_SECRET, 'abcdef'));
        $this->assertNull($totp->verify(self::RFC_SECRET, '12345'));
    }

    public function test_provisioning_uri_is_standard(): void
    {
        $uri = (new Totp)->provisioningUri(self::RFC_SECRET, 'staff@example.test', 'Starter');

        $this->assertStringStartsWith('otpauth://totp/Starter:staff%40example.test?secret='.self::RFC_SECRET, $uri);
        $this->assertStringContainsString('issuer=Starter', $uri);
        $this->assertStringContainsString('digits=6', $uri);
    }
}
