<?php

namespace App\Extension;

use App\Exceptions\ApiException;
use App\Models\ExtensionPairing;
use App\Models\User;
use App\Notifications\StaffAlerts;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Device-code style pairing for the Chrome extension (architecture §7):
 *
 * 1. The extension calls start() and keeps the returned secret; it shows the short code.
 * 2. The signed-in member types that code on the website: approve().
 * 3. The extension polls exchange() with its secret and receives a scoped token once.
 *
 * Codes are short-lived and single-use; the token works only on extension endpoints,
 * expires, and is revocable from Connected devices. Nothing travels in a URL.
 */
class ExtensionPairingService
{
    public const TOKEN_NAME = 'chrome-extension';

    public const ABILITY = 'extension';

    public const CODE_MINUTES = 10;

    public const TOKEN_DAYS = 90;

    public const POLL_SECONDS = 3;

    /** Unambiguous characters only (no 0/O, 1/I/L). */
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array{pairing: ExtensionPairing, secret: string}
     */
    public function start(?string $extensionVersion, ?string $platform): array
    {
        $secret = Str::random(64);

        $pairing = ExtensionPairing::create([
            'user_code' => $this->uniqueCode(),
            'secret_hash' => hash('sha256', $secret),
            'extension_version' => $extensionVersion,
            'platform' => $platform,
            'expires_at' => now()->addMinutes(self::CODE_MINUTES),
        ]);

        return ['pairing' => $pairing, 'secret' => $secret];
    }

    public function approve(User $user, string $userCode): ExtensionPairing
    {
        $code = self::normalizeCode($userCode);

        $pairing = ExtensionPairing::query()
            ->where('user_code', $code)
            ->whereNull('approved_at')
            ->whereNull('completed_at')
            ->where('expires_at', '>', now())
            ->first();

        if (! $pairing) {
            throw new ApiException('pairing_code_invalid', 422);
        }

        $pairing->forceFill(['user_id' => $user->id, 'approved_at' => now()])->save();
        StaffAlerts::send('staff_extension_connected', ['name' => $user->name], route('admin.extension.index'), except: $user);

        return $pairing;
    }

    /**
     * @return array{status: 'pending'}|array{status: 'approved', token: string, expires_at: string}
     */
    public function exchange(ExtensionPairing $pairing, string $secret): array
    {
        if (! hash_equals($pairing->secret_hash, hash('sha256', $secret))) {
            throw new ApiException('not_found', 404);
        }

        if (! $pairing->isOpen()) {
            throw new ApiException('pairing_expired', 410);
        }

        if ($pairing->approved_at === null) {
            return ['status' => 'pending'];
        }

        return DB::transaction(function () use ($pairing) {
            /** @var ExtensionPairing $locked */
            $locked = ExtensionPairing::query()->lockForUpdate()->findOrFail($pairing->getKey());

            if ($locked->completed_at !== null) {
                throw new ApiException('pairing_expired', 410);
            }

            $expiresAt = now()->addDays(self::TOKEN_DAYS);
            $token = $locked->user->createToken(self::TOKEN_NAME, [self::ABILITY], $expiresAt);

            $locked->forceFill(['completed_at' => now(), 'token_id' => $token->accessToken->getKey()])->save();
            $this->audit->record('extension.connected', $token->accessToken, ['version' => $locked->extension_version], actor: $locked->user);

            return ['status' => 'approved', 'token' => $token->plainTextToken, 'expires_at' => $expiresAt->toIso8601String()];
        });
    }

    public function revoke(User $user, PersonalAccessToken $token): void
    {
        $token->delete();
        $this->audit->record('extension.disconnected', $token, actor: $user);
    }

    public static function isExtensionToken(mixed $token): bool
    {
        return $token instanceof PersonalAccessToken && $token->name === self::TOKEN_NAME;
    }

    public static function normalizeCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
    }

    private function uniqueCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (ExtensionPairing::query()->where('user_code', $code)->where('expires_at', '>', now())->exists());

        return $code;
    }
}
