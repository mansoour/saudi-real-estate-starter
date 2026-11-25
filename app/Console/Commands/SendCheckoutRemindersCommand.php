<?php

namespace App\Console\Commands;

use App\Billing\Promos;
use App\Models\CheckoutAttempt;
use App\Models\Payment;
use App\Notifications\MemberNotification;
use App\Settings\SettingsService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('saas:checkout-reminders')]
#[Description('Remind members who left checkout before paying, as set in Billing → Abandoned checkouts')]
class SendCheckoutRemindersCommand extends Command
{
    /**
     * Each member's latest checkout left unpaid, when reminders are on: the first reminder some hours
     * after they left it, the next ones some hours apart, up to the number set and only within the
     * days set. A checkout whose transfer staff are checking, or a member who has paid since, gets
     * none. The reminder leads back to their choices (or to the payment waiting for them), with the
     * promo code set, if any; members can turn it off in their notification settings.
     */
    public function handle(SettingsService $settings, Promos $promos): int
    {
        if (! $settings->get('checkouts.reminders')) {
            return self::SUCCESS;
        }
        $count = (int) $settings->get('checkouts.reminder_count');
        $first = (int) $settings->get('checkouts.first_after_hours');
        $between = (int) $settings->get('checkouts.between_hours');
        $promo = $promos->find($settings->get('checkouts.reminder_promo'));
        $sent = 0;

        CheckoutAttempt::query()->abandoned()->whereNotNull('user_id')->whereNotNull('plan_id')
            ->where('reminders_sent', '<', $count)
            ->where('started_at', '>=', now()->subDays((int) $settings->get('checkouts.stop_after_days')))
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $q) => $q->where('reminders_sent', 0)->where('last_seen_at', '<=', now()->subHours($first)))
                ->orWhere(fn (Builder $q) => $q->where('reminders_sent', '>', 0)->where('last_reminded_at', '<=', now()->subHours($between))))
            // Only their latest checkout.
            ->whereNotExists(fn ($q) => $q->from('checkout_attempts as later')->whereColumn('later.user_id', 'checkout_attempts.user_id')->whereColumn('later.id', '>', 'checkout_attempts.id'))
            ->with(['user', 'plan', 'payment'])
            ->chunkById(100, function ($attempts) use (&$sent, $promo) {
                foreach ($attempts as $attempt) {
                    $member = $attempt->user;
                    $waiting = $attempt->payment && $attempt->payment->isPending() && $attempt->payment->expires_at?->isFuture();
                    if (! $member || ! $attempt->plan || $attempt->payment?->inReview()
                        || Payment::query()->where('user_id', $member->id)->where('status', Payment::PAID)->where('paid_at', '>=', $attempt->started_at)->exists()) {
                        continue;
                    }
                    $locale = $member->preferredLocale() === 'en' ? 'en' : 'ar';
                    $url = $waiting ? route('billing.payment', $attempt->payment) : route('billing.checkout', array_filter([$attempt->plan, 'period' => $attempt->period, 'promo' => $promo?->code]));
                    $member->notify(new MemberNotification('checkout_reminder', [
                        'plan' => (string) $attempt->plan->localized('name', $locale),
                        'period' => $attempt->period ? (string) __('billing.periods.'.$attempt->period, [], $locale) : '',
                        'offer' => $promo ? (string) __('notifications.checkout_reminder_offer', ['code' => $promo->code, 'percent' => $promo->discount_percent], $locale) : '',
                    ], $url));
                    $attempt->update(['reminders_sent' => $attempt->reminders_sent + 1, 'last_reminded_at' => now()]);
                    $sent++;
                }
            });

        $this->info("Checkout reminders sent: {$sent}.");

        return self::SUCCESS;
    }
}
