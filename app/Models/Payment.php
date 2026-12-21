<?php

namespace App\Models;

use App\Billing\Money;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One payment for a shop order: online (Paymob, Tuwaiq Pay, Tabby or Tamara), whose status
 * only changes after the provider's API confirms it (App\Billing\Payments\PaymentSync), never
 * from a webhook body alone; or by bank transfer or wallet (provider "transfer"), confirmed by
 * staff from the receipt the customer uploads. Kept after an account is deleted (the member
 * link is cleared).
 */
#[Fillable([
    'user_id', 'order_id', 'provider', 'payment_account_id', 'amount', 'currency',
    'status', 'provider_status', 'transaction_id', 'merchant_transaction_id', 'bill_id', 'payment_link',
    'payment_method', 'customer_name', 'customer_email', 'customer_mobile', 'failure_reason',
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

    /** Online payment providers. */
    public const ONLINE = ['paymob', 'tuwaiqpay'];

    /** Instalment providers (shop orders only): paid on their page, brought up to date from their API. */
    public const INSTALMENTS = ['tabby', 'tamara'];

    public const PAID = 'paid';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    public const EXPIRED = 'expired';

    public const REFUNDED = 'refunded';

    public const STATUSES = [self::PENDING, self::REVIEW, self::PAID, self::FAILED, self::CANCELLED, self::EXPIRED, self::REFUNDED];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'receipt_uploaded_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** Pays for a shop order (every payment does; older rows may not). */
    public function isOrder(): bool
    {
        return $this->order_id !== null;
    }

    /** What was bought: "Order 1042". */
    public function itemLabel(?string $locale = null): string
    {
        return __('store.payments.item', ['number' => (string) $this->order?->number], $locale);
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
        return Money::amount((float) $this->amount, $this->currency);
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
