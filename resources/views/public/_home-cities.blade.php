{{-- The cities, in the sister store's "four steps" format (Admin > Homepage > Cities): one city open at a time,
     with its words, its count and its picture; the closed ones show their picture as their background. On wide
     screens the cards sit in a row and the section holds still while the page scrolls, opening one city after
     another; on small screens they pile up like a deck as the page scrolls and the one on top opens. Focusing or
     tapping a card opens it too (resources/js/step-cards.ts). The open card leads to that city's page. --}}
<section class="steps-section" aria-labelledby="home-cities-title" data-test="home-cities" x-data="stepCards">
    <div class="step-track" data-step-track>
    <div class="step-stage">
    <div class="mx-auto w-full max-w-7xl px-4 py-16 sm:px-6 lg:px-8">
        <div data-reveal class="flex flex-wrap items-end justify-between gap-6">
            <div class="max-w-2xl">
                <p class="home-pill">{{ $homepage->text('public.home.cities_kicker') }}</p>
                <h2 id="home-cities-title" class="mt-5 font-display text-4xl font-black leading-tight text-gray-900 sm:text-5xl">{{ $homepage->text('public.home.cities_title') }}</h2>
                <p class="mt-3 text-gray-600">{{ $homepage->text('public.home.cities_intro') }}</p>
            </div>
            @if (app(\App\Support\SitePages::class)->url('cities'))
                <a href="{{ route('cities.index') }}" class="ms-auto inline-flex items-center gap-2 text-sm font-bold text-gray-900 hover:text-brand-700 sm:ms-0" data-test="home-cities-all">
                    {{ $homepage->text('public.home.cities_all') }}
                    <span class="step-link-arrow" aria-hidden="true">@svg('lucide-arrow-up-right', 'h-3.5 w-3.5 rtl:-scale-x-100')</span>
                </a>
            @endif
        </div>
        <ol data-reveal class="step-row mt-10" style="--reveal-delay: 150ms" @mouseleave="hover(null)">
            @foreach ($homeCities as $city)
                <li class="step-card" data-step-card style="--i: {{ $loop->index }}" :class="{ 'is-open': shown() === {{ $loop->index }} }" @class(['is-open' => $loop->first])
                    @mouseenter="hover({{ $loop->index }})" @focusin="open = {{ $loop->index }}" @click="open = {{ $loop->index }}" tabindex="0" data-test="home-city-{{ $city['code'] }}">
                    @if ($city['image'])
                        <img src="{{ $city['image'] }}" alt="" loading="lazy" decoding="async" class="step-bg">
                    @else
                        <span class="step-bg bg-gradient-to-br from-brand-800 to-brand-600" aria-hidden="true"></span>
                    @endif
                    <div class="step-text">
                        <h3 class="font-display text-xl font-black leading-snug text-gray-900 sm:text-2xl">{{ $city['name'] }}</h3>
                        <p class="step-body mt-3 text-sm leading-relaxed text-gray-600">{{ $city['description'] ?: $homepage->text('public.home.cities_card', ['city' => $city['name']]) }}</p>
                        <a href="{{ route('cities.show', $city['code']) }}" class="step-more mt-auto flex items-center gap-2 pt-6 text-sm font-bold text-gray-900 hover:text-brand-700" @click.stop>
                            {{ trans_choice('public.home.cities_count', $city['count'], ['count' => $number($city['count'])]) }}
                            <span class="step-dot" aria-hidden="true">@svg('lucide-arrow-right', 'h-3.5 w-3.5 rtl:rotate-180')</span>
                        </a>
                    </div>
                    @if ($city['image'])
                        <img src="{{ $city['image'] }}" alt="" loading="lazy" decoding="async" class="step-image">
                    @endif
                    <span class="step-corner" aria-hidden="true">@svg('lucide-arrow-up-right', 'h-3.5 w-3.5 rtl:-scale-x-100')</span>
                </li>
            @endforeach
        </ol>
    </div>
    </div>
    </div>
</section>
