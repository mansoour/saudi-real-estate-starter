<?php

namespace App\Billing\Payments;

use App\Models\PaymentAccount;
use App\Settings\SettingsService;

/**
 * Which ways to pay are ready (online through Paymob or Tuwaiq Pay, or a bank transfer or
 * wallet), for the shop's checkout (App\Store\Orders\OrderPayments), and mobile numbers in
 * the form the providers need.
 */
class Checkout
{
    public function __construct(
        private readonly TuwaiqPayClient $tuwaiqPay,
        private readonly PaymobClient $paymob,
        private readonly SettingsService $settings,
    ) {}

    /** Online payment is on: the provider chosen in Admin → Integrations, switched on and set up. */
    public function available(): bool
    {
        return $this->provider() === 'paymob' ? $this->paymob->enabled() : $this->tuwaiqPay->enabled();
    }

    /** The online payment provider in use: Paymob, or Tuwaiq Pay (kept switched off for later). */
    public function provider(): string
    {
        return $this->settings->get('payments.provider') === 'tuwaiqpay' ? 'tuwaiqpay' : 'paymob';
    }

    /** Whether the active provider takes this method (an online method code of PaymentMethods). */
    public function supports(?string $method): bool
    {
        return $method === null || ($this->provider() === 'paymob' ? $this->paymob->supports($method) : true);
    }

    /** At least one bank account or wallet is listed for transfers. */
    public function transferAvailable(): bool
    {
        return PaymentAccount::query()->where('is_active', true)->exists();
    }

    /** Members can pay one way or another. */
    public function anyAvailable(): bool
    {
        return $this->available() || $this->transferAvailable();
    }

    /**
     * A mobile number in the +966… form Tuwaiq Pay requires: Saudi numbers may be typed as
     * 05XXXXXXXX, 5XXXXXXXX or 9665XXXXXXXX; other countries need their + code.
     */
    public static function normalizeMobile(string $mobile): ?string
    {
        $digits = preg_replace('/[^\d+]/', '', $mobile) ?? '';
        $digits = preg_replace('/^00/', '+', $digits) ?? $digits;

        return match (true) {
            preg_match('/^\+9665\d{8}$/', $digits) === 1 => $digits,
            preg_match('/^9665\d{8}$/', $digits) === 1 => '+'.$digits,
            preg_match('/^05\d{8}$/', $digits) === 1 => '+966'.substr($digits, 1),
            preg_match('/^5\d{8}$/', $digits) === 1 => '+966'.$digits,
            preg_match('/^\+[1-9]\d{7,14}$/', $digits) === 1 => $digits,
            default => null,
        };
    }
}
