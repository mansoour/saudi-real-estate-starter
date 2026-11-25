<?php

namespace App\Http\Controllers\Admin\Store;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Store\Store;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Sales over a period (7, 30 or 90 days, or this year): paid orders, money taken (refunds
 * taken off), average order, items sold, sales by day, the best-selling products, how
 * customers paid and where orders went.
 */
class SalesController extends Controller
{
    public const PERIODS = ['7' => 7, '30' => 30, '90' => 90, 'year' => null];

    public function __invoke(Request $request, Store $store): View
    {
        $period = array_key_exists((string) $request->query('period'), self::PERIODS) ? (string) $request->query('period') : '30';
        $tz = config('saas.business_timezone');
        $from = self::PERIODS[$period] === null ? Carbon::now($tz)->startOfYear()->utc() : Carbon::now($tz)->subDays(self::PERIODS[$period] - 1)->startOfDay()->utc();

        $paid = Order::query()->whereIn('payment_status', ['paid', 'partially_refunded', 'refunded'])->where('paid_at', '>=', $from);
        $orders = (clone $paid)->get(['id', 'total', 'refunded_amount', 'paid_at', 'payment_method', 'shipping_address']);
        $revenue = round((float) $orders->sum(fn (Order $order) => (float) $order->total - (float) $order->refunded_amount), 2);

        $byDay = $orders->groupBy(fn (Order $order) => $order->paid_at->timezone($tz)->format('Y-m-d'))
            ->map(fn ($day) => ['orders' => $day->count(), 'amount' => round((float) $day->sum(fn (Order $order) => (float) $order->total - (float) $order->refunded_amount), 2)]);
        $days = [];
        for ($day = Carbon::parse($from)->timezone($tz)->startOfDay(); $day->lte(Carbon::now($tz)); $day->addDay()) {
            $key = $day->format('Y-m-d');
            $days[] = ['day' => $day->copy(), 'orders' => $byDay[$key]['orders'] ?? 0, 'amount' => $byDay[$key]['amount'] ?? 0];
        }

        $top = OrderItem::query()->whereIn('order_id', $orders->pluck('id'))
            ->selectRaw('product_id, SUM(quantity - refunded_quantity) as sold, SUM(total) as amount')->groupBy('product_id')->orderByDesc('sold')->limit(10)->get()
            ->map(fn ($row) => ['item' => OrderItem::query()->where('product_id', $row->product_id)->latest('id')->first(), 'sold' => (int) $row->sold, 'amount' => (float) $row->amount]);

        return view('admin.store.sales', [
            'period' => $period,
            'figures' => [
                'orders' => $orders->count(),
                'revenue' => $store->money($revenue),
                'average' => $store->money($orders->count() > 0 ? $revenue / $orders->count() : 0),
                'items' => (int) OrderItem::query()->whereIn('order_id', $orders->pluck('id'))->sum('quantity'),
                'refunded' => $store->money((float) $orders->sum('refunded_amount')),
                'cancelled' => Order::query()->where('status', Order::CANCELLED)->where('cancelled_at', '>=', $from)->count(),
            ],
            'days' => $days,
            'max' => max(1, (float) collect($days)->max('amount')),
            'top' => $top,
            'methods' => $orders->countBy('payment_method')->sortDesc()->all(),
            'cities' => $orders->map(fn (Order $order) => trim((string) ($order->shipping_address['city'] ?? '')))->filter()->countBy()->sortDesc()->take(8)->all(),
            'store' => $store,
        ]);
    }
}
