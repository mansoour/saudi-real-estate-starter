<?php

namespace App\Http\Controllers;

use App\Billing\Payments\RefundPolicy;
use App\Models\CancellationRequest;
use App\Notifications\StaffAlerts;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A member asks for a refund of their latest plan payment from Billing, with a reason. Offered
 * only while the refund policy allows it (RefundPolicy: within 3 days, 2 applications at most),
 * checked again here. Staff are alerted, send the money back and confirm it; the plan then ends.
 * One open request at a time; the member can withdraw it until it is answered.
 */
class CancellationRequestController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function store(Request $request, RefundPolicy $policy): RedirectResponse
    {
        $member = $request->user();
        $data = $request->validate([
            'reason' => ['required', Rule::in(CancellationRequest::REASONS)],
            'details' => ['nullable', 'required_if:reason,other', 'string', 'max:1000'],
        ]);

        $payment = $policy->latestPayment($member);
        if ($payment === null) {
            return back()->with('billing-error', 'nothing_to_refund');
        }
        if ($problem = $policy->problem($payment)) {
            return back()->with('billing-error', 'refund_'.$problem);
        }
        if (CancellationRequest::query()->open()->where('user_id', $member->id)->exists()) {
            return back()->with('billing-error', 'refund_open');
        }

        $refund = CancellationRequest::query()->create([
            'user_id' => $member->id,
            'subscription_id' => $payment->subscription_id,
            'payment_id' => $payment->id,
            'reason' => $data['reason'],
            'details' => $data['details'] ?? null,
            'uses_at_request' => $policy->usesSincePlanStarted($payment),
        ]);
        $this->audit->record('billing.refund_requested', $refund, ['payment' => $payment->id, 'reason' => $data['reason']], actor: $member);
        StaffAlerts::send('staff_cancellation_request', [
            'name' => $member->name,
            'amount' => $payment->formattedAmount(),
            'reference' => $payment->reference(),
            'reason' => __('billing.refund.reasons.'.$data['reason']),
        ], route('admin.cancellations.show', $refund));

        return redirect()->route('billing.index')->with('billing-status', 'refund-requested');
    }

    /** The member changed their mind before staff answered. */
    public function destroy(Request $request, CancellationRequest $cancellation): RedirectResponse
    {
        abort_unless($cancellation->user_id === $request->user()->id && $cancellation->isOpen(), 404);

        $cancellation->update(['status' => CancellationRequest::WITHDRAWN]);
        $this->audit->record('billing.refund_withdrawn', $cancellation, actor: $request->user());

        return redirect()->route('billing.index')->with('billing-status', 'refund-withdrawn');
    }
}
