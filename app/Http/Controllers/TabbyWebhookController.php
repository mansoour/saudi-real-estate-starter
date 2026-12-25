<?php

namespace App\Http\Controllers;

use App\Billing\Instalments\InstalmentPayments;
use App\Models\InstalmentPayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tabby's payment updates (registered from Admin > Integrations > Tabby). They are not signed, so
 * nothing in them is used but the payment's id: the payment is read back from Tabby's API before
 * anything changes. A payment we don't know yet is answered 404, so Tabby tries again.
 */
class TabbyWebhookController extends Controller
{
    public function __invoke(Request $request, InstalmentPayments $instalments): JsonResponse
    {
        $id = $request->input('id');
        $payment = is_string($id) && $id !== '' ? InstalmentPayment::query()->where('provider', 'tabby')->where('transaction_id', $id)->first() : null;
        if ($payment === null) {
            return response()->json(['received' => false], 404);
        }
        $instalments->refresh($payment);

        return response()->json(['received' => true]);
    }
}
