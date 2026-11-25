<?php

namespace App\Http\Controllers;

use App\Billing\Payments\PaymentSync;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tuwaiq Pay's payment webhook. Their webhooks are not signed, so the address carries a
 * long secret token (Admin → Integrations, sent to their support to register), and the body
 * is never trusted: it only names the payment, which is then re-checked with their API.
 */
class TuwaiqPayWebhookController extends Controller
{
    public function __invoke(Request $request, PaymentSync $sync, string $token): JsonResponse
    {
        $expected = (string) config('services.tuwaiqpay.webhook_token');
        abort_unless($expected !== '' && hash_equals($expected, $token), 404);

        $details = $request->input('transactionDetails', []);
        $reference = is_array($details) ? ($details['merchantTransactionId'] ?? null) : null;
        $transaction = is_array($details) ? ($details['transactionId'] ?? null) : null;

        $payment = Payment::query()
            ->where(fn ($query) => $query
                ->when(is_string($reference) && $reference !== '', fn ($q) => $q->orWhere('merchant_transaction_id', $reference))
                ->when(is_string($transaction) && $transaction !== '', fn ($q) => $q->orWhere('transaction_id', $transaction)))
            ->when(! is_string($reference) && ! is_string($transaction), fn ($q) => $q->whereRaw('1 = 0'))
            ->first();

        if ($payment) {
            $sync->refresh($payment);
        }

        // Always acknowledge, so Tuwaiq Pay does not retry for payments we don't know.
        return response()->json(['success' => true]);
    }
}
