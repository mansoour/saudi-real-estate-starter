{{-- Listed properties by city, each opening the list for that city (Admin > Homepage > Cities). --}}
<section class="mx-auto max-w-6xl px-4 py-14 sm:px-6 lg:px-8" aria-labelledby="home-cities-title" data-test="home-cities">
    <div data-reveal class="max-w-2xl">
        <h2 id="home-cities-title" class="font-display text-2xl font-bold text-gray-900 sm:text-3xl">{{ $homepage->text('public.home.cities_title') }}</h2>
        <p class="mt-2 text-gray-600">{{ $homepage->text('public.home.cities_intro') }}</p>
    </div>
    <ul class="mt-8 grid grid-cols-2 gap-4 md:grid-cols-4">
        @foreach ($cityCounts as $city => $count)
            <li data-reveal style="--reveal-delay: {{ ($loop->index % 4) * 80 }}ms">
                <a href="{{ route('properties.index', ['city' => $city]) }}" class="group flex h-full items-center gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-md dark:bg-surface">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-700 to-brand-500 text-white" aria-hidden="true">@svg('lucide-building-2', 'h-5 w-5')</span>
                    <span class="min-w-0">
                        <span class="block font-semibold text-gray-900 group-hover:text-brand-700">{{ __('properties.cities.'.$city) }}</span>
                        <span class="block text-xs text-gray-500">{{ trans_choice('public.home.cities_count', $count, ['count' => $number($count)]) }}</span>
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
</section>
