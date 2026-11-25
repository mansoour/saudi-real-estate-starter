<?php

namespace App\Billing\Payments;

use App\Models\Payment;
use App\Models\Subscription;
use App\Notifications\MemberNotification;
use App\Settings\SettingsService;
use Illuminate\Support\Facades\Log;

/**
 * Before a paid plan ends (payments.renewal_days ahead), once per period: members with
 * auto-renew on get their next bill to pay, when recurring payments are switched on in
 * Admin → Integrations; everyone else gets a reminder to renew. Tuwaiq Pay has no stored
 * cards or recurring charges yet, so "auto-renew" means the renewal bill is prepared and
 * sent for the member to pay.
 */
class Renewals
{
    public function __construct(
        private readonly Checkout $checkout,
        private readonly SettingsService $settings,
    ) {}

    public function recurringEnabled(): bool
    {
        return (bool) $this->settings->get('payments.recurring_enabled') && $this->checkout->available();
    }

    /** @return int how many members were reminded or sent a renewal bill */
    public function run(): int
    {
        $due = Subscription::query()->current()
            ->whereIn('source', Payment::ONLINE)
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now()->addDays((int) $this->settings->get('payments.renewal_days')))
            ->whereNull('renewal_reminded_at')
            ->with(['user', 'plan', 'payment'])
            ->get();

        foreach ($due as $subscription) {
            $this->remind($subscription);
        }

        return $due->count();
    }

    private function remind(Subscription $subscription): void
    {
        $member = $subscription->user;
        $locale = $member->preferredLocale() ?? config('app.locale');
        $params = [
            'plan' => $subscription->plan->localized('name', $locale),
            'date' => $subscription->ends_at->timezone(config('saas.business_timezone'))->locale($locale)->translatedFormat('j F Y'),
        ];
        $subscription->update(['renewal_reminded_at' => now()]);

        // A newer period is already bought: nothing to remind about.
        $later = Subscription::query()->where('user_id', $member->id)->where('status', Subscription::ACTIVE)->where('starts_at', '>=', $subscription->ends_at)->exists();
        if ($later) {
            return;
        }

        if ($subscription->auto_renew && $this->recurringEnabled()) {
            $mobile = $subscription->payment?->customer_mobile;
            try {
                if ($mobile) {
                    $payment = $this->checkout->start($member, $subscription->plan, $subscription->billing_period ?? 'month', $mobile, renewal: true);
                    $member->notify(new MemberNotification('renewal_invoice', $params + ['amount' => number_format((float) $payment->amount, 2).' '.$payment->currency], route('billing.payment', $payment)));

                    return;
                }
            } catch (CheckoutException $exception) {
                Log::warning('payments.renewal_failed', ['subscription' => $subscription->id, 'reason' => $exception->reason]);
            }
        }

        $member->notify(new MemberNotification('subscription_ending', $params, route('billing.index')));
    }

    /**
     * Payments still waiting: asked again every few minutes (webhooks can be missed), and
     * expired once past the bill's end with nothing paid.
     *
     * @return int how many were checked
     */
    public function checkPending(PaymentSync $sync): int
    {
        $pending = Payment::query()->where('status', Payment::PENDING)
            ->where(fn ($q) => $q->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', now()->subMinutes(2)))
            ->orderBy('id')->limit(100)->get();

        foreach ($pending as $payment) {
            if ($payment->isTransfer()) {
                // A transfer waits for its receipt until its own date; there is nothing to ask Tuwaiq Pay.
                if ($payment->expires_at?->isPast()) {
                    $payment->update(['status' => Payment::EXPIRED]);
                }

                continue;
            }
            if (! $payment->transaction_id) {
                // The bill was never created; nothing to ask Tuwaiq Pay about.
                if ($payment->created_at->lte(now()->subHour())) {
                    $payment->update(['status' => Payment::EXPIRED]);
                }

                continue;
            }
            $sync->refresh($payment);
        }

        return $pending->count();
    }
}
