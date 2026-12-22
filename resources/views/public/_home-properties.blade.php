{{-- Featured properties, then the newest, in a row that scrolls with the arrows (Admin > Homepage > Properties). --}}
<section class="relative mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8" aria-labelledby="home-properties-title" data-test="home-properties"
         x-data="{ move(step) { const track = this.$refs.track; const dir = getComputedStyle(track).direction === 'rtl' ? -1 : 1; track.scrollBy({ left: step * dir * track.clientWidth * .9, behavior: 'smooth' }); } }">
    <div data-reveal class="flex flex-wrap items-end justify-between gap-6">
        <div class="max-w-2xl">
            <p class="home-pill">{{ $homepage->text('public.home.properties_kicker') }}</p>
            <h2 id="home-properties-title" class="mt-5 font-display text-4xl font-black text-gray-900 sm:text-5xl">{{ $homepage->text('public.home.properties_title') }}</h2>
            <p class="mt-3 text-gray-600">{{ $homepage->text('public.home.properties_intro') }}</p>
        </div>
        <div class="flex w-full items-center gap-3 sm:w-auto">
            <a href="{{ route('properties.index') }}" class="me-auto sm:me-2 text-sm font-medium text-brand-800 underline-offset-4 hover:underline">{{ $homepage->text('public.home.properties_all') }}</a>
            <button type="button" class="home-arrow" @click="move(-1)" aria-label="{{ __('public.home.previous') }}">@svg('lucide-chevron-left', 'h-5 w-5 rtl:rotate-180', ['aria-hidden' => 'true'])</button>
            <button type="button" class="home-arrow" @click="move(1)" aria-label="{{ __('public.home.next') }}">@svg('lucide-chevron-right', 'h-5 w-5 rtl:rotate-180', ['aria-hidden' => 'true'])</button>
        </div>
    </div>
    <div x-ref="track" class="home-track mt-10 flex snap-x snap-mandatory gap-6 overflow-x-auto pb-4" tabindex="0" aria-label="{{ $homepage->text('public.home.properties_title') }}">
        @foreach ($featuredProperties as $property)
            <div data-reveal class="w-[85%] shrink-0 snap-start sm:w-[calc(50%-.75rem)] lg:w-[calc(33.333%-1rem)]" style="--reveal-delay: {{ min($loop->index, 3) * 120 }}ms">
                @include('properties._card', ['property' => $property])
            </div>
        @endforeach
    </div>
</section>
