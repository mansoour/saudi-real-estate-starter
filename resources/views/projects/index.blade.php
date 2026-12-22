{{-- Projects: each one as a card with its cover, type, place and how many plots are available, reserved and sold. --}}
@php
    $brand = app(\App\Branding\Branding::class)->name();
    app(\App\Support\PageMeta::class)->describe(__('projects.meta_description', ['brand' => $brand]));
@endphp
<x-layouts.public :title="__('projects.title')">
    <div class="public-canvas">
        <div class="mx-auto max-w-7xl space-y-10 px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
            <x-public-page-heading :title="__('projects.title')" :intro="__('projects.intro')" icon="map" page="projects" />

            @if ($projects->isEmpty())
                <p class="rounded-3xl border border-dashed border-gray-300 bg-white/60 p-10 text-center text-gray-600" data-test="projects-empty">{{ __('projects.empty') }}</p>
            @else
                <ul class="grid gap-6 md:grid-cols-2 lg:grid-cols-3" data-test="projects">
                    @foreach ($projects as $project)
                        <li data-reveal="zoom" class="min-w-0" style="--reveal-delay: {{ ($loop->index % 3) * 110 }}ms">
                            @include('projects._card', ['project' => $project])
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</x-layouts.public>
