<?php

namespace App\Http\Controllers;

use App\Billing\Instalments\InstalmentPayments;
use App\Billing\Instalments\TamaraClient;
use App\Models\InstalmentPayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Tamara's order events. Only an event carrying a token our notification token signs is used
 * (tamaraToken in the address, or the bearer token); it names Tamara's order, which is then read
 * back from Tamara's API: an approved order is authorised and captured there (InstalmentPayments).
 */
class TamaraWebhookController extends Controller
{
    public function __invoke(Request $request, TamaraClient $tamara, InstalmentPayments $instalments): JsonResponse
    {
        $token = $request->query('tamaraToken') ?: $request->bearerToken();
        if (! is_string($token) || ! $tamara->verifyNotification($token)) {
            Log::warning('tamara.unsigned_notification');

            return response()->json(['received' => false], 403);
        }

        $id = $request->input('order_id');
        $payment = is_string($id) && $id !== '' ? InstalmentPayment::query()->where('provider', 'tamara')->where('transaction_id', $id)->first() : null;
        if ($payment) {
            $instalments->refresh($payment);
        }

        // Always acknowledged once signed, so Tamara does not retry for orders we don't know.
        return response()->json(['received' => true]);
    }
}
