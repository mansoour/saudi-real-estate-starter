<?php

namespace App\Http\Controllers\Admin;

use App\Billing\Payments\PaymentSync;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Audit\AuditLogger;
use App\Store\Orders\OrderNotifier;
use App\Support\UploadStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Payments for shop orders: a revenue summary, the list with filters, one payment in full,
 * asking the provider again, and confirming or rejecting a transfer's receipt. Refunds are made
 * from the order's page, where returned items and stock are handled too.
 */
class PaymentController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('search', ''));
        $like = '%'.addcslashes($search, '%_\\').'%';

        $payments = Payment::query()
            ->with(['order:id,number', 'user:id,name,email'])
            ->when(in_array($status, Payment::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search, $like) {
                $w->where('customer_name', 'like', $like)->orWhere('customer_email', 'like', $like)
                    ->orWhere('transaction_id', $search)->orWhere('merchant_transaction_id', $search);
                if (preg_match('/^MB-?0*(\d+)$/i', $search, $match) === 1) {
                    $w->orWhere('id', (int) $match[1]);
                }
            }))
            ->latest()
            ->paginate(50)
            ->withQueryString();

        return view('admin.payments.index', [
            'payments' => $payments,
            'filters' => ['status' => $status, 'search' => $search],
            'summary' => $this->summary(),
        ]);
    }

    public function show(Payment $payment): View
    {
        return view('admin.payments.show', ['payment' => $payment->load(['order', 'user', 'refundedBy', 'paymentAccount', 'reviewedBy'])]);
    }

    /** Asks Tuwaiq Pay for the status now (a waiting payment). */
    public function check(Payment $payment, PaymentSync $sync): RedirectResponse
    {
        $before = $payment->status;
        $payment = $sync->refresh($payment);

        return back()->with('status', $payment->status === $before ? 'unchanged' : 'checked');
    }

    /** The receipt a member uploaded for a bank transfer or wallet payment. */
    public function transferReceipt(Payment $payment): Response
    {
        abort_unless($payment->receipt_path, 404);

        return app(UploadStorage::class)->response($payment->receipt_path, $payment->receipt_type ?? 'image/jpeg');
    }

    /** The money arrived as the receipt shows: the order is marked paid. */
    public function approve(Request $request, Payment $payment, PaymentSync $sync): RedirectResponse
    {
        abort_unless($payment->isTransfer() && in_array($payment->status, [Payment::PENDING, Payment::REVIEW], true), 404);

        $payment->update(['reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'paid_at' => now()]);
        $sync->activate($payment);
        $this->audit->record('payments.transfer_approved', $payment, ['amount' => (string) $payment->amount]);

        return back()->with('status', 'approved');
    }

    /** The receipt does not match a transfer received: the member is told why and can pay again. */
    public function reject(Request $request, Payment $payment): RedirectResponse
    {
        abort_unless($payment->isTransfer() && in_array($payment->status, [Payment::PENDING, Payment::REVIEW], true), 404);
        $note = $request->validate(['review_note' => ['required', 'string', 'max:500']])['review_note'];

        $payment->update(['status' => Payment::FAILED, 'failure_reason' => 'receipt_rejected', 'review_note' => $note, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        $this->audit->record('payments.transfer_rejected', $payment, ['note' => $note]);
        if ($payment->order) {
            // An order's customer (member or guest) can upload the right receipt on the order's page.
            app(OrderNotifier::class)->customer($payment->order, 'order_message', ['message' => __('store.orders.receipt_rejected', ['note' => $note], $payment->order->locale)]);
        }

        return back()->with('status', 'rejected');
    }

    /**
     * Paid takings (refunds taken off) for this month and the last 12 months, by currency,
     * and how many are waiting.
     *
     * @return array{month: array<string, float>, year: array<string, float>, paid_count: int, pending_count: int, review_count: int}
     */
    private function summary(): array
    {
        $timezone = config('saas.business_timezone');
        $sum = fn ($from) => Payment::query()->where('status', Payment::PAID)->where('paid_at', '>=', $from)
            ->selectRaw('currency, SUM(amount) as total')->groupBy('currency')->pluck('total', 'currency')
            ->map(fn ($total) => (float) $total)->all();

        return [
            'month' => $sum(now($timezone)->startOfMonth()->utc()),
            'year' => $sum(now()->subYear()),
            'paid_count' => Payment::query()->where('status', Payment::PAID)->count(),
            'pending_count' => Payment::query()->awaiting()->count(),
            'review_count' => Payment::query()->where('status', Payment::REVIEW)->count(),
        ];
    }
}
