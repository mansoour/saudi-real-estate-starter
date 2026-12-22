{{-- The cities with the most listings, each a picture card opening that city's page, and a link to every city (Admin > Homepage > Cities). --}}
<section class="mx-auto max-w-7xl px-4 py-20 sm:px-6 lg:px-8" aria-labelledby="home-cities-title" data-test="home-cities">
    <div data-reveal class="flex flex-wrap items-end justify-between gap-6">
        <div class="max-w-2xl">
            <p class="home-pill">{{ $homepage->text('public.home.cities_kicker') }}</p>
            <h2 id="home-cities-title" class="mt-5 font-display text-4xl font-black leading-tight text-gray-900 sm:text-5xl">{{ $homepage->text('public.home.cities_title') }}</h2>
            <p class="mt-3 text-gray-600">{{ $homepage->text('public.home.cities_intro') }}</p>
        </div>
        @if (app(\App\Support\SitePages::class)->url('cities'))
            <a href="{{ route('cities.index') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-brand-700 hover:underline" data-test="home-cities-all">
                {{ $homepage->text('public.home.cities_all') }} @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])
            </a>
        @endif
    </div>
    <ul class="mt-10 grid grid-cols-2 gap-4 sm:gap-6 lg:grid-cols-4">
        @foreach ($homeCities as $city)
            <li data-reveal style="--reveal-delay: {{ $loop->index * 80 }}ms">
                <a href="{{ route('cities.show', $city['code']) }}" class="city-card group" data-test="home-city-{{ $city['code'] }}">
                    @if ($city['image'])
                        <img src="{{ $city['image'] }}" alt="" loading="lazy" decoding="async" class="absolute inset-0 h-full w-full object-cover transition duration-700 group-hover:scale-105">
                    @else
                        <span class="absolute inset-0 flex items-center justify-center bg-gradient-to-br from-brand-800 to-brand-600" aria-hidden="true"><img src="{{ asset('images/logo-mark.svg') }}" alt="" class="h-24 w-24 opacity-20 brightness-0 invert"></span>
                    @endif
                    <span class="absolute inset-0 bg-gradient-to-t from-black/75 via-black/15 to-transparent" aria-hidden="true"></span>
                    <span class="relative mt-auto p-4 sm:p-5">
                        <span class="block font-display text-2xl font-black text-white sm:text-3xl">{{ $city['name'] }}</span>
                        <span class="mt-1 inline-flex items-center gap-1.5 text-sm text-white/85">{{ trans_choice('public.home.cities_count', $city['count'], ['count' => $number($city['count'])]) }} @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</span>
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
</section>
