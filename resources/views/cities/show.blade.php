{{-- A city's page, or one of its districts: the picture, the districts with how many properties each has, and the properties (sale, rent or both). --}}
@php
    $number = fn (int $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale());
    $districtName = $district ? $realEstate->districtName($code, $district) : null;
    $heading = $district ? __('places.public.district_title', ['district' => $districtName, 'city' => $place['name']]) : __('places.public.city_title', ['city' => $place['name']]);
    $count = $district ? ($districtCounts[$district] ?? 0) : $total;
    $here = fn (array $query = []) => $district ? route('cities.district', [$code, $district, ...$query]) : route('cities.show', [$code, ...$query]);
    app(\App\Support\PageMeta::class)->describe($place['description'] ?: __('places.public.meta', ['place' => $districtName ?? $place['name']]));
@endphp
<x-layouts.public :title="$heading">
    <section class="relative overflow-hidden" data-test="city-page" data-city="{{ $code }}">
        <div class="absolute inset-0" aria-hidden="true">
            @if ($place['image'])<img src="{{ $place['image'] }}" alt="" class="h-full w-full object-cover" decoding="async">@endif
            <div class="absolute inset-0 bg-gradient-to-t from-brand-900/90 via-brand-900/60 to-brand-900/30"></div>
        </div>
        <div class="relative mx-auto flex min-h-[22rem] max-w-7xl flex-col justify-end px-4 pb-14 pt-16 text-white sm:px-6 lg:min-h-[26rem] lg:px-8 lg:pb-16">
            <nav aria-label="{{ __('places.public.breadcrumb') }}" class="text-sm text-white/80">
                <ol class="flex flex-wrap items-center gap-1.5">
                    @if (app(\App\Support\SitePages::class)->url('cities'))
                        <li><a href="{{ route('cities.index') }}" class="hover:text-white hover:underline">{{ __('places.public.title') }}</a></li>
                        <li aria-hidden="true">@svg('lucide-chevron-right', 'h-3.5 w-3.5 rtl:rotate-180')</li>
                    @endif
                    @if ($district)
                        <li><a href="{{ route('cities.show', $code) }}" class="hover:text-white hover:underline">{{ $place['name'] }}</a></li>
                        <li aria-hidden="true">@svg('lucide-chevron-right', 'h-3.5 w-3.5 rtl:rotate-180')</li>
                        <li aria-current="page" class="text-white">{{ $districtName }}</li>
                    @else
                        <li aria-current="page" class="text-white">{{ $place['name'] }}</li>
                    @endif
                </ol>
            </nav>
            <h1 class="mt-5 font-display text-4xl font-medium sm:text-6xl">{{ $heading }}</h1>
            @if (! $district && $place['description'])<p class="mt-4 max-w-2xl text-lg leading-relaxed text-white/85">{{ $place['description'] }}</p>@endif
            <p class="mt-5 inline-flex items-center gap-2 rounded-full bg-white/10 px-4 py-1.5 text-sm ring-1 ring-white/20">@svg('lucide-building-2', 'h-4 w-4 text-accent', ['aria-hidden' => 'true']) {{ trans_choice('public.home.cities_count', $count, ['count' => $number($count)]) }}</p>
        </div>
    </section>

    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
        @if ($realEstate->districts($code) !== [])
            <section aria-labelledby="districts-title" data-test="city-districts">
                <h2 id="districts-title" class="font-display text-2xl font-medium text-gray-900">{{ __('places.public.districts', ['city' => $place['name']]) }}</h2>
                <ul class="mt-5 flex flex-wrap gap-2">
                    @foreach ($realEstate->districts($code) as $districtCode => $name)
                        @php($districtCount = $districtCounts[$districtCode] ?? 0)
                        <li>
                            <a href="{{ route('cities.district', [$code, $districtCode]) }}" @class([
                                'inline-flex items-center gap-2 rounded-full px-4 py-2 text-sm font-medium ring-1 transition',
                                'bg-brand-800 text-white ring-brand-800' => $district === $districtCode,
                                'bg-white text-gray-800 ring-gray-200 hover:ring-brand-400' => $district !== $districtCode && $districtCount > 0,
                                'bg-white/60 text-gray-500 ring-gray-200 hover:text-gray-800' => $district !== $districtCode && $districtCount === 0,
                            ]) @if ($district === $districtCode) aria-current="page" @endif>
                                {{ $name }} <span @class(['rounded-full px-2 py-0.5 text-xs', 'bg-white/20' => $district === $districtCode, 'bg-sage text-brand-800' => $district !== $districtCode])>{{ $number($districtCount) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="mt-10" aria-labelledby="city-properties-title">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <h2 id="city-properties-title" class="font-display text-2xl font-medium text-gray-900">{{ __('places.public.available') }}</h2>
                <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                    <nav class="flex gap-1 rounded-full bg-white p-1 ring-1 ring-gray-200" aria-label="{{ __('properties.filters.purpose') }}">
                        @foreach (['' => 'public.home.search.all', 'sale' => 'ui.nav.sale', 'rent' => 'ui.nav.rent'] as $value => $label)
                            <a href="{{ $here($value ? ['purpose' => $value] : []) }}" @class(['rounded-full px-4 py-1.5 text-sm font-medium', 'bg-brand-800 text-white' => ($purpose ?? '') === $value, 'text-gray-600 hover:text-gray-900' => ($purpose ?? '') !== $value]) @if (($purpose ?? '') === $value) aria-current="page" @endif>{{ __($label) }}</a>
                        @endforeach
                    </nav>
                    <a href="{{ route('properties.index', array_filter(['city' => $code, 'district' => $district, 'purpose' => $purpose, 'view' => 'map'])) }}" class="ms-auto inline-flex items-center gap-1.5 rounded-full bg-white px-4 py-2 text-sm font-medium text-brand-800 ring-1 ring-gray-200 hover:bg-gray-50">@svg('lucide-map', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('places.public.on_map') }}</a>
                </div>
            </div>
            @if ($properties->isEmpty())
                <div class="mt-6 rounded-3xl border border-dashed border-gray-300 bg-white/60 px-6 py-12 text-center" data-test="city-empty">
                    <p class="text-gray-600">{{ __('places.public.empty') }}</p>
                    @if (app(\App\Support\SitePages::class)->url('wanted'))
                        <a href="{{ route('requests.wanted') }}" class="home-btn mt-5">{{ __('places.public.request') }} @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</a>
                    @endif
                </div>
            @else
                <div class="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($properties as $property)
                        @include('properties._card', ['property' => $property])
                    @endforeach
                </div>
                <div class="mt-8">{{ $properties->links() }}</div>
            @endif
        </section>
    </div>
</x-layouts.public>
