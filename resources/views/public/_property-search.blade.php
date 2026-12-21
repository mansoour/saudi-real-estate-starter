{{-- The home page's opening: a picture (Admin → Home page → Opening; a villa by the sea until one is uploaded) under a fade, the headline with its last word in green, two buttons, and the property search card (location, type, price range). Shown while the animated hero is off. --}}
@php
    $heroImage = $homepage->image('hero');
    $tourVideo = \App\Branding\Hero::youtubeId((string) $homepage->section('hero')['video_url']);
    $headline = $homepage->text('public.home.headline');
    $split = mb_strrpos($headline, ' ');
    [$headlineStart, $headlineEnd] = $split === false ? ['', $headline] : [mb_substr($headline, 0, $split + 1), mb_substr($headline, $split + 1)];
    $number = fn (int $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale());
    $priceRanges = collect(config('real_estate.price_ranges'))->map(fn (array $range) => [
        'value' => ($range[0] ?? '').'-'.($range[1] ?? ''),
        'label' => match (true) {
            $range[0] === null => __('public.home.search.price_upto', ['max' => $number($range[1])]),
            $range[1] === null => __('public.home.search.price_over', ['min' => $number($range[0])]),
            default => __('public.home.search.price_between', ['min' => $number($range[0]), 'max' => $number($range[1])]),
        },
    ]);
    $searchSelect = 'mt-0.5 block w-full cursor-pointer appearance-none border-0 bg-transparent p-0 pe-6 text-sm text-gray-600 focus:ring-0';
@endphp
<section class="home-hero relative -mt-[65px] pt-[65px]" data-logo-hero data-floating-after data-test="home-intro">
    <div class="home-hero-media" aria-hidden="true">
        <img src="{{ $heroImage['url'] }}" alt="" width="{{ $heroImage['width'] }}" height="{{ $heroImage['height'] }}" fetchpriority="high" decoding="async"
             @class(['h-full w-full object-cover', 'ltr:-scale-x-100' => $homepage->section('hero')['mirror']]) data-test="home-hero-image">
        <div class="home-hero-fade"></div>
    </div>
    <span class="home-hero-arc" aria-hidden="true"></span>

    <div class="relative mx-auto max-w-7xl px-4 pb-36 pt-14 sm:px-6 lg:px-8 lg:pb-44 lg:pt-20">
        <div class="hero-enter max-w-xl">
            @include('public._hero-logo')
            <p class="home-pill">{{ $homepage->text('public.home.eyebrow') }}</p>
            <h1 class="mt-6 font-display text-5xl font-medium leading-[1.08] text-gray-900 sm:text-6xl lg:text-7xl">{{ $headlineStart }}<span class="text-brand-600">{{ $headlineEnd }}</span></h1>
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

{{-- The search card, over the opening's lower edge. Price ranges set both limits of the list. --}}
<div class="relative z-10 mx-auto -mt-24 max-w-6xl px-4 sm:px-6 lg:px-8">
    <form method="GET" action="{{ route('properties.index') }}" role="search" aria-label="{{ __('public.home.search.label') }}"
          class="home-search hero-enter hero-enter-late grid gap-1 rounded-[1.75rem] bg-white p-3 shadow-[0_20px_50px_-20px_rgb(0_0_0/.25)] md:grid-cols-[1fr_1fr_1fr_auto] md:items-center md:rounded-full md:p-2.5 md:ps-6"
          data-test="home-search" x-data="{ price: '' }">
        <label class="home-search-field">
            <span class="home-search-icon" aria-hidden="true">@svg('lucide-map-pin', 'h-4 w-4')</span>
            <span class="min-w-0 flex-1">
                <span class="block text-xs font-semibold text-gray-900">{{ __('public.home.search.location') }}</span>
                <select name="city" class="{{ $searchSelect }}">
                    <option value="">{{ __('public.home.search.any_location') }}</option>
                    @foreach (array_keys(config('real_estate.cities')) as $city)
                        <option value="{{ $city }}">{{ __('properties.cities.'.$city) }}</option>
                    @endforeach
                </select>
            </span>
        </label>
        <label class="home-search-field md:border-s md:border-gray-200">
            <span class="home-search-icon" aria-hidden="true">@svg('lucide-house', 'h-4 w-4')</span>
            <span class="min-w-0 flex-1">
                <span class="block text-xs font-semibold text-gray-900">{{ __('public.home.search.type') }}</span>
                <select name="type" class="{{ $searchSelect }}">
                    <option value="">{{ __('public.home.search.any_type') }}</option>
                    @foreach (config('real_estate.types') as $type)
                        <option value="{{ $type }}">{{ __('properties.types.'.$type) }}</option>
                    @endforeach
                </select>
            </span>
        </label>
        <label class="home-search-field md:border-s md:border-gray-200">
            <span class="home-search-icon" aria-hidden="true">@svg('lucide-tag', 'h-4 w-4')</span>
            <span class="min-w-0 flex-1">
                <span class="block text-xs font-semibold text-gray-900">{{ __('public.home.search.price') }}</span>
                <select x-model="price" class="{{ $searchSelect }}">
                    <option value="">{{ __('public.home.search.any_price') }}</option>
                    @foreach ($priceRanges as $range)
                        <option value="{{ $range['value'] }}">{{ $range['label'] }}</option>
                    @endforeach
                </select>
            </span>
            <input type="hidden" name="min_price" :value="price.split('-')[0]" :disabled="! price.split('-')[0]" disabled>
            <input type="hidden" name="max_price" :value="price.split('-')[1]" :disabled="! price.split('-')[1]" disabled>
        </label>
        <button type="submit" class="mt-2 inline-flex items-center justify-center gap-2 rounded-full bg-brand-800 px-10 py-3.5 text-sm font-medium text-white transition hover:bg-brand-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2 md:mt-0">
            @svg('lucide-search', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('public.home.search_submit') }}
        </button>
    </form>
</div>
