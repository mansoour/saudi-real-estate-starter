<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PropertyRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin > Payments: every request and owner listing that costs something (Admin > Request forms),
 * with what was due, what was paid and refunded, the account the visitor paid into and their
 * receipt. Receipts waiting to be checked come first; each row opens its request, where staff
 * confirm, refund or ask for another receipt.
 */
class RequestPaymentController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(config('real_estate.payment_statuses'))],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $paidOnes = PropertyRequest::query()->whereNotNull('paid_at');

        return view('admin.request-payments.index', [
            'payments' => PropertyRequest::query()->whereNotNull('payment_status')->with(['paymentAccount', 'paidInstalment', 'property'])
                ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('payment_status', $status))
                ->when($search !== '', fn ($query) => $query->where(function ($inner) use ($search) {
                    $like = '%'.addcslashes($search, '%_\\').'%';
                    $inner->where('name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('payment_reference', 'like', $like);
                    if (preg_match('/^R-?0*(\d+)$/i', $search, $match) === 1) {
                        $inner->orWhere('id', (int) $match[1]);
                    }
                }))
                ->orderByRaw("case when payment_status = 'review' then 0 when payment_status = 'pending' then 1 else 2 end")
                ->latest('id')->paginate(25)->withQueryString(),
            'totals' => [
                'review' => PropertyRequest::query()->where('payment_status', 'review')->count(),
                'paid_month' => (float) (clone $paidOnes)->where('paid_at', '>=', now(config('saas.business_timezone'))->startOfMonth()->utc())->sum('paid_amount'),
                'paid_all' => (float) (clone $paidOnes)->sum('paid_amount'),
                'refunded_all' => (float) PropertyRequest::query()->sum('refunded_amount'),
            ],
            'filters' => ['status' => $filters['status'] ?? null, 'search' => $search],
        ]);
    }
}
