<?php

namespace App\Billing\Payments;

use App\Models\PaymentAccount;
use App\Settings\SettingsService;

/**
 * The ways to pay shown at checkout, each with its logo (public/images/payments/<code>.svg):
 * bank transfer and e-wallet transfer (into the accounts in Admin → Billing → Payment
 * accounts, with a receipt staff confirm), and online methods paid on the active provider's page (Paymob, or Tuwaiq Pay).
 * Staff switch each on or off; one switched off is not shown. An online method
 * also needs online payment to be on, a transfer at least one active account of its kind.
 */
class PaymentMethods
{
    /**
     * code => [kind (transfer|online), the payment account kind for a transfer, Tuwaiq Pay's code for an online method].
     */
    public const METHODS = [
        'bank_transfer' => ['transfer', 'bank', null],
        'wallet_transfer' => ['transfer', 'wallet', null],
        'mada' => ['online', null, 'MADA'],
        'visa' => ['online', null, 'VISA'],
        'mastercard' => ['online', null, 'MASTER'],
        'apple_pay' => ['online', null, 'APPLE_PAY'],
        'samsung_pay' => ['online', null, null],
        'google_pay' => ['online', null, null],
        'amex' => ['online', null, 'AMEX'],
        'maestro' => ['online', null, null],
        'tabby' => ['online', null, null],
        'tamara' => ['online', null, null],
    ];

    /** Switched on at first: transfers, until online payment is approved. */
    public const DEFAULT_ENABLED = ['bank_transfer', 'wallet_transfer'];

    public function __construct(private readonly SettingsService $settings, private readonly Checkout $checkout) {}

    /** @return list<string> */
    public function enabledCodes(): array
    {
        return array_values(array_intersect(array_keys(self::METHODS), (array) $this->settings->get('payments.methods_enabled')));
    }

    /** Switched on by staff and able to take a payment now. */
    public function available(string $code): bool
    {
        if (! isset(self::METHODS[$code]) || ! in_array($code, $this->enabledCodes(), true)) {
            return false;
        }
        [$kind, $accountKind] = self::METHODS[$code];

        return $kind === 'transfer'
            ? PaymentAccount::query()->where('is_active', true)->where('kind', $accountKind)->exists()
            // Online: the active provider is on and takes this method (Paymob needs an Apple Pay integration for it).
            : $this->checkout->available() && $this->checkout->supports(self::tuwaiqCode($code));
    }

    /** Some way to pay is open. */
    public function anyAvailable(): bool
    {
        return collect(array_keys(self::METHODS))->contains(fn (string $code) => $this->available($code));
    }

    public static function isTransfer(string $code): bool
    {
        return (self::METHODS[$code][0] ?? null) === 'transfer';
    }

    public static function accountKind(string $code): ?string
    {
        return self::METHODS[$code][1] ?? null;
    }

    /** Tuwaiq Pay's code for an online method, to offer only it on the payment page (null: all). */
    public static function tuwaiqCode(string $code): ?string
    {
        return self::METHODS[$code][2] ?? null;
    }

    public static function logo(string $code): string
    {
        return asset('images/payments/'.$code.'.svg');
    }

    /**
     * The methods a member can choose now, in order (those switched off are not shown).
     *
     * @return list<array{code: string, kind: string, available: bool}>
     */
    public function forCheckout(): array
    {
        return array_values(array_filter(
            array_map(fn (string $code) => ['code' => $code, 'kind' => self::METHODS[$code][0], 'available' => $this->available($code)], array_keys(self::METHODS)),
            fn (array $method) => $method['available'],
        ));
    }
}
