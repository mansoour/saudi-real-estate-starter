{{-- Projects (land plans, compounds), two wide cards a row that scroll with the arrows, above the featured properties (Admin > Homepage > Projects). --}}
<section class="relative mx-auto max-w-7xl px-4 pt-16 sm:px-6 lg:px-8" aria-labelledby="home-projects-title" data-test="home-projects"
         x-data="{ move(step) { const track = this.$refs.track; const dir = getComputedStyle(track).direction === 'rtl' ? -1 : 1; track.scrollBy({ left: step * dir * track.clientWidth * .9, behavior: 'smooth' }); } }">
    <div data-reveal class="flex flex-wrap items-end justify-between gap-6">
        <div class="max-w-2xl">
            <p class="home-pill">{{ $homepage->text('public.home.projects_kicker') }}</p>
            <h2 id="home-projects-title" class="mt-5 font-display text-4xl font-black text-gray-900 sm:text-5xl">{{ $homepage->text('public.home.projects_title') }}</h2>
            <p class="mt-3 text-gray-600">{{ $homepage->text('public.home.projects_intro') }}</p>
        </div>
        <div class="flex w-full items-center gap-3 sm:w-auto">
            <a href="{{ route('projects.index') }}" class="me-auto sm:me-2 text-sm font-medium text-brand-800 underline-offset-4 hover:underline">{{ $homepage->text('public.home.projects_all') }}</a>
            {{-- Arrows when there is more to scroll to: more than one card on phones, more than two on wider screens. --}}
            @if ($homeProjects->count() > 1)
                @foreach ([[-1, 'previous', 'left'], [1, 'next', 'right']] as [$step, $label, $icon])
                    <button type="button" class="home-arrow {{ $homeProjects->count() > 2 ? '' : 'sm:hidden' }}" @click="move({{ $step }})" aria-label="{{ __('public.home.'.$label) }}">@svg('lucide-chevron-'.$icon, 'h-5 w-5 rtl:rotate-180', ['aria-hidden' => 'true'])</button>
                @endforeach
            @endif
        </div>
    </div>
    <div x-ref="track" class="home-track mt-10 flex snap-x snap-mandatory gap-6 overflow-x-auto pb-4" tabindex="0" aria-label="{{ $homepage->text('public.home.projects_title') }}">
        @foreach ($homeProjects as $project)
            <div data-reveal class="w-[85%] shrink-0 snap-start sm:w-[calc(50%-.75rem)]" style="--reveal-delay: {{ min($loop->index, 1) * 120 }}ms">
                @include('projects._card', ['project' => $project, 'heading' => 'h3', 'wide' => true, 'imageWidth' => 800])
            </div>
        @endforeach
    </div>
</section>
