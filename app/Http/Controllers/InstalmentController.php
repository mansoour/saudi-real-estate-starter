<?php

namespace App\Http\Controllers;

use App\Billing\Instalments\InstalmentException;
use App\Billing\Instalments\InstalmentPayments;
use App\Billing\Instalments\InstalmentTesting;
use App\Models\InstalmentPayment;
use App\Models\PropertyRequest;
use App\Models\RequestForm;
use App\Services\Properties\PropertyRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Paying a request with Tabby or Tamara: off to the provider's page, and back. The address the
 * visitor comes back to only chooses the message; the payment itself is always read back from the
 * provider first (InstalmentPayments).
 */
class InstalmentController extends Controller
{
    public function start(Request $httpRequest, PropertyRequest $request, InstalmentPayments $instalments): RedirectResponse
    {
        abort_unless($request->payment_status !== null, 404);
        $data = $httpRequest->validate([
            'provider' => ['required', Rule::in($instalments->providers())],
            // Both providers need one; the visitor may not have given it with the request.
            'email' => [Rule::requiredIf(blank($request->email)), 'nullable', 'string', 'email', 'max:255'],
        ]);
        if (blank($request->email)) {
            $request->update(['email' => $data['email']]);
        }

        try {
            return redirect()->away($instalments->start($request, $data['provider']));
        } catch (InstalmentException $exception) {
            return redirect()->to($request->paymentUrl())->with('instalment-message', match ($exception->reason) {
                'already_paid' => null,
                'rejected' => InstalmentPayments::declinedText($data['provider'], $exception->detail),
                default => __('requests.instalments.unavailable', ['provider' => __('requests.instalments.providers.'.$data['provider'])]),
            });
        }
    }

    public function back(InstalmentPayments $instalments, string $token, string $result): RedirectResponse
    {
        $payment = InstalmentPayment::query()->where('token', $token)->firstOrFail();
        abort_if($payment->property_request_id === null, 404);
        $instalments->refresh($payment);
        $request = PropertyRequest::query()->findOrFail($payment->property_request_id);

        return redirect()->to($request->paymentUrl())->with('instalment-message', match (true) {
            $request->payment_status !== 'pending' => null,
            $result === 'cancel' => __('requests.instalments.cancelled'),
            $result === 'failure' => InstalmentPayments::declinedText($payment->provider, null),
            default => __('requests.instalments.waiting', ['provider' => __('requests.instalments.providers.'.$payment->provider)]),
        });
    }

    /** The private link that offers the providers with test keys in this browser (InstalmentTesting): on to a form that costs something. */
    public function test(InstalmentTesting $testing, string $token): RedirectResponse
    {
        abort_unless($testing->start($token), 404);
        foreach (PropertyRequests::PAGES as $kind => $route) {
            if (RequestForm::for($kind)['enabled'] && RequestForm::charges($kind)) {
                return redirect()->route($route);
            }
        }

        return redirect()->route('home');
    }
}
