{{-- What the office does, as picture cards in the sister store's "what makes it special" format: sale, rent, finding
     a property, listing one and a valuation (Admin > Homepage > Services), five in a row on wide screens and one
     under another on phones. Each card: its picture (public/images/services) darkened towards the bottom, the icon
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
        <div data-reveal class="mx-auto max-w-2xl text-center">
            <p class="home-pill">{{ $homepage->text('public.home.services_kicker') }}</p>
            <h2 id="home-services-title" class="mt-5 font-display text-4xl font-black leading-tight text-gray-900 sm:text-5xl">{{ $homepage->text('public.home.services_title') }}</h2>
            <p class="mt-3 text-gray-600">{{ $homepage->text('public.home.services_intro') }}</p>
        </div>
        <ul @class(['mt-12 grid gap-4 md:grid-cols-2', 'lg:grid-cols-5' => count($services) === 5, 'lg:grid-cols-4' => count($services) === 4, 'lg:grid-cols-3' => count($services) <= 3])>
            @foreach ($services as $key => [$route, $icon])
                <li data-reveal class="service-card" style="--reveal-delay: {{ $loop->index * 90 }}ms" data-test="home-service-{{ $key }}">
                    <img src="{{ asset('images/services/'.$key.'.webp') }}" alt="" width="720" height="960" loading="lazy" decoding="async" class="service-card-image">
                    <div class="relative flex items-center gap-3">
                        <span class="service-card-icon" aria-hidden="true">@svg('lucide-'.$icon, 'h-5 w-5')</span>
                        <h3 class="font-display text-xl font-black leading-snug text-white">{{ $homepage->text('public.home.services.'.$key.'.title') }}</h3>
                    </div>
                    <div class="relative mt-auto">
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
