{{-- The home page's opening: a headline and a property search (sale or rent, city, type, words) that opens the property list with those filters. Shown when the animated hero is off. --}}
@php
    $searchField = 'block w-full rounded-xl border-gray-300 text-sm text-gray-900 shadow-sm focus:border-brand-500 focus:ring-brand-500';
@endphp
<section class="relative overflow-hidden bg-gradient-to-br from-brand-900 via-brand-800 to-brand-700 text-white" data-logo-hero data-floating-after data-test="home-intro">
    <div class="pointer-events-none absolute -end-32 -top-32 h-96 w-96 rounded-full bg-accent/20 blur-3xl" aria-hidden="true"></div>
    <div class="pointer-events-none absolute -bottom-40 -start-24 h-96 w-96 rounded-full bg-white/10 blur-3xl" aria-hidden="true"></div>
    <div class="relative mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:px-8 lg:py-24">
        <div class="hero-enter max-w-3xl">
            @include('public._hero-logo')
            <p class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-sm font-medium text-accent ring-1 ring-white/15">
                @svg('lucide-map-pin', 'h-4 w-4', ['aria-hidden' => 'true'])
                {{ $homepage->text('public.home.eyebrow') }}
            </p>
            <h1 class="mt-5 font-display text-3xl font-bold leading-tight sm:text-5xl">{{ $homepage->text('public.home.headline') }}</h1>
            <p class="mt-5 max-w-2xl text-lg text-white/85">{{ $homepage->text('public.home.intro') }}</p>
        </div>

        <form method="GET" action="{{ route('properties.index') }}" role="search" aria-label="{{ __('public.home.search.label') }}"
              class="hero-enter hero-enter-late mt-10 rounded-3xl bg-white p-4 text-gray-900 shadow-2xl sm:p-5" data-test="home-search" x-data="{ purpose: '' }">
            <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="{{ __('properties.filters.purpose') }}">
                @foreach (['' => 'public.home.search.all', 'sale' => 'properties.purposes.sale', 'rent' => 'properties.purposes.rent'] as $value => $label)
                    <label class="cursor-pointer rounded-full px-4 py-1.5 text-sm font-medium ring-1 ring-gray-200 has-[:checked]:bg-brand-700 has-[:checked]:text-white has-[:checked]:ring-brand-700">
                        <input type="radio" name="purpose" value="{{ $value }}" class="sr-only" x-model="purpose" @checked($value === '')>
                        {{ __($label) }}
                    </label>
                @endforeach
            </div>
            <div class="mt-4 grid gap-3 md:grid-cols-[1fr_1fr_1.4fr_auto]">
                <div>
                    <label for="home-city" class="sr-only">{{ __('properties.filters.city') }}</label>
                    <select id="home-city" name="city" class="{{ $searchField }}">
                        <option value="">{{ __('properties.filters.any_city') }}</option>
                        @foreach (array_keys(config('real_estate.cities')) as $city)
                            <option value="{{ $city }}">{{ __('properties.cities.'.$city) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="home-type" class="sr-only">{{ __('properties.filters.type') }}</label>
                    <select id="home-type" name="type" class="{{ $searchField }}">
                        <option value="">{{ __('properties.filters.any_type') }}</option>
                        @foreach (config('real_estate.types') as $type)
                            <option value="{{ $type }}">{{ __('properties.types.'.$type) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="home-q" class="sr-only">{{ __('properties.filters.search') }}</label>
                    <input id="home-q" name="q" type="search" maxlength="100" class="{{ $searchField }}" placeholder="{{ __('public.home.search.placeholder') }}">
                </div>
                <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-xl bg-brand-700 px-6 py-2.5 text-sm font-semibold text-white hover:bg-brand-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                    @svg('lucide-search', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('public.home.search_submit') }}
                </button>
            </div>
        </form>

        {{-- Shortcuts to the lists and to asking for a property. --}}
        <nav class="hero-enter hero-enter-late mt-6 flex flex-wrap gap-x-6 gap-y-2 text-sm font-medium" aria-label="{{ __('public.home.search.shortcuts') }}">
            @foreach ([['properties.sale', 'ui.nav.sale', 'sale'], ['properties.rent', 'ui.nav.rent', 'rent'], ['requests.wanted', 'ui.nav.wanted', 'wanted'], ['requests.listing', 'ui.nav.listing', 'listing']] as [$route, $label, $page])
                @if (app(\App\Support\SitePages::class)->url($page))
                    <a href="{{ route($route) }}" class="inline-flex items-center gap-1.5 text-white/90 underline-offset-4 hover:text-white hover:underline">{{ __($label) }} @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</a>
                @endif
            @endforeach
        </nav>
    </div>
</section>
