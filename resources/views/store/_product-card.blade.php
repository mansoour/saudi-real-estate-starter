{{-- One product in a grid: picture, name, price (a range for variants, the old price when on sale) and whether it is out of stock. --}}
@php
    $store = app(\App\Store\Store::class);
    $cover = $product->images->first();
    [$low, $high] = $product->priceRange();
    $inStock = $product->inStock();
@endphp
<article class="group relative flex flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white transition hover:shadow-md" data-test="product-card">
    <a href="{{ $product->url() }}" class="relative block aspect-square bg-gray-50">
        @if ($cover)
            <img src="{{ $cover->url(480) }}" alt="{{ $cover->localized('alt') ?: $product->localized('name') }}" loading="lazy" class="h-full w-full object-cover transition group-hover:scale-[1.02]">
        @else
            <span class="flex h-full w-full items-center justify-center text-gray-300">@svg('lucide-'.($product->isDigital() ? 'download' : 'package'), 'h-12 w-12', ['aria-hidden' => 'true'])</span>
        @endif
        <span class="absolute start-2 top-2 flex flex-wrap gap-1">
            @if ($product->onSale())
                <span class="rounded-full bg-red-600 px-2 py-0.5 text-xs font-semibold text-white">{{ __('store.shop.sale') }}</span>
            @endif
            @if ($product->isDigital())
                <span class="rounded-full bg-white/90 px-2 py-0.5 text-xs font-semibold text-gray-700 ring-1 ring-gray-200">{{ __('store.types.digital') }}</span>
            @endif
        </span>
    </a>
    <div class="flex flex-1 flex-col gap-1 p-3">
        <h3 class="text-sm font-semibold text-gray-900"><a href="{{ $product->url() }}" class="hover:underline">{{ $product->localized('name') }}</a></h3>
        @if ($product->rating_count > 0)
            <p class="flex items-center gap-1 text-xs text-gray-600">@svg('lucide-star', 'h-3.5 w-3.5 fill-current text-amber-500', ['aria-hidden' => 'true']) {{ number_format((float) $product->rating_average, 1) }} <span class="text-gray-400">({{ $product->rating_count }})</span></p>
        @endif
        <p class="mt-auto flex flex-wrap items-baseline gap-2 pt-1">
            <span class="font-semibold text-brand-800">{{ $low === $high ? $store->money($low) : __('store.shop.from', ['price' => $store->money($low)]) }}</span>
            @if ($product->onSale())
                <span class="text-xs text-gray-500 line-through">{{ $store->money($product->compare_at_price) }}</span>
            @endif
        </p>
        @unless ($inStock)
            <p class="text-xs font-medium text-red-700">{{ __('store.shop.out_of_stock') }}</p>
        @endunless
    </div>
</article>
