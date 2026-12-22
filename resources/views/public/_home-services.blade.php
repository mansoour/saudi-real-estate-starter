{{-- What the office does, as picture cards in the sister store's "what makes it special" format: sale, rent, finding
     a property, listing one and a valuation (Admin > Homepage > Services). On wide screens they sit in a row and the
     one pointed at widens to show more of its picture while the others narrow; on phones they pile up like a deck as
     the page scrolls; in between, two by two. Each card: its picture (public/images/services) darkened towards the bottom, the icon
     beside the title at the top, then the description and the way in. Pages hidden in Admin > Pages are left out. --}}
@php
    $services = array_filter([
        'sale' => ['properties.sale', 'key-round'],
        'rent' => ['properties.rent', 'calendar-check'],
        'wanted' => ['requests.wanted', 'search'],
        'listing' => ['requests.listing', 'house-plus'],
        'valuation' => ['requests.valuation', 'calculator'],
    ], fn (array $service, string $page) => app(\App\Support\SitePages::class)->url($page) !== null, ARRAY_FILTER_USE_BOTH);
@endphp
@if ($services !== [])
<section class="home-section-soft" aria-labelledby="home-services-title" data-test="home-services">
    <div class="mx-auto max-w-7xl px-4 py-20 sm:px-6 lg:px-8">
        <div data-reveal class="max-w-2xl md:mx-auto md:text-center">
            <p class="home-pill">{{ $homepage->text('public.home.services_kicker') }}</p>
            <h2 id="home-services-title" class="mt-5 font-display text-4xl font-black leading-tight text-gray-900 sm:text-5xl">{{ $homepage->text('public.home.services_title') }}</h2>
            <p class="mt-3 text-gray-600">{{ $homepage->text('public.home.services_intro') }}</p>
        </div>
        <ul class="service-row mt-12">
            @foreach ($services as $key => [$route, $icon])
                <li data-reveal="zoom" class="service-card" style="--reveal-delay: {{ $loop->index * 110 }}ms; --i: {{ $loop->index }}" data-test="home-service-{{ $key }}">
                    <img src="{{ asset('images/services/'.$key.'.webp') }}" alt="" width="720" height="960" loading="lazy" decoding="async" class="service-card-image">
                    <div class="relative flex items-center gap-3">
                        <span class="service-card-icon" aria-hidden="true">@svg('lucide-'.$icon, 'h-5 w-5')</span>
                        <h3 class="font-display text-xl font-black leading-snug text-white">{{ $homepage->text('public.home.services.'.$key.'.title') }}</h3>
                    </div>
                    <div class="service-card-more relative mt-auto">
                        <p class="text-sm leading-relaxed text-white/85">{{ $homepage->text('public.home.services.'.$key.'.body') }}</p>
                        <a href="{{ route($route) }}" class="why-cta mt-5">
                            {{ $homepage->text('public.home.services.'.$key.'.cta') }}
                            <span class="why-cta-arrow" aria-hidden="true">@svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180')</span>
                        </a>
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</section>
@endif
