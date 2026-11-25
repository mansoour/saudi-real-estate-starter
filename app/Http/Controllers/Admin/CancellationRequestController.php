<?php

namespace App\Http\Controllers\Admin;

use App\Billing\Payments\PaymobException;
use App\Billing\Payments\Refunds;
use App\Http\Controllers\Controller;
use App\Models\CancellationRequest;
use App\Notifications\MemberNotification;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Members' refund requests (Admin → Billing → Refund requests), made only while the refund
 * policy allows it. Staff send the money back (Tuwaiq Pay or a bank transfer) and confirm it
 * here: the payment is recorded as refunded and the plan ends, the member moving to the free
 * plan. Or they decline it with a note. The member is told either way.
 */
class CancellationRequestController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', CancellationRequest::OPEN);
        $status = in_array($status, [...CancellationRequest::STATUSES, 'all'], true) ? $status : CancellationRequest::OPEN;

        return view('admin.cancellations.index', [
            'requests' => CancellationRequest::query()
                ->when($status !== 'all', fn ($q) => $q->where('status', $status))
                ->with(['user:id,name,email', 'subscription.plan'])
                ->latest('id')->paginate(25)->withQueryString(),
            'status' => $status,
            'openCount' => CancellationRequest::query()->open()->count(),
        ]);
    }

    public function show(CancellationRequest $cancellation): View
    {
        return view('admin.cancellations.show', [
            'cancellation' => $cancellation->load(['user', 'subscription.plan', 'subscription.payment', 'payment', 'handledBy']),
        ]);
    }

    public function handle(Request $request, CancellationRequest $cancellation, Refunds $refunds): RedirectResponse
    {
        abort_unless($cancellation->isOpen(), 404);
        $payment = $cancellation->refundablePayment();
        $data = $request->validate([
            'outcome' => ['required', Rule::in($payment ? CancellationRequest::OUTCOMES : [CancellationRequest::DECLINED])],
            'send_back' => ['boolean'],
            'refund_note' => ['nullable', Rule::requiredIf(fn () => $request->input('outcome') === CancellationRequest::REFUNDED && ! ($request->boolean('send_back') && $payment && $refunds->canSendBack($payment))), 'string', 'max:1000'],
            'staff_note' => ['nullable', 'required_if:outcome,'.CancellationRequest::DECLINED, 'string', 'max:1000'],
        ]);

        if ($data['outcome'] === CancellationRequest::REFUNDED) {
            $note = trim((string) ($data['refund_note'] ?? ''));
            // Sent back through Paymob first; when Paymob refuses, nothing is recorded or answered.
            if ($request->boolean('send_back') && $refunds->canSendBack($payment)) {
                try {
                    $note = trim($refunds->sendBack($payment, $request->user())."\n".$note);
                } catch (PaymobException $exception) {
                    return back()->withInput()->withErrors(['refund_note' => __('admin.payments.send_back_failed', ['reason' => trim(__('admin.integrations.paymob.reasons.'.$exception->reason).($exception->detail ? ' «'.$exception->detail.'»' : ''))])]);
                }
            }
            $refunds->refund($payment, $note, true, $request->user());
        }
        $cancellation->update(['status' => $data['outcome'], 'staff_note' => $data['staff_note'] ?? null, 'handled_by' => $request->user()->id, 'handled_at' => now()]);
        $this->audit->record('billing.cancellation_answered', $cancellation, ['outcome' => $data['outcome'], 'payment' => $payment?->id]);

        $cancellation->user?->notify(new MemberNotification('cancellation_answered', [
            'outcome' => $data['outcome'],
            'note' => (string) ($data['staff_note'] ?? ''),
        ], route('billing.index')));

        return redirect()->route('admin.cancellations.show', $cancellation)->with('status', 'answered');
    }
}
