<?php

namespace App\Billing\Payments;

use App\Models\Payment;
use App\Models\User;
use App\Services\Audit\AuditLogger;

/**
 * Sends a payment's money back through Paymob when it can (the shop's order refunds,
 * App\Store\Orders\OrderManager); other refunds are made outside the site and recorded on
 * the order.
 */
class Refunds
{
    public function __construct(private readonly AuditLogger $audit, private readonly PaymobClient $paymob) {}

    /** The money can be sent back through the provider that took it (Paymob, with its transaction). */
    public function canSendBack(Payment $payment): bool
    {
        return $payment->provider === 'paymob' && filled($payment->transaction_id) && $this->paymob->canRefund();
    }

    /**
     * Sends the whole amount back through Paymob, to the card it was paid with; returns the note
     * to record (Paymob's refund transaction). Nothing is recorded when Paymob refuses.
     *
     * @throws PaymobException
     */
    public function sendBack(Payment $payment, User $staff): string
    {
        $refund = $this->paymob->refund((string) $payment->transaction_id, (int) round((float) $payment->amount * 100));
        $this->audit->record('payments.refund_sent', $payment, ['provider' => 'paymob', 'refund_transaction' => (string) ($refund['id'] ?? ''), 'amount' => (string) $payment->amount], actor: $staff);

        return __('admin.payments.refunded_through', ['provider' => __('billing.providers.paymob'), 'id' => (string) ($refund['id'] ?? '—'), 'amount' => $payment->formattedAmount()]);
    }
}
