{{-- Every city served (Admin → Properties → Cities), with its picture and how many properties it has. --}}
@php
    $sitePages = app(\App\Support\SitePages::class);
    $title = $sitePages->title('cities', __('places.public.title'));
    $number = fn (int $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale());
@endphp
<x-layouts.public :title="$title">
    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8" data-test="cities">
        <x-public-page-heading page="cities" :title="$title" :intro="__('places.public.intro')" icon="map-pinned" />
        <ul class="mt-10 grid grid-cols-2 gap-4 sm:gap-6 md:grid-cols-3 lg:grid-cols-4">
            @foreach ($cities as $city)
                <li data-reveal style="--reveal-delay: {{ ($loop->index % 4) * 70 }}ms">
                    <a href="{{ route('cities.show', $city['code']) }}" class="city-card group" data-test="city-card-{{ $city['code'] }}">
                        @if ($city['image'])
                            <img src="{{ $city['image'] }}" alt="" loading="lazy" decoding="async" class="absolute inset-0 h-full w-full object-cover transition duration-700 group-hover:scale-105">
                        @else
                            <span class="absolute inset-0 flex items-center justify-center bg-gradient-to-br from-brand-800 to-brand-600" aria-hidden="true"><img src="{{ asset('images/logo-mark.svg') }}" alt="" class="h-24 w-24 opacity-20 brightness-0 invert"></span>
                        @endif
                        <span class="absolute inset-0 bg-gradient-to-t from-black/75 via-black/15 to-transparent" aria-hidden="true"></span>
                        <span class="relative mt-auto p-4 sm:p-5">
                            <span class="block font-display text-2xl font-medium text-white sm:text-3xl">{{ $city['name'] }}</span>
                            <span class="mt-1 inline-flex items-center gap-1.5 text-sm text-white/85">{{ trans_choice('public.home.cities_count', $city['count'], ['count' => $number($city['count'])]) }} @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</x-layouts.public>
