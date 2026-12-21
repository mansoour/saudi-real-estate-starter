{{-- Featured properties, then the newest (Admin > Homepage > Properties). --}}
<section class="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-8" aria-labelledby="home-properties-title" data-test="home-properties">
    <div data-reveal class="flex flex-wrap items-end justify-between gap-3">
        <div class="max-w-2xl">
            <h2 id="home-properties-title" class="font-display text-2xl font-bold text-gray-900 sm:text-3xl">{{ $homepage->text('public.home.properties_title') }}</h2>
            <p class="mt-2 text-gray-600">{{ $homepage->text('public.home.properties_intro') }}</p>
        </div>
        <a href="{{ route('properties.index') }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-brand-700 hover:underline">{{ $homepage->text('public.home.properties_all') }} @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</a>
    </div>
    <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($featuredProperties as $property)
            @include('properties._card', ['property' => $property])
        @endforeach
    </div>
</section>
