{{-- One property in a list: its pictures (previous and next when there are several) with the sale or rent badge, title, place, main figures and price. --}}
@php
    $cover = $property->images->first();
    $pictureUrls = $property->images->map(fn ($picture) => $picture->url(480))->values()->all();
    $number = fn (float $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale());
@endphp
<article class="group relative flex h-full flex-col overflow-hidden rounded-3xl bg-white p-2.5 shadow-[0_2px_10px_-4px_rgb(0_0_0/.07)] ring-1 ring-gray-200/70 transition hover:-translate-y-0.5 hover:shadow-[0_8px_20px_-10px_rgb(0_0_0/.14)] dark:bg-surface" data-test="property-card">
    <div class="relative aspect-[4/3] overflow-hidden rounded-2xl bg-sage" @if (count($pictureUrls) > 1) x-data="{ pictures: @js($pictureUrls), shown: 0, step(by) { this.shown = (this.shown + by + this.pictures.length) % this.pictures.length } }" @endif>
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
        <span class="absolute end-3 top-3 rounded-full bg-white/95 px-3 py-1 text-xs font-medium text-gray-900 shadow-sm">{{ __('properties.purposes.'.$property->purpose) }}</span>
        <x-favorite-button :property="$property" class="absolute start-3 top-3" size="h-9 w-9" />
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
    <div class="flex flex-1 flex-col px-2.5 pb-1.5 pt-4">
        <h3 class="font-sans font-semibold text-gray-900"><a href="{{ $property->url() }}" class="after:absolute after:inset-0 after:content-['']">{{ $property->localized('title') }}</a></h3>
        <p class="mt-1 flex items-center gap-1.5 text-xs text-gray-500">@svg('lucide-map-pin', 'h-3.5 w-3.5 shrink-0', ['aria-hidden' => 'true']) {{ $property->locationLabel() }}</p>
        <ul class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-600">
            @if ($property->hasRooms() && $property->bedrooms)
                <li class="flex items-center gap-1">@svg('lucide-bed-double', 'h-3.5 w-3.5 text-gray-400', ['aria-hidden' => 'true']) {{ trans_choice('properties.card.bedrooms', $property->bedrooms, ['count' => $property->bedrooms]) }}</li>
            @endif
            @if ($property->bathrooms)
                <li class="flex items-center gap-1">@svg('lucide-bath', 'h-3.5 w-3.5 text-gray-400', ['aria-hidden' => 'true']) {{ trans_choice('properties.card.bathrooms', $property->bathrooms, ['count' => $property->bathrooms]) }}</li>
            @endif
            @if ($property->area)
                <li class="flex items-center gap-1">@svg('lucide-scaling', 'h-3.5 w-3.5 text-gray-400', ['aria-hidden' => 'true']) {{ __('properties.area_value', ['area' => $number((float) $property->area)]) }}</li>
            @endif
            @if (! $property->hasRooms() || ! $property->bedrooms)
                <li class="flex items-center gap-1">@svg('lucide-house', 'h-3.5 w-3.5 text-gray-400', ['aria-hidden' => 'true']) {{ $realEstate->typeName($property->type) }}</li>
            @endif
        </ul>
        <div class="mt-auto flex items-center justify-between gap-3 pt-4">
            <p class="font-semibold text-gray-900" data-test="property-price">{{ $property->priceLabel() }}</p>
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-800 text-white transition group-hover:bg-brand-900" aria-hidden="true">@svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180')</span>
        </div>
    </div>
</article>
