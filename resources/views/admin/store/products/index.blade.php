@php($store = app(\App\Store\Store::class))
<x-layouts.admin :title="__('store.admin.nav.products')">
    <x-admin.section-tabs section="catalog" />

    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-3xl text-sm text-gray-600">{{ __('store.admin.products.intro', ['active' => $counts['active'], 'draft' => $counts['draft']]) }}</p>
        @can(\App\Enums\Permission::ProductsManage->value)
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('admin.store.products.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-900" data-test="product-create">@svg('lucide-plus', 'h-4 w-4 text-accent', ['aria-hidden' => 'true']){{ __('store.admin.products.new_physical') }}</a>
                <a href="{{ route('admin.store.products.create', ['type' => 'digital']) }}" class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-semibold text-brand-800 ring-1 ring-brand-300 hover:bg-brand-50">@svg('lucide-download', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('store.admin.products.new_digital') }}</a>
                <a href="{{ route('admin.store.products.import') }}" class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-semibold text-brand-800 ring-1 ring-brand-300 hover:bg-brand-50" data-test="product-import">@svg('lucide-upload', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('store.admin.import.title') }}</a>
            </div>
        @endcan
    </div>
    @if (session('status') === 'imported')
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800" data-test="import-done">{{ __('store.admin.import.done', session('imported', ['created' => 0, 'updated' => 0])) }}</p>
    @elseif (session('status'))<p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('store.admin.products.status.'.session('status')) }}</p>@endif

    <form method="GET" class="mt-4 flex flex-wrap items-end gap-3">
        <div><x-input-label for="q" :value="__('store.admin.products.search')" /><x-text-input id="q" name="q" :value="$filters['q'] ?? ''" class="mt-1 w-64" /></div>
        @foreach (['status' => \App\Models\Product::STATUSES, 'type' => \App\Models\Product::TYPES] as $name => $options)
            <div>
                <x-input-label :for="$name" :value="__('store.admin.products.filters.'.$name)" />
                <select id="{{ $name }}" name="{{ $name }}" class="mt-1 rounded-md border-gray-300 text-sm shadow-sm">
                    <option value="">{{ __('store.admin.products.filters.any') }}</option>
                    @foreach ($options as $option)
                        <option value="{{ $option }}" @selected(($filters[$name] ?? '') === $option)>{{ __(($name === 'status' ? 'store.product_statuses.' : 'store.types.').$option) }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach
        <div>
            <x-input-label for="category" :value="__('store.admin.products.filters.category')" />
            <select id="category" name="category" class="mt-1 rounded-md border-gray-300 text-sm shadow-sm">
                <option value="">{{ __('store.admin.products.filters.any') }}</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((int) ($filters['category'] ?? 0) === $category->id)>{{ $category->localized('name') }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label for="stock" :value="__('store.admin.products.filters.stock')" />
            <select id="stock" name="stock" class="mt-1 rounded-md border-gray-300 text-sm shadow-sm">
                <option value="">{{ __('store.admin.products.filters.any') }}</option>
                <option value="low" @selected(($filters['stock'] ?? '') === 'low')>{{ __('store.admin.products.filters.low') }}</option>
                <option value="out" @selected(($filters['stock'] ?? '') === 'out')>{{ __('store.admin.products.filters.out') }}</option>
            </select>
        </div>
        <x-secondary-button type="submit">{{ __('store.admin.orders.find') }}</x-secondary-button>
        <a href="{{ route('admin.store.products.export', request()->query()) }}" class="text-sm font-medium text-brand-700 underline">{{ __('store.admin.orders.export_csv') }}</a>
    </form>

    @if ($products->isEmpty())
        <p class="mt-6 rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-10 text-center text-sm text-gray-500" data-test="products-empty">{{ __('store.admin.products.empty') }}</p>
    @else
        <div class="mt-6 overflow-x-auto rounded-2xl border border-gray-200 bg-white">
            <table class="min-w-full divide-y divide-gray-100 text-sm">
                <thead class="text-xs uppercase"><tr>
                    @foreach (['product', 'type', 'price', 'stock', 'sold', 'status'] as $column)
                        <th class="px-4 py-2 text-start font-semibold">{{ __('store.admin.products.columns.'.$column) }}</th>
                    @endforeach
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($products as $product)
                        @php($cover = $product->images->first())
                        @php($stock = $product->variants->isNotEmpty() ? $product->variants->sum('stock') : $product->stock)
                        <tr data-test="product-row">
                            <td class="px-4 py-3">
                                <a href="{{ route('admin.store.products.edit', $product) }}" class="flex items-center gap-3">
                                    <span class="h-10 w-10 shrink-0 overflow-hidden rounded-lg bg-gray-50">@if ($cover)<img src="{{ $cover->url(480) }}" alt="" class="h-full w-full object-cover">@endif</span>
                                    <span><span class="font-medium text-brand-700 underline">{{ $product->localized('name') }}</span><span class="block text-xs text-gray-500">{{ $product->category?->localized('name') }}@if ($product->sku) · <span dir="ltr">{{ $product->sku }}</span>@endif</span></span>
                                </a>
                            </td>
                            <td class="px-4 py-3">{{ __('store.types.'.$product->type) }}@if ($product->isDigital())<span class="block text-xs text-gray-500">{{ __('store.delivery_modes.'.$product->delivery_mode) }}</span>@endif</td>
                            <td class="px-4 py-3 tabular-nums">{{ $store->money($product->price) }}@if ($product->variants->isNotEmpty())<span class="block text-xs text-gray-500">{{ trans_choice('store.admin.products.variants_count', $product->variants->count(), ['count' => $product->variants->count()]) }}</span>@endif</td>
                            <td class="px-4 py-3 tabular-nums">
                                @if ($product->track_stock)
                                    <span @class(['font-semibold', 'text-red-700' => $stock <= 0, 'text-amber-700' => $stock > 0 && $stock <= ($product->low_stock_threshold ?? $threshold)])>{{ $stock }}</span>
                                @else
                                    <span class="text-gray-500">{{ $product->delivery_mode === 'keys' ? __('store.admin.products.keys_pool') : __('store.admin.products.not_counted') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 tabular-nums">{{ $product->sold_count }}</td>
                            <td class="px-4 py-3"><span @class(['rounded-full px-2 py-0.5 text-xs font-semibold', 'bg-green-100 text-green-800' => $product->status === 'active', 'bg-amber-100 text-amber-800' => $product->status === 'draft', 'bg-gray-100 text-gray-600' => $product->status === 'archived'])>{{ __('store.product_statuses.'.$product->status) }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $products->links() }}</div>
    @endif
</x-layouts.admin>
