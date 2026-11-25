<?php

namespace App\Billing;

use App\Models\Partner;
use App\Models\PartnerCommission;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\PromoCode;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Services\Audit\AuditLogger;
use App\Settings\SettingsService;

/**
 * Promo codes at checkout and the partner commissions they earn. A code takes its percentage off
 * the price the member would pay (after any sale on the plan; never more than 90% in all). When a
 * payment made with a partner's code is confirmed, the partner earns a commission on the amount
 * paid, payable after the refund window; a refund cancels it, or is taken off a later payout.
 */
class Promos
{
    public function __construct(private readonly SettingsService $settings, private readonly AuditLogger $audit) {}

    public function find(?string $code): ?PromoCode
    {
        $code = PromoCode::normalize($code);

        return $code === '' ? null : PromoCode::query()->with('partner')->where('code', $code)->first();
    }

    /**
     * Why the code can't be used for this purchase, or null when it can. For a visitor not
     * signed in ($user null) the checks about the member wait until they pay.
     */
    public function problem(PromoCode $promo, ?User $user, Plan $plan, string $period): ?string
    {
        $paid = Payment::query()->where('promo_code_id', $promo->id)->whereIn('status', [Payment::PAID, Payment::REFUNDED]);
        // A member's own uses also include orders whose bill can still be paid (open, or cancelled before
        // it lapsed), so cancelling and reopening does not give the code again.
        $mine = Payment::query()->where('promo_code_id', $promo->id)->where(fn ($q) => $q
            ->whereIn('status', [Payment::PAID, Payment::REFUNDED])
            ->orWhere(fn ($q) => $q->whereIn('status', [Payment::PENDING, Payment::CANCELLED])->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))));

        return match (true) {
            ! $promo->is_active => 'inactive',
            $promo->starts_at !== null && $promo->starts_at->isFuture() => 'not_started',
            $promo->ends_at !== null && $promo->ends_at->isPast() => 'expired',
            $promo->partner !== null && ! $promo->partner->isApproved() => 'inactive',
            $user !== null && $promo->partner?->user_id === $user->id => 'own_code',
            filled($promo->plan_ids) && ! in_array($plan->id, $promo->plan_ids, true) => 'plan',
            filled($promo->periods) && ! in_array($period, $promo->periods, true) => 'period',
            $promo->max_uses !== null && (clone $paid)->count() >= $promo->max_uses => 'used_up',
            $user !== null && (clone $mine)->where('user_id', $user->id)->count() >= max(1, $promo->max_uses_per_member) => 'used',
            $user !== null && $promo->first_payment_only && Payment::query()->where('user_id', $user->id)->where('status', Payment::PAID)->exists() => 'first_payment',
            default => null,
        };
    }

    /**
     * The price with the code, and what it took off.
     *
     * @return array{amount: float, discount: float}
     */
    public function apply(float $price, Plan $plan, PromoCode $promo): array
    {
        $sale = (int) ($plan->activeDiscount()['percent'] ?? 0);
        $percent = min($promo->discount_percent, max(0, PromoCode::MAX_PERCENT - $sale));
        $amount = round($price * (100 - $percent) / 100, 2);

        return ['amount' => $amount, 'discount' => round($price - $amount, 2)];
    }

    /** A payment made with a partner's code was confirmed: the partner earns their commission. */
    public function paid(Payment $payment): void
    {
        $promo = $payment->promoCode;
        $partner = $promo?->partner;
        if (! $promo || ! $partner || PartnerCommission::query()->where('payment_id', $payment->id)->exists()) {
            return;
        }
        // An old bill paid after the member had already used the code up: they get what they paid
        // for, but the partner earns only for the uses the code allows.
        $earlier = Payment::query()->where('promo_code_id', $promo->id)->where('user_id', $payment->user_id)->whereKeyNot($payment->id)
            ->whereIn('status', [Payment::PAID, Payment::REFUNDED])->count();
        if ($earlier >= max(1, $promo->max_uses_per_member)) {
            return;
        }

        $percent = $promo->commissionPercent();
        $commission = PartnerCommission::query()->create([
            'partner_id' => $partner->id,
            'payment_id' => $payment->id,
            'promo_code_id' => $promo->id,
            'base_amount' => $payment->amount,
            'percent' => $percent,
            'amount' => round((float) $payment->amount * $percent / 100, 2),
            'currency' => $payment->currency,
            'status' => 'earned',
            'available_at' => now()->addDays((int) $this->settings->get('partners.hold_days')),
        ]);
        $partner->user?->notify(new MemberNotification('partner_commission', [
            'amount' => number_format((float) $commission->amount, 2).' '.$commission->currency,
            'code' => $promo->code,
        ], route('partners.dashboard')));
    }

    /** The payment was refunded: its commission is cancelled, or taken off the next payout if already paid. */
    public function refunded(Payment $payment): void
    {
        $commission = PartnerCommission::query()->where('payment_id', $payment->id)->whereIn('status', ['earned', 'paid'])->where('amount', '>', 0)->first();
        if (! $commission) {
            return;
        }

        if ($commission->status === 'earned') {
            $commission->update(['status' => 'reversed', 'note' => 'refund']);
        } else {
            PartnerCommission::query()->create([
                'partner_id' => $commission->partner_id,
                'payment_id' => null,
                'promo_code_id' => $commission->promo_code_id,
                'base_amount' => $commission->base_amount,
                'percent' => $commission->percent,
                'amount' => -1 * (float) $commission->amount,
                'currency' => $commission->currency,
                'status' => 'earned',
                'available_at' => now(),
                'note' => 'refund:'.$payment->id,
            ]);
        }
        $this->audit->record('partners.commission_refunded', $commission, ['payment' => $payment->id]);
    }

    /**
     * Figures for a code: paid uses, money taken, discount given and commissions.
     *
     * @return array{uses: int, revenue: array<string, float>, discount: array<string, float>, commission: array<string, float>}
     */
    public function stats(PromoCode $promo): array
    {
        $payments = Payment::query()->where('promo_code_id', $promo->id)->where('status', Payment::PAID)->get(['amount', 'promo_discount', 'currency']);
        $by = fn ($rows, string $field) => $rows->groupBy('currency')->map(fn ($group) => round((float) $group->sum($field), 2))->all();

        return [
            'uses' => $payments->count(),
            'revenue' => $by($payments, 'amount'),
            'discount' => $by($payments, 'promo_discount'),
            'commission' => $by(PartnerCommission::query()->where('promo_code_id', $promo->id)->whereIn('status', ['earned', 'paid'])->get(['amount', 'currency']), 'amount'),
        ];
    }

    /** The partner record for a member, if any. */
    public function partnerOf(User $user): ?Partner
    {
        return Partner::query()->where('user_id', $user->id)->first();
    }
}
