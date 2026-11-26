<x-app-layout>
    <x-slot name="title">{{ __('store.orders.my_orders') }}</x-slot>
    <x-slot name="header">
        <x-account.header icon="shopping-bag" :title="__('store.orders.my_orders')" :intro="__('store.orders.my_orders_intro')" />
    </x-slot>

    <x-account.page>
        @if ($orders->isEmpty())
            <div class="rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-12 text-center" data-test="orders-empty">
                <p class="text-gray-600">{{ __('store.orders.none') }}</p>
                <a href="{{ route('shop.index') }}" class="mt-4 inline-flex rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-on-primary hover:bg-brand-700">{{ __('store.cart.continue') }}</a>
            </div>
        @else
            <ul class="divide-y divide-gray-100 rounded-2xl border border-gray-200 bg-white" data-test="orders-list">
                @foreach ($orders as $order)
                    <li>
                        <a href="{{ route('orders.show', $order) }}" class="flex flex-wrap items-center justify-between gap-3 p-4 hover:bg-gray-50">
                            <span>
                                <span class="font-semibold">{{ $order->label() }}</span>
                                <span class="block text-sm text-gray-600">{{ $order->created_at->timezone(config('saas.business_timezone'))->locale(app()->getLocale())->translatedFormat('j M Y') }} · {{ trans_choice('store.orders.items_count', $order->items->sum('quantity'), ['count' => $order->items->sum('quantity')]) }}</span>
                            </span>
                            <span class="flex items-center gap-3">
                                <span class="font-semibold tabular-nums">{{ $order->money($order->total) }}</span>
                                @include('store.orders._status', ['order' => $order])
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
            {{ $orders->links() }}
        @endif
    </x-account.page>
</x-app-layout>
