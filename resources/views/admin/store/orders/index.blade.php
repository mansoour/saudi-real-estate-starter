@php($tz = config('saas.business_timezone'))
<x-layouts.admin :title="__('store.admin.nav.orders')">
    <x-admin.section-tabs section="orders" />

    <div class="flex flex-wrap items-center gap-2" role="tablist" aria-label="{{ __('store.admin.orders.filter') }}">
        @foreach (\App\Http\Controllers\Admin\Store\OrderController::TABS as $option)
            <a href="{{ route('admin.store.orders.index', ['tab' => $option, 'q' => $search ?: null]) }}" @class(['inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-medium', 'bg-brand-800 text-white' => $tab === $option, 'bg-white text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50' => $tab !== $option]) @if ($tab === $option) aria-current="page" @endif>
                {{ __('store.admin.orders.tabs.'.$option) }}
                @if (($counts[$option] ?? 0) > 0)<span class="rounded-full bg-amber-100 px-1.5 text-xs font-semibold text-amber-800">{{ $counts[$option] }}</span>@endif
            </a>
        @endforeach
    </div>

    <form method="GET" class="mt-4 flex flex-wrap items-end gap-3">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div>
            <x-input-label for="q" :value="__('store.admin.orders.search')" />
            <x-text-input id="q" name="q" :value="$search" class="mt-1 w-72" :placeholder="__('store.admin.orders.search_placeholder')" />
        </div>
        <div><x-input-label for="from" :value="__('store.admin.orders.from')" /><x-text-input id="from" name="from" type="date" :value="request('from')" class="mt-1" /></div>
        <div><x-input-label for="to" :value="__('store.admin.orders.to')" /><x-text-input id="to" name="to" type="date" :value="request('to')" class="mt-1" /></div>
        <x-secondary-button type="submit">{{ __('store.admin.orders.find') }}</x-secondary-button>
        <a href="{{ route('admin.store.orders.export', request()->query()) }}" class="text-sm font-medium text-brand-700 underline">{{ __('store.admin.orders.export_csv') }}</a>
    </form>

    @if ($orders->isEmpty())
        <p class="mt-6 rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-10 text-center text-sm text-gray-500" data-test="orders-empty">{{ __('store.admin.orders.empty') }}</p>
    @else
        <div class="mt-6 overflow-x-auto rounded-2xl border border-gray-200 bg-white">
            <table class="min-w-full divide-y divide-gray-100 text-sm">
                <thead class="text-xs uppercase">
                    <tr>
                        @foreach (['order', 'date', 'customer', 'items', 'total', 'payment', 'status'] as $column)
                            <th scope="col" class="px-4 py-2 text-start font-semibold">{{ __('store.admin.orders.columns.'.$column) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($orders as $order)
                        <tr data-test="order-row">
                            <td class="px-4 py-3"><a href="{{ route('admin.store.orders.show', $order) }}" class="font-semibold text-brand-700 underline">{{ $order->label() }}</a></td>
                            <td class="px-4 py-3 text-gray-600">{{ $order->created_at->timezone($tz)->translatedFormat('j M, H:i') }}</td>
                            <td class="px-4 py-3">{{ $order->customer_name }}<span class="block text-xs text-gray-500" dir="ltr">{{ $order->customer_email }}</span></td>
                            <td class="px-4 py-3 tabular-nums">{{ $order->items->sum('quantity') }}@if ($order->has_digital) <span class="text-xs text-gray-500">· {{ __('store.types.digital') }}</span>@endif</td>
                            <td class="px-4 py-3 font-semibold tabular-nums">{{ $order->money($order->total) }}</td>
                            <td class="px-4 py-3">{{ __('store.payment_methods.'.$order->payment_method) }}<span class="block text-xs text-gray-500">{{ __('store.payment_statuses.'.$order->payment_status) }}</span></td>
                            <td class="px-4 py-3">@include('store.orders._status', ['order' => $order])</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif
</x-layouts.admin>
