<?php

namespace App\Http\Controllers\Admin\Store;

use App\Http\Controllers\Controller;
use App\Models\OrderRequest;
use App\Store\Orders\OrderManager;
use App\Store\StoreException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Customers' requests to cancel an order or return items, open ones first. */
class OrderRequestController extends Controller
{
    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), OrderRequest::STATUSES, true) ? $request->query('status') : 'open';

        return view('admin.store.requests.index', [
            'requests' => OrderRequest::query()->where('status', $status)->with(['order.items', 'decidedBy:id,name'])->latest('id')->paginate(30)->withQueryString(),
            'status' => $status,
            'openCount' => OrderRequest::query()->where('status', 'open')->count(),
        ]);
    }

    public function decide(Request $request, OrderRequest $orderRequest, OrderManager $orders): RedirectResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:1000'], 'send_back' => ['boolean']]);
        if ($data['approve'] && $orderRequest->type === 'cancel' && $orderRequest->order->isPaid() && ! $request->user()->can('store.refunds')) {
            abort(403);
        }
        try {
            $orders->decide($orderRequest, (bool) $data['approve'], $data['note'] ?? null, $request->user(), $request->boolean('send_back'));
        } catch (StoreException $exception) {
            return back()->withErrors(['request' => $exception->text()]);
        }

        return back()->with('status', $data['approve'] ? 'approved' : 'declined');
    }
}
