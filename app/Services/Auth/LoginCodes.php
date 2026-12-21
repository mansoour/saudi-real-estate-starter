<?php

namespace App\Services\Auth;

use App\Billing\Payments\Checkout;
use App\Models\LoginCode;
use App\Models\User;
use App\Notifications\LoginCodeNotification;
use App\Services\WhatsApp\YCloudClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Codes for signing in by email or phone, without a password (the sign-in overlay). A code has six
 * digits, is kept as a keyed hash, works once, for a few minutes (config saas.login_codes) and a few
 * tries. Sending is limited per address and per connection. Email codes go by email; phone codes by
 * the configured sender (config saas.login_codes.phone_driver): "tawked" by SMS through Tawked Verify,
 * which makes and checks the code itself, or "whatsapp" through YCloud. Until that sender is set up,
 * phone codes are written to the log on a development machine and not offered anywhere else.
 */
class LoginCodes
{
    public const CHANNELS = ['email', 'phone'];

    /** The dialling codes offered for a phone, when the sender has no shorter list. */
    public const DIALS = ['SA' => '+966', 'AE' => '+971', 'KW' => '+965', 'QA' => '+974', 'BH' => '+973', 'OM' => '+968', 'EG' => '+20', 'JO' => '+962', 'GB' => '+44', 'US' => '+1'];

    /** At most one code a minute, and five an hour, to one address. */
    private const PER_MINUTE = 1;

    private const PER_HOUR = 5;

    /** At most twenty codes an hour from one connection. */
    private const PER_CONNECTION = 20;

    public function __construct(private readonly YCloudClient $whatsapp, private readonly TawkedVerify $tawked) {}

    /** What sends phone codes here: tawked, whatsapp, log (development only), or null for none. */
    public function phoneSender(): ?string
    {
        return match (true) {
            config('saas.login_codes.phone_driver') === 'tawked' && $this->tawked->configured() => 'tawked',
            config('saas.login_codes.phone_driver') === 'whatsapp' && $this->whatsapp->configured() => 'whatsapp',
            app()->environment(['local', 'testing']) => 'log',
            default => null,
        };
    }

    public function phoneAvailable(): bool
    {
        return $this->phoneSender() !== null;
    }

    /**
     * The countries whose phones can get a code (ISO code => dialling code).
     *
     * @return array<string, string>
     */
    public function phoneDials(): array
    {
        return $this->phoneSender() === 'tawked' ? TawkedVerify::COUNTRIES : self::DIALS;
    }

    /** The address in the one form codes and accounts use: a lower-case email, or a +… mobile number. */
    public static function normalize(string $channel, string $value): ?string
    {
        $value = trim($value);

        return match ($channel) {
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) ? mb_strtolower($value) : null,
            'phone' => Checkout::normalizeMobile($value),
            default => null,
        };
    }

    /** The account that signs in with this address, if any. */
    public function account(string $channel, string $destination): ?User
    {
        return User::query()->where($channel === 'email' ? 'email' : 'login_phone', $destination)->first();
    }

    /**
     * Sends a new code (the older unused ones stop working). Null when sent, else the seconds to wait.
     * Throws TawkedException when Tawked refuses the phone code.
     */
    public function send(string $channel, string $destination, ?string $ip): ?int
    {
        foreach ([
            ["login-code:minute:{$destination}", self::PER_MINUTE, 60],
            ["login-code:hour:{$destination}", self::PER_HOUR, 3600],
            ['login-code:ip:'.($ip ?? 'none'), self::PER_CONNECTION, 3600],
        ] as [$key, $limit, $seconds]) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                return RateLimiter::availableIn($key);
            }
        }
        RateLimiter::hit("login-code:minute:{$destination}", 60);
        RateLimiter::hit("login-code:hour:{$destination}", 3600);
        RateLimiter::hit('login-code:ip:'.($ip ?? 'none'), 3600);

        if ($channel === 'phone' && $this->phoneSender() === 'tawked') {
            return $this->sendWithTawked($destination, $ip);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->retireCodes($channel, $destination);
        LoginCode::query()->create([
            'channel' => $channel, 'destination' => $destination, 'code_hash' => $this->hash($code),
            'expires_at' => now()->addMinutes((int) config('saas.login_codes.minutes')), 'ip' => $ip,
        ]);

        $channel === 'email'
            ? Notification::route('mail', $destination)->notify(new LoginCodeNotification($code))
            : $this->sendToPhone($destination, $code);

        return null;
    }

    /** Whether the code is this address's current one: it is then used up. Each wrong try counts. */
    public function verify(string $channel, string $destination, string $code): bool
    {
        $login = LoginCode::query()->where('channel', $channel)->where('destination', $destination)
            ->whereNull('used_at')->where('expires_at', '>', now())->latest('id')->first();
        if ($login === null || $login->attempts >= (int) config('saas.login_codes.attempts')) {
            return false;
        }
        if ($login->provider_id !== null) {
            return $this->checkWithTawked($login, $code);
        }
        if (! hash_equals($login->code_hash, $this->hash(preg_replace('/\D/', '', $code) ?? ''))) {
            $login->increment('attempts');

            return false;
        }
        $login->update(['used_at' => now()]);

        return true;
    }

    /** Tawked makes the code: its verification id is kept in place of a hash. */
    private function sendWithTawked(string $phone, ?string $ip): ?int
    {
        try {
            $verification = $this->tawked->start($phone, app()->getLocale(), $ip);
        } catch (TawkedException $exception) {
            // Nothing went out: the customer may try again at once.
            RateLimiter::clear("login-code:minute:{$phone}");
            if (in_array($exception->reason, ['rate_limited', 'too_many_requests', 'ip_rate_limited'], true)) {
                return $exception->retryAfter ?? 60;
            }
            Log::warning('Tawked refused a sign-in code.', ['reason' => $exception->reason]);

            throw $exception;
        }

        $this->retireCodes('phone', $phone);
        $expires = rescue(fn () => Carbon::parse((string) $verification['expires_at']), null, false);
        LoginCode::query()->create([
            'channel' => 'phone', 'destination' => $phone, 'provider_id' => $verification['id'], 'ip' => $ip,
            'expires_at' => $expires ?? now()->addMinutes((int) config('saas.login_codes.minutes')),
        ]);

        return null;
    }

    /** Tawked counts the tries; a code it no longer accepts is retired here too. */
    private function checkWithTawked(LoginCode $login, string $code): bool
    {
        try {
            $status = $this->tawked->check((string) $login->provider_id, preg_replace('/\D/', '', $code) ?? '');
        } catch (TawkedException $exception) {
            Log::warning('Tawked could not check a sign-in code.', ['reason' => $exception->reason]);

            return false;
        }

        match ($status) {
            'verified' => $login->update(['used_at' => now()]),
            'invalid_code' => $login->increment('attempts'),
            default => $login->update(['used_at' => now()]),
        };

        return $status === 'verified';
    }

    private function retireCodes(string $channel, string $destination): void
    {
        LoginCode::query()->where('channel', $channel)->where('destination', $destination)->whereNull('used_at')->update(['used_at' => now()]);
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private function sendToPhone(string $phone, string $code): void
    {
        if (config('saas.login_codes.phone_driver') === 'whatsapp') {
            $this->whatsapp->sendTemplate($phone, (string) config('saas.login_codes.whatsapp_template'), app()->getLocale() === 'ar' ? 'ar' : 'en', [$code]);

            return;
        }
        // Local testing only (phoneAvailable() offers phone codes elsewhere only with a real sender).
        Log::info('Login code for '.$phone.': '.$code);
    }
}
