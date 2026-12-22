{{-- What the office does: properties for sale and for rent, finding a property, listing one, a valuation (Admin > Homepage > Services). Pages hidden in Admin > Pages are left out. --}}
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
        <ul @class(['mt-12 grid gap-5 sm:grid-cols-2', 'lg:grid-cols-5' => count($services) === 5, 'lg:grid-cols-4' => count($services) === 4, 'lg:grid-cols-3' => count($services) <= 3])>
            @foreach ($services as $key => [$route, $icon])
                <li data-reveal style="--reveal-delay: {{ $loop->index * 80 }}ms" data-test="home-service-{{ $key }}">
                    <a href="{{ route($route) }}" class="home-service group">
                        {{-- The icon beside the title (project rule for cards), the description and the link underneath. --}}
                        <div class="flex items-center gap-3">
                            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-sage text-brand-800 transition group-hover:bg-brand-800 group-hover:text-accent" aria-hidden="true">@svg('lucide-'.$icon, 'h-6 w-6')</span>
                            <h3 class="font-display text-lg font-black leading-snug text-gray-900">{{ $homepage->text('public.home.services.'.$key.'.title') }}</h3>
                        </div>
                        <p class="mt-4 grow text-sm leading-relaxed text-gray-600">{{ $homepage->text('public.home.services.'.$key.'.body') }}</p>
                        <span class="mt-5 inline-flex items-center gap-1.5 text-sm font-semibold text-brand-700">{{ $homepage->text('public.home.services.'.$key.'.cta') }} @svg('lucide-arrow-right', 'h-4 w-4 transition group-hover:translate-x-0.5 rtl:rotate-180 rtl:group-hover:-translate-x-0.5', ['aria-hidden' => 'true'])</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</section>
@endif
