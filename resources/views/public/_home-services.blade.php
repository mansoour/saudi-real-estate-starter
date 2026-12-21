{{-- What a visitor can ask for: a property found, their property listed, a valuation (Admin > Homepage > Services). Pages hidden in Admin > Pages are left out. --}}
@php
    $services = array_filter([
        'wanted' => ['requests.wanted', 'search'],
        'listing' => ['requests.listing', 'house-plus'],
        'valuation' => ['requests.valuation', 'calculator'],
    ], fn (array $service, string $page) => app(\App\Support\SitePages::class)->url($page) !== null, ARRAY_FILTER_USE_BOTH);
@endphp
@if ($services !== [])
<section class="home-section-soft border-y border-gray-100" aria-labelledby="home-services-title" data-test="home-services">
    <div class="home-section-inner mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
        <div data-reveal class="max-w-2xl">
            <h2 id="home-services-title" class="font-display text-2xl font-bold text-gray-900 sm:text-3xl">{{ $homepage->text('public.home.services_title') }}</h2>
            <p class="mt-2 text-gray-600">{{ $homepage->text('public.home.services_intro') }}</p>
        </div>
        <ul class="mt-8 grid gap-5 md:grid-cols-3">
            @foreach ($services as $key => [$route, $icon])
                <li data-reveal style="--reveal-delay: {{ $loop->index * 100 }}ms" class="flex flex-col rounded-3xl border border-gray-200 bg-white p-6 shadow-sm dark:bg-surface" data-test="home-service-{{ $key }}">
                    <div class="flex items-center gap-3">
                        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-brand-50 text-brand-700" aria-hidden="true">@svg('lucide-'.$icon, 'h-6 w-6')</span>
                        <h3 class="font-display text-lg font-bold text-gray-900">{{ $homepage->text('public.home.services.'.$key.'.title') }}</h3>
                    </div>
                    <p class="mt-3 grow text-sm leading-relaxed text-gray-600">{{ $homepage->text('public.home.services.'.$key.'.body') }}</p>
                    <a href="{{ route($route) }}" class="mt-5 inline-flex items-center gap-1.5 text-sm font-semibold text-brand-700 hover:underline">{{ $homepage->text('public.home.services.'.$key.'.cta') }} @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</a>
                </li>
            @endforeach
        </ul>
    </div>
</section>
@endif
