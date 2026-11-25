<?php

namespace App\Http\Controllers;

use App\Billing\Payments\PaymentSync;
use App\Billing\Payments\PaymobClient;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Paymob's transaction callback (the intention's notification_url): a POST of
 * {"type": "TRANSACTION", "obj": {...}} with the HMAC in the query string. Only a callback our
 * HMAC secret signs is used; it names the payment by our reference (or Paymob's order), and the
 * transaction is then checked against the payment before anything is granted (PaymentSync).
 */
class PaymobWebhookController extends Controller
{
    public function __invoke(Request $request, PaymobClient $paymob, PaymentSync $sync): JsonResponse
    {
        $transaction = $request->input('obj');
        if (! is_array($transaction) || ! $paymob->signed($transaction, (string) $request->query('hmac', $request->input('hmac', '')))) {
            Log::warning('paymob.unsigned_callback', ['type' => $request->input('type')]);

            return response()->json(['received' => false], 403);
        }
        if ($request->input('type', 'TRANSACTION') !== 'TRANSACTION') {
            return response()->json(['received' => true]);
        }

        $reference = (string) data_get($transaction, 'order.merchant_order_id', '');
        $order = (string) data_get($transaction, 'order.id', '');
        $payment = Payment::query()->where('provider', 'paymob')
            ->where(fn ($query) => $query
                ->when($reference !== '', fn ($q) => $q->orWhere('merchant_transaction_id', $reference))
                ->when($order !== '', fn ($q) => $q->orWhere('bill_id', $order)))
            ->when($reference === '' && $order === '', fn ($q) => $q->whereRaw('1 = 0'))
            ->first();
        if ($payment) {
            $sync->applyPaymob($payment, $transaction);
        }

        // Always acknowledged once signed, so Paymob does not retry for payments we don't know.
        return response()->json(['received' => true]);
    }
}
