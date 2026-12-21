{{-- One property in a list: its cover, price, title, place and main figures. --}}
@php($cover = $property->images->first())
<article class="group flex flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white transition hover:shadow-md dark:bg-surface" data-test="property-card">
    <a href="{{ $property->url() }}" class="relative block aspect-[4/3] bg-gray-50">
        @if ($cover)
            <img src="{{ $cover->url(480) }}" alt="{{ $property->localized('title') }}" loading="lazy" class="h-full w-full object-cover transition group-hover:scale-[1.02]">
        @else
            <span class="flex h-full w-full flex-col items-center justify-center gap-2 text-gray-300">
                @svg('lucide-building-2', 'h-12 w-12', ['aria-hidden' => 'true'])
                <span class="text-xs text-gray-400">{{ __('properties.card.no_picture') }}</span>
            </span>
        @endif
        <span class="absolute start-2 top-2 flex flex-wrap gap-1">
            <span @class(['rounded-full px-2.5 py-0.5 text-xs font-semibold', 'bg-brand-700 text-white' => $property->purpose === 'sale', 'bg-accent text-brand-900' => $property->purpose === 'rent'])>{{ __('properties.purposes.'.$property->purpose) }}</span>
            @if ($property->is_featured)
                <span class="rounded-full bg-white/90 px-2.5 py-0.5 text-xs font-semibold text-gray-800 ring-1 ring-gray-200">{{ __('properties.card.featured') }}</span>
            @endif
            @if ($property->status !== 'available')
                <span class="rounded-full bg-gray-900/80 px-2.5 py-0.5 text-xs font-semibold text-white">{{ __('properties.statuses.'.$property->status) }}</span>
            @endif
        </span>
    </a>
    <div class="flex flex-1 flex-col gap-1.5 p-4">
        <p class="font-display text-lg font-bold text-brand-800" data-test="property-price">{{ $property->priceLabel() }}</p>
        <h3 class="text-sm font-semibold text-gray-900"><a href="{{ $property->url() }}" class="hover:underline">{{ $property->localized('title') }}</a></h3>
        <p class="flex items-center gap-1.5 text-xs text-gray-600">@svg('lucide-map-pin', 'h-3.5 w-3.5 shrink-0', ['aria-hidden' => 'true']) {{ $property->locationLabel() }}</p>
        <ul class="mt-auto flex flex-wrap gap-x-4 gap-y-1 border-t border-gray-100 pt-3 text-xs text-gray-700">
            <li class="flex items-center gap-1.5">@svg('lucide-home', 'h-3.5 w-3.5 text-gray-400', ['aria-hidden' => 'true']) {{ __('properties.types.'.$property->type) }}</li>
            @if ($property->area)
                <li class="flex items-center gap-1.5">@svg('lucide-ruler', 'h-3.5 w-3.5 text-gray-400', ['aria-hidden' => 'true']) {{ __('properties.area_value', ['area' => \Illuminate\Support\Number::format((float) $property->area)]) }}</li>
            @endif
            @if ($property->hasRooms() && $property->bedrooms)
                <li class="flex items-center gap-1.5">@svg('lucide-bed-double', 'h-3.5 w-3.5 text-gray-400', ['aria-hidden' => 'true']) {{ trans_choice('properties.card.bedrooms', $property->bedrooms, ['count' => $property->bedrooms]) }}</li>
            @endif
            @if ($property->bathrooms)
                <li class="flex items-center gap-1.5">@svg('lucide-bath', 'h-3.5 w-3.5 text-gray-400', ['aria-hidden' => 'true']) {{ trans_choice('properties.card.bathrooms', $property->bathrooms, ['count' => $property->bathrooms]) }}</li>
            @endif
        </ul>
    </div>
</article>
