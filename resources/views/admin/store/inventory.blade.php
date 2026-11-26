@php($tz = config('saas.business_timezone'))
<x-layouts.admin :title="__('store.admin.nav.inventory')">
    <x-admin.section-tabs section="catalog" />
    <p class="max-w-3xl text-sm text-gray-600">{{ __('store.admin.inventory.intro', ['count' => $threshold]) }}</p>
    @if ($value > 0)
        <p class="mt-2 text-sm font-medium text-gray-800">{{ __('store.admin.inventory.value', ['amount' => app(\App\Store\Store::class)->money($value)]) }}</p>
    @endif

    <section class="mt-6 rounded-2xl border border-gray-200 bg-white p-5" aria-labelledby="low-title" data-test="low-stock">
        <h2 id="low-title" class="font-semibold">{{ __('store.admin.inventory.low') }}</h2>
        @if ($products->isEmpty() && $variants->isEmpty())
            <p class="mt-3 text-sm text-gray-600">{{ __('store.admin.inventory.all_good') }}</p>
        @else
            <ul class="mt-3 divide-y divide-gray-100 text-sm">
                @foreach ($products as $product)
                    <li class="flex justify-between py-2"><a href="{{ route('admin.store.products.edit', $product).'#product-stock' }}" class="text-brand-700 underline">{{ $product->localized('name') }}</a><span @class(['font-semibold tabular-nums', 'text-red-700' => $product->stock <= 0, 'text-amber-700' => $product->stock > 0])>{{ $product->stock }}</span></li>
                @endforeach
                @foreach ($variants as $variant)
                    <li class="flex justify-between py-2"><a href="{{ route('admin.store.products.edit', $variant->product).'#product-variants' }}" class="text-brand-700 underline">{{ $variant->product->localized('name') }} · {{ $variant->name() }}</a><span @class(['font-semibold tabular-nums', 'text-red-700' => $variant->stock <= 0, 'text-amber-700' => $variant->stock > 0])>{{ $variant->stock }}</span></li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="mt-6 overflow-x-auto rounded-2xl border border-gray-200 bg-white" aria-labelledby="moves-title">
        <h2 id="moves-title" class="px-5 pt-5 font-semibold">{{ __('store.admin.inventory.movements') }}</h2>
        <table class="mt-3 min-w-full divide-y divide-gray-100 text-sm">
            <thead class="text-xs uppercase"><tr>
                @foreach (['date', 'product', 'change', 'after', 'reason', 'by'] as $column)
                    <th class="px-4 py-2 text-start font-semibold">{{ __('store.admin.inventory.columns.'.$column) }}</th>
                @endforeach
            </tr></thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($movements as $movement)
                    <tr>
                        <td class="px-4 py-2 text-gray-600">{{ $movement->created_at->timezone($tz)->translatedFormat('j M, H:i') }}</td>
                        <td class="px-4 py-2">{{ $movement->product?->localized('name') }}@if ($movement->variant) · {{ $movement->variant->name() }}@endif</td>
                        <td @class(['px-4 py-2 font-semibold tabular-nums', 'text-green-700' => $movement->change > 0, 'text-red-700' => $movement->change < 0]) dir="ltr">{{ $movement->change > 0 ? '+' : '' }}{{ $movement->change }}</td>
                        <td class="px-4 py-2 tabular-nums">{{ $movement->stock_after }}</td>
                        <td class="px-4 py-2">{{ __('store.stock_reasons.'.$movement->reason) }}@if ($movement->order) · <a href="{{ route('admin.store.orders.show', $movement->order) }}" class="text-brand-700 underline">{{ $movement->order->label() }}</a>@endif @if ($movement->note)<span class="block text-xs text-gray-500">{{ $movement->note }}</span>@endif</td>
                        <td class="px-4 py-2 text-gray-600">{{ $movement->actor?->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-gray-500">{{ __('store.admin.inventory.no_movements') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4">{{ $movements->links() }}</div>
    </section>
</x-layouts.admin>
