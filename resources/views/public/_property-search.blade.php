{{-- The home page's opening: six pictures taking turns (Admin → Home page → Opening; street-level homes and a villa until staff upload their own) under a fade, the headline with its last word in green, two buttons, and the property search card (location, type, price range). Shown while the animated hero is off. --}}
@php
    $heroSlides = $homepage->heroSlides();
    $mirror = $homepage->section('hero')['mirror'];
    $tourVideo = \App\Branding\Hero::youtubeId((string) $homepage->section('hero')['video_url']);
    $headline = $homepage->text('public.home.headline');
    $split = mb_strrpos($headline, ' ');
    [$headlineStart, $headlineEnd] = $split === false ? ['', $headline] : [mb_substr($headline, 0, $split + 1), mb_substr($headline, $split + 1)];
    $number = fn (int $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale());
@endphp
<section class="home-hero relative -mt-[65px] pt-[65px]" data-logo-hero data-floating-after data-test="home-intro">
    <div class="home-hero-media" aria-hidden="true">
        @foreach ($heroSlides as $slide)
            <img src="{{ $slide['url'] }}" alt="" width="{{ $slide['width'] }}" height="{{ $slide['height'] }}" decoding="async" @if ($loop->first) fetchpriority="high" data-test="home-hero-image" @endif
                 @class(['home-hero-slide h-full w-full object-cover', 'is-active' => $loop->first, 'ltr:-scale-x-100' => $mirror]) data-home-slide>
        @endforeach
        <div class="home-hero-fade"></div>
    </div>
    @if (count($heroSlides) > 1)
        <div class="home-hero-dots" data-test="home-hero-dots">
            @foreach ($heroSlides as $slide)
                <button type="button" @class(['home-hero-dot', 'is-active' => $loop->first]) aria-current="{{ $loop->first ? 'true' : 'false' }}" aria-label="{{ __('public.home.hero_slide', ['number' => $loop->iteration]) }}" data-home-dot></button>
            @endforeach
        </div>
    @endif
    <span class="home-hero-arc" aria-hidden="true"></span>

    <div class="relative mx-auto max-w-7xl px-4 pb-36 pt-14 sm:px-6 lg:px-8 lg:pb-44 lg:pt-20">
        <div class="hero-enter max-w-xl">
            @include('public._hero-logo')
            <p class="home-pill">{{ $homepage->text('public.home.eyebrow') }}</p>
            <h1 class="mt-6 font-display text-5xl font-black leading-[1.15] text-gray-900 sm:text-6xl lg:text-7xl">{{ $headlineStart }}<span class="text-brand-600">{{ $headlineEnd }}</span></h1>
            <p class="mt-6 max-w-md whitespace-pre-line text-lg leading-relaxed text-gray-700">{{ $homepage->text('public.home.intro') }}</p>
            <div class="mt-9 flex flex-wrap items-center gap-5">
                <a href="{{ route('properties.index') }}" class="home-btn">
                    {{ $homepage->text('public.home.cta_browse') }} @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])
                </a>
                @if ($tourVideo)
                    <button type="button" class="group inline-flex items-center gap-3 text-sm font-medium text-gray-900" data-hero-video="{{ $tourVideo }}" data-test="home-tour">
                        <span class="flex h-11 w-11 items-center justify-center rounded-full bg-white/80 shadow-sm ring-1 ring-gray-200 transition group-hover:bg-white" aria-hidden="true">@svg('lucide-play', 'h-4 w-4 fill-current rtl:-scale-x-100', ['aria-hidden' => 'true'])</span>
                        {{ $homepage->text('public.home.cta_tour') }}
                    </button>
                @endif
            </div>
            @if ($tourVideo)
                @include('public._video-dialog')
            @endif
        </div>
    </div>
</section>

{{-- The search card, over the opening's lower edge: buy, rent or both, then fields visitors type in or pick from (a district sets its city; a price range sets both limits). --}}
@php
    $cityCounts = \App\Support\SiteStats::byCity();
    $locationItems = [['label' => __('public.home.search.any_location'), 'fields' => ['city' => '', 'district' => ''], 'search' => '']];
    foreach ($realEstate->cities() as $city => $cityName) {
        $locationItems[] = ['label' => $cityName, 'hint' => trans_choice('public.home.cities_count', $cityCounts[$city] ?? 0, ['count' => $number($cityCounts[$city] ?? 0)]), 'group' => __('public.home.search.city'),
            'fields' => ['city' => $city, 'district' => ''], 'search' => $realEstate->searchWords('city', $city)];
    }
    foreach ($realEstate->cities() as $city => $cityName) {
        foreach ($realEstate->districts($city) as $district => $districtName) {
            $locationItems[] = ['label' => $districtName, 'hint' => $cityName, 'group' => __('public.home.search.district'),
                'fields' => ['city' => $city, 'district' => $district], 'search' => $realEstate->searchWords('district', $district, $city).' '.$realEstate->searchWords('city', $city)];
        }
    }
    $typeItems = [['label' => __('public.home.search.any_type'), 'fields' => ['type' => ''], 'search' => '']];
    foreach ($realEstate->types() as $type => $typeName) {
        $typeItems[] = ['label' => $typeName, 'fields' => ['type' => $type], 'search' => $realEstate->searchWords('type', $type)];
    }
    // Price ranges worked out from the listings, for each tab (all, buy, rent), with how many each holds.
    $priceItems = [];
    foreach (['all' => null, 'sale' => 'sale', 'rent' => 'rent'] as $tab => $purpose) {
        $priceItems[$tab] = [['label' => __('public.home.search.any_price'), 'fields' => ['min_price' => '', 'max_price' => ''], 'search' => '']];
        foreach (\App\Support\PriceRanges::for($purpose) as $range) {
            $priceItems[$tab][] = ['label' => match (true) {
                $range['min'] === null => __('public.home.search.price_upto', ['max' => $number($range['max'])]),
                $range['max'] === null => __('public.home.search.price_over', ['min' => $number($range['min'])]),
                default => __('public.home.search.price_between', ['min' => $number($range['min']), 'max' => $number($range['max'])]),
            }, 'hint' => $range['count'] > 0 ? trans_choice('public.home.cities_count', $range['count'], ['count' => $number($range['count'])]) : null,
                'fields' => ['min_price' => (string) ($range['min'] ?? ''), 'max_price' => (string) ($range['max'] ?? '')], 'search' => implode(' ', array_filter([$range['min'], $range['max']]))];
        }
    }
@endphp
<div class="relative z-20 mx-auto -mt-24 max-w-6xl px-4 sm:px-6 lg:px-8">
    <form method="GET" action="{{ route('properties.index') }}" role="search" aria-label="{{ __('public.home.search.label') }}" class="hero-enter hero-enter-late" data-test="home-search" x-data="{ purpose: '' }">
        <div class="flex gap-1 ps-4 sm:ps-8" role="radiogroup" aria-label="{{ __('properties.filters.purpose') }}">
            @foreach (['' => 'public.home.search.all', 'sale' => 'ui.nav.sale', 'rent' => 'ui.nav.rent'] as $value => $label)
                <label class="home-search-tab" :class="purpose === @js($value) && 'is-active'" data-test="search-purpose-{{ $value ?: 'all' }}">
                    <input type="radio" name="purpose" value="{{ $value }}" class="sr-only" x-model="purpose" :disabled="purpose === '' && @js($value) === ''" @checked($value === '')>
                    {{ __($label) }}
                </label>
            @endforeach
        </div>
        <div class="home-search grid gap-1 rounded-[1.75rem] bg-white p-3 shadow-[0_8px_24px_-12px_rgb(0_0_0/.16)] md:grid-cols-[1.3fr_1fr_1fr_auto] md:items-center md:rounded-full md:p-2.5 md:ps-6">
            <x-combo-field id="location" icon="map-pin" :label="__('public.home.search.location')" :placeholder="__('public.home.search.location_placeholder')" :empty="__('public.home.search.nothing')" :items="$locationItems" :fields="['city', 'district']" />
            <x-combo-field id="type" icon="house" class="md:border-s md:border-gray-200" :label="__('public.home.search.type')" :placeholder="__('public.home.search.any_type')" :empty="__('public.home.search.nothing')" :items="$typeItems" :fields="['type']" />
            {{-- One price field per tab, so the ranges fit what is searched (switching tabs starts the price afresh). --}}
            @foreach (['all' => '', 'sale' => 'sale', 'rent' => 'rent'] as $tab => $purposeValue)
                <template x-if="purpose === @js($purposeValue)">
                    <x-combo-field id="price-{{ $tab }}" icon="tag" :label="__('public.home.search.price')" :placeholder="__('public.home.search.any_price')" :empty="__('public.home.search.nothing')" :items="$priceItems[$tab]" :fields="['min_price', 'max_price']" />
                </template>
            @endforeach
            <button type="submit" class="mt-2 inline-flex items-center justify-center gap-2 rounded-full bg-brand-800 px-10 py-3.5 text-sm font-medium text-white transition hover:bg-brand-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 md:mt-0">
                @svg('lucide-search', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('public.home.search_submit') }}
            </button>
        </div>
    </form>
</div>
