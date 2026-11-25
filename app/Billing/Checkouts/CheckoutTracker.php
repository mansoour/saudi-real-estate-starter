<?php

namespace App\Billing\Checkouts;

use App\Billing\Payments\Checkout;
use App\Billing\Payments\PaymentMethods;
use App\Models\CheckoutAttempt;
use App\Models\Payment;
use App\Models\Plan;
use App\Notifications\StaffAlerts;
use App\Services\Analytics\VisitTracker;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * Follows a checkout from the moment it opens, for members and visitors alike: where they came
 * from, every change made on the page (period, payment method, bank, phone, terms, promo code,
 * the buttons pressed), signing up or in, the payment it led to and whether it was paid. The
 * plan and period it opened with are the starting point, not changes. A phone number is kept
 * only once sent (continuing to sign up, or paying); while it is typed, only whether it looks
 * valid. Never stops a page: a failure here is ignored.
 */
class CheckoutTracker
{
    /** Session key: plan code => the open checkout's token. */
    private const SESSION = 'checkout_attempts';

    /** A member's checkout for the same plan within this many days is the same checkout. */
    private const SAME_DAYS = 7;

    public function __construct(private readonly VisitTracker $visits) {}

    /**
     * The checkout page opened (or opened again) with what is chosen now; its token for the page's
     * script, or null for robots or when it could not be noted.
     */
    public function opened(Request $request, Plan $plan, string $period, ?string $method, ?string $account, ?string $promo): ?string
    {
        if (! $request->hasSession() || preg_match(VisitTracker::BOTS, (string) $request->userAgent())) {
            return null;
        }

        try {
            $now = now();
            $attempt = $this->current($request, $plan) ?? new CheckoutAttempt([
                'token' => Str::random(32),
                'plan_id' => $plan->id,
                'entry' => $this->entry($request),
                'stage' => 'checkout',
                'events' => [],
                'started_at' => $now,
                'locale' => app()->getLocale(),
            ]);
            $new = ! $attempt->exists;
            $attempt->fill([
                'user_id' => $request->user()?->id ?? $attempt->user_id,
                'visitor_uuid' => $this->visits->visitorKey($request),
                'visit_uuid' => $this->visits->currentVisit($request) ?? $attempt->visit_uuid,
                'period' => $period,
                'method' => $method,
                'payment_account_id' => is_numeric($account) ? (int) $account : null,
                'promo' => $promo,
                'last_seen_at' => $now,
            ])->save();
            $request->session()->put(self::SESSION.'.'.$plan->code, $attempt->token);
            if ($new) {
                StaffAlerts::send('staff_checkout_opened', [
                    'name' => $request->user()?->name ?? '—',
                    'plan' => (string) $plan->localized('name'),
                    'period' => (string) __('billing.periods.'.$period),
                ], route('admin.checkouts.index'), except: $request->user());
            }

            return $attempt->token;
        } catch (Throwable) {
            return null;
        }
    }

    /** A change made on the checkout page (sent by resources/js/checkout-tracker.ts). */
    public function changed(Request $request, string $token, string $type, string $value): void
    {
        // Only a checkout opened in this browser session.
        if (! in_array($token, (array) $request->session()->get(self::SESSION, []), true)) {
            return;
        }
        $attempt = CheckoutAttempt::query()->where('token', $token)->first();
        if (! $attempt || ($value = $this->clean($type, $value)) === null) {
            return;
        }

        $field = ['period' => 'period', 'method' => 'method', 'account' => 'payment_account_id', 'promo' => 'promo'][$type] ?? null;
        $from = $field ? (string) $attempt->{$field} : null;
        if ($field && $from === $value) {
            return;
        }
        $changes = ['last_seen_at' => now(), 'events' => $this->append($attempt, ['type' => $type, 'from' => $from, 'to' => $value])];
        if ($field) {
            $changes[$field] = $field === 'payment_account_id' ? (int) $value : $value;
        }
        if ($type === 'submit' && $value !== 'pay') {
            $changes['stage'] = $this->later($attempt->stage, 'signup');
        }
        $attempt->update($changes);
    }

    /** A visitor went on to sign up or sign in, with what they chose and the phone they gave. */
    public function continued(Request $request, Plan $plan, string $period, ?string $mobile): void
    {
        $attempt = $this->current($request, $plan);
        $attempt?->update([
            'period' => $period,
            'mobile' => $mobile ? Checkout::normalizeMobile($mobile) ?? $attempt->mobile : $attempt->mobile,
            'stage' => $this->later($attempt->stage, 'signup'),
            'last_seen_at' => now(),
        ]);
    }

    /** The payment was started from checkout. */
    public function paymentStarted(Request $request, Plan $plan, Payment $payment): void
    {
        try {
            $attempt = $this->current($request, $plan);
            $attempt?->update([
                'user_id' => $payment->user_id,
                'payment_id' => $payment->id,
                'period' => $payment->period,
                'mobile' => $payment->customer_mobile ?? $attempt->mobile,
                'stage' => $this->later($attempt->stage, 'payment'),
                'last_seen_at' => now(),
            ]);
        } catch (Throwable) {
            // As above.
        }
    }

    /** Paid: its checkout, and the member's other open ones for that plan, are done. */
    public function paid(Payment $payment): void
    {
        CheckoutAttempt::query()->abandoned()
            ->where(fn ($query) => $query->where('payment_id', $payment->id)
                ->when($payment->user_id && $payment->plan_id, fn ($q) => $q->orWhere(fn ($q) => $q->where('user_id', $payment->user_id)->where('plan_id', $payment->plan_id))))
            ->update(['stage' => 'paid', 'completed_at' => now()]);
    }

    private function current(Request $request, Plan $plan): ?CheckoutAttempt
    {
        $token = $request->hasSession() ? $request->session()->get(self::SESSION.'.'.$plan->code) : null;
        $attempt = $token ? CheckoutAttempt::query()->abandoned()->where('token', $token)->first() : null;

        return $attempt ?? ($request->user() ? CheckoutAttempt::query()->abandoned()->where('user_id', $request->user()->id)->where('plan_id', $plan->id)
            ->where('last_seen_at', '>=', now()->subDays(self::SAME_DAYS))->latest('id')->first() : null);
    }

    /** From the pricing page, another page of the site, or outside (another site, a link, typed in). */
    private function entry(Request $request): string
    {
        $referrer = (string) $request->headers->get('referer');
        $host = parse_url($referrer, PHP_URL_HOST);
        if (! $host || $host !== $request->getHost()) {
            return 'outside';
        }

        return str_starts_with((string) parse_url($referrer, PHP_URL_PATH), '/pricing') ? 'pricing' : 'site';
    }

    /** A value as recorded, or null when it is not one the page can send. */
    private function clean(string $type, string $value): ?string
    {
        $value = trim($value);

        return match ($type) {
            'period' => array_key_exists($value, Plan::PERIODS) ? $value : null,
            'method' => array_key_exists($value, PaymentMethods::METHODS) ? $value : null,
            'account' => ctype_digit($value) && strlen($value) <= 10 ? $value : null,
            'mobile' => in_array($value, ['valid', 'invalid', 'cleared'], true) ? $value : null,
            'accept' => in_array($value, ['on', 'off'], true) ? $value : null,
            'promo' => preg_match('/^[A-Za-z0-9_-]{1,40}$/', $value) ? strtoupper($value) : null,
            'submit' => in_array($value, ['pay', 'register', 'login'], true) ? $value : null,
            default => null,
        };
    }

    /**
     * @param  array<string, string|null>  $event
     * @return list<array<string, string|null>>
     */
    private function append(CheckoutAttempt $attempt, array $event): array
    {
        return array_slice([...($attempt->events ?? []), ['at' => now()->toIso8601String(), ...$event]], -CheckoutAttempt::MAX_EVENTS);
    }

    private function later(string $stage, string $reached): string
    {
        return array_search($reached, CheckoutAttempt::STAGES, true) > array_search($stage, CheckoutAttempt::STAGES, true) ? $reached : $stage;
    }
}
