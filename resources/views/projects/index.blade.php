{{-- Projects: each one as a card with its cover, type, place and how many plots are available, reserved and sold. --}}
@php
    $number = fn ($value) => \Illuminate\Support\Number::format((float) $value, locale: 'en');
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
                        @php($counts = $project->counts())
                        <li data-reveal="zoom" style="--reveal-delay: {{ ($loop->index % 3) * 110 }}ms">
                            <a href="{{ $project->url() }}" class="project-card group" data-test="project-card">
                                <div class="relative aspect-[4/3] overflow-hidden rounded-2xl bg-sage">
                                    @if ($cover = $project->images->first())
                                        <img src="{{ $cover->url(800) }}" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover transition duration-700 group-hover:scale-105">
                                    @else
                                        <span class="flex h-full w-full items-center justify-center text-brand-700" aria-hidden="true">@svg('lucide-map', 'h-12 w-12')</span>
                                    @endif
                                    <span class="absolute start-3 top-3 rounded-full bg-white/90 px-3 py-1 text-xs font-semibold text-brand-800">{{ __('projects.kinds.'.$project->kind) }}</span>
                                </div>
                                <div class="p-2 pt-4">
                                    <h2 class="font-display text-xl font-bold text-gray-900">{{ $project->localized('title') }}</h2>
                                    @if ($location = $project->locationLabel())
                                        <p class="mt-1 flex items-center gap-1.5 text-sm text-gray-600">@svg('lucide-map-pin', 'h-4 w-4 text-brand-600', ['aria-hidden' => 'true']){{ $location }}</p>
                                    @endif
                                    <dl class="mt-4 grid grid-cols-3 gap-2 text-center">
                                        @foreach (['available' => 'bg-emerald-50 text-emerald-800', 'reserved' => 'bg-amber-50 text-amber-800', 'sold' => 'bg-gray-100 text-gray-700'] as $status => $tone)
                                            <div class="rounded-xl px-2 py-2 {{ $tone }}">
                                                <dd class="text-lg font-bold tabular-nums">{{ $number($counts[$status]) }}</dd>
                                                <dt class="text-[11px] font-medium">{{ __('projects.statuses.'.$status) }}</dt>
                                            </div>
                                        @endforeach
                                    </dl>
                                    <span class="mt-4 inline-flex items-center gap-1.5 text-sm font-semibold text-brand-700">{{ __('projects.view') }} @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</span>
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</x-layouts.public>
