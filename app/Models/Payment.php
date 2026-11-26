<?php

namespace App\Models;

use App\Billing\Checkouts\CheckoutTracker;
use App\Billing\PlanPresenter;
use App\Notifications\StaffAlerts;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

/**
 * One payment for a plan period, an extra-use pack or a shop order: online (a Tuwaiq Pay bill), whose status only changes after
 * the provider's API confirms it (App\Billing\Payments\PaymentSync), never from a webhook
 * body alone; or by bank transfer or wallet (provider "transfer"), confirmed by staff from the
 * receipt the member uploads. Kept after an account is deleted (the member link is cleared).
 * Once paid, it has an invoice numbered in sequence within the year (INV-2026-00001).
 */
#[Fillable([
    'user_id', 'plan_id', 'usage_pack_id', 'pack_items', 'subscription_id', 'order_id', 'provider', 'payment_account_id', 'period', 'amount', 'currency', 'discount_percent', 'promo_code_id', 'original_amount', 'promo_discount',
    'status', 'provider_status', 'transaction_id', 'merchant_transaction_id', 'bill_id', 'payment_link',
    'payment_method', 'customer_name', 'customer_email', 'customer_mobile', 'failure_reason', 'is_renewal',
    'expires_at', 'paid_at', 'last_checked_at', 'refunded_at', 'refund_note', 'refunded_by',
    'receipt_path', 'receipt_type', 'receipt_uploaded_at', 'reviewed_by', 'reviewed_at', 'review_note',
])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    public const PENDING = 'pending';

    /** A transfer's receipt is uploaded and waits for staff to confirm it. */
    public const REVIEW = 'review';

    /** Paid into a bank account or wallet listed in Admin → Billing → Payment accounts. */
    public const TRANSFER = 'transfer';

    /** Online payment providers (a payment and the subscription it starts keep the one used). */
    public const ONLINE = ['paymob', 'tuwaiqpay'];

    /** Instalment providers (shop orders only): paid on their page, brought up to date from their API. */
    public const INSTALMENTS = ['tabby', 'tamara'];

    public const PAID = 'paid';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    public const EXPIRED = 'expired';

    public const REFUNDED = 'refunded';

    public const STATUSES = [self::PENDING, self::REVIEW, self::PAID, self::FAILED, self::CANCELLED, self::EXPIRED, self::REFUNDED];

    protected static function booted(): void
    {
        // Paid: the checkout it came from is no longer abandoned.
        static::saved(function (Payment $payment): void {
            if ($payment->status === self::PAID && ($payment->wasRecentlyCreated || $payment->wasChanged('status'))) {
                app(CheckoutTracker::class)->paid($payment);
                if ($payment->promo_code_id && ($code = $payment->promoCode)) {
                    StaffAlerts::send('staff_promo_used', ['code' => $code->code, 'name' => (string) $payment->customer_name, 'amount' => $payment->formattedAmount()], route('admin.promo-codes.index'));
                }
            }
        });
        // Paid: its invoice takes the next number of the year, once, while no other payment can take it.
        static::saved(function (Payment $payment): void {
            if ($payment->invoice_number !== null || $payment->status !== self::PAID) {
                return;
            }
            Cache::lock('saas.invoice-number', 10)->block(5, function () use ($payment): void {
                $year = ($payment->paid_at ?? now())->timezone(config('saas.business_timezone'))->year;
                $last = self::query()->where('invoice_number', 'like', 'INV-'.$year.'-%')->orderByDesc('invoice_number')->value('invoice_number');
                $payment->forceFill(['invoice_number' => self::formatInvoiceNumber($year, $last ? (int) substr($last, -5) + 1 : 1)])->saveQuietly();
            });
        });
    }

    public static function formatInvoiceNumber(int $year, int $sequence): string
    {
        return sprintf('INV-%d-%05d', $year, $sequence);
    }

    /** Paid (or paid and refunded since): its invoice can be viewed and downloaded. */
    public function hasInvoice(): bool
    {
        return $this->invoice_number !== null && in_array($this->status, [self::PAID, self::REFUNDED], true);
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'discount_percent' => 'integer',
            'original_amount' => 'decimal:2',
            'promo_discount' => 'decimal:2',
            'is_renewal' => 'boolean',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'receipt_uploaded_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'refunded_at' => 'datetime',
            'pack_items' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return BelongsTo<PromoCode, $this> */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    /** @return BelongsTo<UsagePack, $this> */
    public function usagePack(): BelongsTo
    {
        return $this->belongsTo(UsagePack::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** Pays for a shop order rather than a plan period or packs. */
    public function isOrder(): bool
    {
        return $this->order_id !== null;
    }

    /** Buys extra-use packs rather than a plan period. */
    public function isPack(): bool
    {
        return $this->usage_pack_id !== null || ! empty($this->pack_items);
    }

    /**
     * The packs bought, as they were when bought (a payment from before several packs could
     * be bought together names its one pack).
     *
     * @return list<array{pack: int|null, feature: string, amount: int, price: float}>
     */
    public function packLines(): array
    {
        if (! empty($this->pack_items)) {
            return array_values($this->pack_items);
        }
        $pack = $this->usagePack;

        return $pack ? [['pack' => $pack->id, 'feature' => $pack->feature_code, 'amount' => $pack->amount, 'price' => (float) $pack->price]] : [];
    }

    /** What was bought: "Plus · 6 months" or "100 extra AI questions + 50 extra assistant answers". */
    public function itemLabel(?string $locale = null): string
    {
        if ($this->isOrder()) {
            return __('store.payments.item', ['number' => (string) $this->order?->number], $locale);
        }
        if ($this->isPack()) {
            $labels = array_map(fn (array $line) => trans_choice('billing.packs.items.'.$line['feature'], $line['amount'], ['count' => number_format($line['amount'])], $locale), $this->packLines());

            return $labels === [] ? __('billing.packs.removed', [], $locale) : implode(' + ', $labels);
        }

        return $this->plan?->localized('name', $locale).' · '.__('billing.periods.'.$this->period, [], $locale);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function refundedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }

    /** @return BelongsTo<PaymentAccount, $this> */
    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(PaymentAccount::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** Paid by bank transfer or wallet, with a receipt for staff to confirm. */
    public function isTransfer(): bool
    {
        return $this->provider === self::TRANSFER;
    }

    public function inReview(): bool
    {
        return $this->status === self::REVIEW;
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function isPaid(): bool
    {
        return $this->status === self::PAID;
    }

    /** The amount in the current locale, e.g. "SAR 29". */
    public function formattedAmount(): string
    {
        return PlanPresenter::amount((float) $this->amount, $this->currency);
    }

    /** A receipt number people can quote: MB-000042. */
    public function reference(): string
    {
        return 'MB-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Waiting for the member to pay and not past the bill's expiry.
     *
     * @param  Builder<Payment>  $query
     */
    public function scopeAwaiting(Builder $query): void
    {
        $query->where('status', self::PENDING)->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
