<?php

namespace App\Billing\Payments;

use App\Billing\Promos;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\Plan;
use App\Models\PromoCode;
use App\Models\UsagePack;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Settings\SettingsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Starts a one-time payment for a plan period (or an extra-use pack): works out the price
 * (with any active discount and promo code), records a pending payment and either asks Tuwaiq
 * Pay for a bill (a payment link) or, for a bank transfer or wallet, waits for the member's
 * receipt. Nothing is granted here: the plan starts (or the uses are added) only when
 * PaymentSync confirms an online payment or staff confirm a transfer's receipt. There is no
 * subscription: each payment covers one period.
 */
class Checkout
{
    public function __construct(
        private readonly TuwaiqPayClient $tuwaiqPay,
        private readonly PaymobClient $paymob,
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
        private readonly Promos $promos,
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
     * A payment by bank transfer or wallet into $account, waiting for the member's receipt.
     * An open one for the same plan, period, price and account is reused.
     *
     * @throws CheckoutException when the plan can't be bought or the account is not offered
     */
    public function startTransfer(User $user, Plan $plan, string $period, PaymentAccount $account, string $mobile, ?PromoCode $promo = null): Payment
    {
        if (! $account->is_active) {
            throw new CheckoutException('unavailable');
        }
        if ($promo !== null && ($problem = $this->promos->problem($promo, $user, $plan, $period)) !== null) {
            throw new CheckoutException('promo_'.$problem);
        }
        $original = $this->saleAmount($plan, $period);
        $amount = $this->amount($plan, $period, $promo);
        if ($amount === null) {
            throw new CheckoutException('not_for_sale');
        }

        return $this->openTransfer($user, $account, $mobile, $this->planItem($plan, $period, $amount, $original, $promo), ['plan' => $plan->code, 'period' => $period, 'promo' => $promo?->code]);
    }

    /**
     * Extra-use packs (one or several, mixed across features) paid by bank transfer or wallet
     * into $account, in one payment waiting for the member's receipt.
     *
     * @param  Collection<int, UsagePack>  $packs
     *
     * @throws CheckoutException when a pack or the account is not offered
     */
    public function startPackTransfer(User $user, Collection $packs, PaymentAccount $account, string $mobile): Payment
    {
        if (! $account->is_active || $packs->isEmpty() || $packs->contains(fn (UsagePack $pack) => ! $pack->is_active)) {
            throw new CheckoutException('unavailable');
        }

        return $this->openTransfer($user, $account, $mobile, $this->packItem($packs), ['packs' => $packs->pluck('id')->all()]);
    }

    /**
     * Extra-use packs paid online: one pending payment with its Tuwaiq Pay link.
     *
     * @param  Collection<int, UsagePack>  $packs
     *
     * @throws CheckoutException when online payment is off or Tuwaiq Pay refuses
     */
    public function startPack(User $user, Collection $packs, string $mobile, ?string $only = null): Payment
    {
        if (! $this->available() || $packs->isEmpty() || $packs->contains(fn (UsagePack $pack) => ! $pack->is_active)) {
            throw new CheckoutException('unavailable');
        }
        if (! isset(TuwaiqPayClient::CURRENCIES[$packs->first()->currency])) {
            throw new CheckoutException('currency');
        }
        $description = $packs->map(fn (UsagePack $pack) => $pack->label('en'))->implode(' + ');

        return $this->openOnline($user, $mobile, $this->packItem($packs), __('billing.bill_description_pack', ['pack' => $description], 'en'), $only, false, ['packs' => $packs->pluck('id')->all()]);
    }

    /**
     * The price a member pays now for a plan period, after any active discount; null when
     * the plan is not sold for that period.
     */
    public function amount(Plan $plan, string $period, ?PromoCode $promo = null): ?float
    {
        $price = $this->saleAmount($plan, $period);

        return $price === null || $promo === null ? $price : $this->promos->apply($price, $plan, $promo)['amount'];
    }

    /** The price after the plan's own sale, before any promo code. */
    public function saleAmount(Plan $plan, string $period): ?float
    {
        if ($plan->is_free || ! $plan->on_sale) {
            return null;
        }
        $price = $plan->offeredPrices()[$period] ?? null;
        if ($price === null || $price <= 0) {
            return null;
        }
        $percent = $plan->activeDiscount()['percent'] ?? 0;

        return round($price * (100 - $percent) / 100, 2);
    }

    /**
     * A pending payment with its Tuwaiq Pay link. An unexpired one for the same plan and
     * period is reused, so going back and paying again never creates a second bill.
     *
     * @throws CheckoutException when the plan can't be bought or Tuwaiq Pay refuses
     */
    public function start(User $user, Plan $plan, string $period, string $mobile, bool $renewal = false, ?PromoCode $promo = null, ?string $only = null): Payment
    {
        if (! $this->available()) {
            throw new CheckoutException('unavailable');
        }
        if ($promo !== null && ($problem = $this->promos->problem($promo, $user, $plan, $period)) !== null) {
            throw new CheckoutException('promo_'.$problem);
        }
        $original = $this->saleAmount($plan, $period);
        $amount = $this->amount($plan, $period, $promo);
        if ($amount === null) {
            throw new CheckoutException('not_for_sale');
        }
        if ($this->provider() === 'tuwaiqpay' && ! isset(TuwaiqPayClient::CURRENCIES[$plan->currency])) {
            throw new CheckoutException('currency');
        }

        $description = __('billing.bill_description', [
            'plan' => $plan->localized('name', 'en'),
            'period' => __('billing.periods.'.$period, [], 'en'),
        ], 'en');

        return $this->openOnline($user, $mobile, $this->planItem($plan, $period, $amount, $original, $promo), $description, $only, $renewal, ['plan' => $plan->code, 'period' => $period, 'promo' => $promo?->code]);
    }

    /**
     * What a plan period's payment records: the plan, period, price and any discounts.
     *
     * @return array<string, mixed>
     */
    private function planItem(Plan $plan, string $period, float $amount, ?float $original, ?PromoCode $promo): array
    {
        return [
            'plan_id' => $plan->id,
            'usage_pack_id' => null,
            'period' => $period,
            'amount' => $amount,
            'currency' => $plan->currency,
            'discount_percent' => $plan->activeDiscount()['percent'] ?? null,
            'promo_code_id' => $promo?->id,
            'original_amount' => $promo ? $original : null,
            'promo_discount' => $promo ? round($original - $amount, 2) : null,
        ];
    }

    /**
     * What a payment for packs records: each pack as it is now (feature, uses, price) and the
     * total (no promo codes; packs carry their own discount).
     *
     * @param  Collection<int, UsagePack>  $packs
     * @return array<string, mixed>
     */
    private function packItem(Collection $packs): array
    {
        return [
            'plan_id' => null,
            'usage_pack_id' => $packs->count() === 1 ? $packs->first()->id : null,
            'pack_items' => $packs->map(fn (UsagePack $pack) => ['pack' => $pack->id, 'feature' => $pack->feature_code, 'amount' => $pack->amount, 'price' => (float) $pack->price])->values()->all(),
            'period' => null,
            'amount' => round((float) $packs->sum('price'), 2),
            'currency' => $packs->first()->currency,
            'promo_code_id' => null,
        ];
    }

    /**
     * A transfer payment for $item, waiting for the receipt. An open one for the same item,
     * price and account is reused.
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $audit
     */
    private function openTransfer(User $user, PaymentAccount $account, string $mobile, array $item, array $audit): Payment
    {
        $open = isset($item['pack_items']) ? null : Payment::query()->awaiting()->where('user_id', $user->id)->where('provider', Payment::TRANSFER)->where('payment_account_id', $account->id)
            ->where(collect($item)->only(['plan_id', 'usage_pack_id', 'period', 'amount', 'promo_code_id'])->all())->latest()->first();
        if ($open) {
            return $open;
        }

        $payment = Payment::query()->create([
            ...$item,
            'user_id' => $user->id,
            'provider' => Payment::TRANSFER,
            'payment_account_id' => $account->id,
            'payment_method' => $account->kind === 'bank' ? 'BANK_TRANSFER' : 'WALLET',
            'status' => Payment::PENDING,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'customer_mobile' => $mobile,
            'expires_at' => now()->addDays((int) $this->settings->get('payments.transfer_days')),
        ]);
        $this->audit->record('payments.transfer_started', $payment, [...$audit, 'amount' => $item['amount'], 'account' => $account->id], actor: $user);

        return $payment;
    }

    /**
     * A pending online payment for $item with its Tuwaiq Pay link. An unexpired one for the
     * same item and price is reused, so going back and paying again never creates a second bill.
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $audit
     *
     * @throws CheckoutException when Tuwaiq Pay refuses
     */
    private function openOnline(User $user, string $mobile, array $item, string $description, ?string $only, bool $renewal, array $audit): Payment
    {
        $open = isset($item['pack_items']) ? null : Payment::query()->awaiting()->where('user_id', $user->id)
            ->where(collect($item)->only(['plan_id', 'usage_pack_id', 'period', 'amount', 'promo_code_id'])->all())->whereNotNull('payment_link')->latest()->first();
        if ($open) {
            return $open;
        }

        if ($this->provider() === 'paymob') {
            return $this->openPaymob($user, $mobile, $item, $description, $only, $renewal, $audit);
        }

        $payment = Payment::query()->create([
            ...$item,
            'user_id' => $user->id,
            'provider' => 'tuwaiqpay',
            'status' => Payment::PENDING,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'customer_mobile' => $mobile,
            'is_renewal' => $renewal,
        ]);

        $days = (int) $this->settings->get('payments.bill_days');
        try {
            $bill = $this->tuwaiqPay->createBill([
                'amount' => (float) $item['amount'],
                'actionDateInDays' => $days,
                'currencyId' => TuwaiqPayClient::CURRENCIES[$item['currency']],
                // The method the member chose at checkout (mada, Apple Pay…), else every method switched on.
                'supportedPaymentMethods' => $only !== null && in_array($only, TuwaiqPayClient::METHODS, true) ? [$only] : $this->methods(),
                'description' => $description.' ('.$payment->reference().')',
                'customerName' => $user->name,
                'customerMobilePhone' => $mobile,
                'customerEmail' => $user->email,
                'includeVat' => (bool) $this->settings->get('payments.include_vat'),
            ]);
        } catch (TuwaiqPayException $exception) {
            $payment->update(['status' => Payment::FAILED, 'failure_reason' => $exception->reason]);
            $this->audit->record('payments.bill_failed', $payment, ['reason' => $exception->reason], result: 'failure', actor: $user);

            throw new CheckoutException('provider', $exception->reason);
        }

        $payment->update([
            'transaction_id' => $bill['transactionId'] ?? null,
            'merchant_transaction_id' => $bill['merchantTransactionId'] ?? null,
            'bill_id' => isset($bill['billId']) ? (string) $bill['billId'] : null,
            'payment_link' => $bill['link'] ?? null,
            'provider_status' => $bill['status'] ?? 'PENDING',
            // Tuwaiq Pay's test environment ends bills after 3 hours and reports expireDate in
            // Saudi time; production follows actionDateInDays. Using our own clock avoids both.
            'expires_at' => $this->tuwaiqPay->environment() === 'production' ? now()->addDays($days) : now()->addHours(3),
        ]);
        $this->audit->record('payments.bill_created', $payment, [...$audit, 'amount' => $item['amount']], actor: $user);

        return $payment;
    }

    /**
     * A pending Paymob payment: an intention for its amount (in halalas), paid on Paymob's
     * Unified Checkout. Our reference goes as special_reference and comes back with the
     * transaction (obj.order.merchant_order_id); the member returns to the payment's page.
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $audit
     *
     * @throws CheckoutException when Paymob refuses
     */
    private function openPaymob(User $user, string $mobile, array $item, string $description, ?string $only, bool $renewal, array $audit): Payment
    {
        $payment = Payment::query()->create([
            ...$item,
            'user_id' => $user->id,
            'provider' => 'paymob',
            'status' => Payment::PENDING,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'customer_mobile' => $mobile,
            'is_renewal' => $renewal,
        ]);
        // Unique per attempt (Paymob refuses a reference used before).
        $reference = $payment->reference().'-'.Str::lower(Str::random(6));
        $cents = (int) round((float) $item['amount'] * 100);
        $names = preg_split('/\s+/u', trim((string) $user->name)) ?: [];
        $first = (string) ($names[0] ?? '') ?: 'NA';
        $last = trim(implode(' ', array_slice($names, 1))) ?: $first;

        try {
            $intention = $this->paymob->createIntention([
                'amount' => $cents,
                'currency' => (string) $item['currency'],
                // The method the member chose at checkout (mada, Apple Pay…), else every one set up.
                'payment_methods' => $this->paymob->integrations($only),
                'items' => [['name' => mb_substr($description, 0, 50), 'amount' => $cents, 'description' => $description.' ('.$payment->reference().')', 'quantity' => 1]],
                'billing_data' => [
                    'first_name' => $first, 'last_name' => $last, 'email' => (string) $user->email, 'phone_number' => $mobile,
                    'apartment' => 'NA', 'floor' => 'NA', 'street' => 'NA', 'building' => 'NA', 'city' => 'NA', 'state' => 'NA', 'country' => 'SAU',
                ],
                'special_reference' => $reference,
                'notification_url' => route('webhooks.paymob'),
                'redirection_url' => route('billing.payment', $payment),
                'extras' => ['payment' => $payment->id],
            ]);
        } catch (PaymobException $exception) {
            $payment->update(['status' => Payment::FAILED, 'failure_reason' => $exception->reason]);
            $this->audit->record('payments.bill_failed', $payment, ['reason' => $exception->reason, 'provider' => 'paymob'], result: 'failure', actor: $user);

            throw new CheckoutException('provider', $exception->reason);
        }

        $payment->update([
            'merchant_transaction_id' => $reference,
            // Paymob's order for this intention: the transaction callback names it too.
            'bill_id' => isset($intention['intention_order_id']) ? (string) $intention['intention_order_id'] : null,
            'payment_link' => $this->paymob->checkoutUrl((string) $intention['client_secret']),
            'provider_status' => 'PENDING',
            'expires_at' => now()->addDays(max(1, (int) $this->settings->get('payments.bill_days'))),
        ]);
        $this->audit->record('payments.bill_created', $payment, [...$audit, 'amount' => $item['amount'], 'provider' => 'paymob'], actor: $user);

        return $payment;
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

    /** @return list<string> */
    private function methods(): array
    {
        $chosen = array_values(array_intersect(explode(',', (string) $this->settings->get('payments.methods')), TuwaiqPayClient::METHODS));

        return $chosen ?: ['MADA', 'VISA', 'MASTER'];
    }
}
