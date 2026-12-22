{{-- One property in a list: its pictures (previous and next when there are several) with the sale or rent tab cut
     into their top corner, the title, the place, the main figures under a line, then the price and a "View details"
     button sitting in a cut-out at the card's bottom corner. The whole card opens the property. --}}
@php
    $cover = $property->images->first();
    $pictureUrls = $property->images->map(fn ($picture) => $picture->url(480))->values()->all();
    $number = fn (float $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale());
@endphp
<article class="prop-card group" data-test="property-card">
    <div class="prop-card-media" @if (count($pictureUrls) > 1) x-data="{ pictures: @js($pictureUrls), shown: 0, step(by) { this.shown = (this.shown + by + this.pictures.length) % this.pictures.length } }" @endif>
        @if ($cover)
            <img src="{{ $cover->url(480) }}" @if (count($pictureUrls) > 1) :src="pictures[shown]" @endif alt="{{ $property->localized('title') }}" loading="lazy" class="h-full w-full object-cover transition duration-500 group-hover:scale-[1.04]">
            @if (count($pictureUrls) > 1)
                <button type="button" @click.prevent.stop="step(-1)" class="picture-arrow start-2" aria-label="{{ __('properties.card.previous_picture') }}" data-test="card-previous-picture">@svg('lucide-chevron-left', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</button>
                <button type="button" @click.prevent.stop="step(1)" class="picture-arrow end-2" aria-label="{{ __('properties.card.next_picture') }}" data-test="card-next-picture">@svg('lucide-chevron-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</button>
            @endif
        @else
            <span class="flex h-full w-full flex-col items-center justify-center gap-2 text-brand-300">
                @svg('lucide-building-2', 'h-12 w-12', ['aria-hidden' => 'true'])
                <span class="text-xs text-gray-500">{{ __('properties.card.no_picture') }}</span>
            </span>
        @endif
        <span @class(['prop-card-tab', 'text-brand-700' => $property->purpose === 'sale', 'text-[#a8742f]' => $property->purpose === 'rent'])>{{ __('properties.purposes.'.$property->purpose) }}</span>
        <x-favorite-button :property="$property" class="absolute end-3 top-3 z-10" size="h-9 w-9" />
        @if ($property->is_featured || $property->status !== 'available')
            <span class="absolute bottom-3 start-3 flex flex-wrap gap-1">
                @if ($property->is_featured)
                    <span class="rounded-full bg-accent px-2.5 py-1 text-xs font-medium text-on-accent">{{ __('properties.card.featured') }}</span>
                @endif
                @if ($property->status !== 'available')
                    <span class="rounded-full bg-gray-900/80 px-2.5 py-1 text-xs font-medium text-white">{{ __('properties.statuses.'.$property->status) }}</span>
                @endif
            </span>
        @endif
    </div>
    <div class="flex flex-1 flex-col px-2 pb-1 pt-4">
        <h3 class="font-display text-lg font-black leading-snug text-gray-900"><a href="{{ $property->url() }}" class="after:absolute after:inset-0 after:content-['']">{{ $property->localized('title') }}</a></h3>
        <p class="mt-1.5 flex items-center gap-1.5 text-sm text-gray-500">@svg('lucide-map-pin', 'h-4 w-4 shrink-0', ['aria-hidden' => 'true']) {{ $property->locationLabel() }}</p>
        <ul class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-gray-100 pt-4 text-sm text-gray-600">
            @if ($property->hasRooms() && $property->bedrooms)
                <li class="flex items-center gap-1.5">@svg('lucide-bed-double', 'h-4 w-4 text-gray-500', ['aria-hidden' => 'true']) {{ trans_choice('properties.card.bedrooms', $property->bedrooms, ['count' => $property->bedrooms]) }}</li>
            @endif
            @if ($property->bathrooms)
                <li class="flex items-center gap-1.5">@svg('lucide-bath', 'h-4 w-4 text-gray-500', ['aria-hidden' => 'true']) {{ trans_choice('properties.card.bathrooms', $property->bathrooms, ['count' => $property->bathrooms]) }}</li>
            @endif
            @if ($property->area)
                <li class="flex items-center gap-1.5">@svg('lucide-scaling', 'h-4 w-4 text-gray-500', ['aria-hidden' => 'true']) {{ __('properties.area_value', ['area' => $number((float) $property->area)]) }}</li>
            @endif
            @if (! $property->hasRooms() || ! $property->bedrooms)
                <li class="flex items-center gap-1.5">@svg('lucide-house', 'h-4 w-4 text-gray-500', ['aria-hidden' => 'true']) {{ $realEstate->typeName($property->type) }}</li>
            @endif
        </ul>
        {{-- The amount on one line; for a rental, its period underneath in small type, clear of the button. --}}
        <p class="mt-auto pe-36 pt-5 font-display text-gray-900" data-test="property-price">
            <span class="block whitespace-nowrap text-lg font-black">{{ \App\Billing\Money::amount((float) $property->price, (string) config('saas.currency', 'SAR')) }}</span>
            @if ($property->forRent() && $property->rent_period)
                <span class="block text-xs font-semibold text-gray-500">{{ __('properties.per_period', ['period' => __('properties.rent_periods_short.'.$property->rent_period)]) }}</span>
            @endif
        </p>
    </div>
    {{-- The pill opens the property too (the title is the link people focus). --}}
    <span class="prop-card-notch"><a href="{{ $property->url() }}" class="prop-card-cta" tabindex="-1" aria-hidden="true" data-test="card-view">{{ __('properties.card.view') }}</a></span>
</article>
