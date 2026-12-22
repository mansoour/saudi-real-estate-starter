{{--
    A project card in the property card's format: the cover with the type cut into its corner, the
    name, the place, the counts under a line, then the smallest available area and the way in.
    Used on /projects and on the home page. $heading: the title's tag (default h2); $wide: a wider
    picture for two cards a row; $imageWidth: the cover's width to load (480 or 800).
--}}
@php
    $number = fn ($value) => \Illuminate\Support\Number::format((float) $value, locale: 'en');
    $counts = $project->counts();
    $smallest = $project->smallestAvailableArea();
@endphp
<article class="prop-card group h-full {{ $wide ?? false ? 'prop-card-wide' : '' }}" data-test="project-card">
    <div class="prop-card-media">
        @if ($cover = $project->images->first())
            <img src="{{ $cover->url($imageWidth ?? 480) }}" alt="{{ $project->localized('title') }}" loading="lazy" decoding="async" class="h-full w-full object-cover transition duration-500 group-hover:scale-[1.04]">
        @else
            <span class="flex h-full w-full items-center justify-center text-brand-300" aria-hidden="true">@svg('lucide-map', 'h-12 w-12')</span>
        @endif
        <span class="prop-card-tab text-brand-700">{{ __('projects.kinds.'.$project->kind) }}</span>
    </div>
    <div class="flex flex-1 flex-col px-2 pb-1 pt-4">
        <{{ $heading ?? 'h2' }} class="font-display text-lg font-black leading-snug text-gray-900"><a href="{{ $project->url() }}" class="after:absolute after:inset-0 after:content-['']">{{ $project->localized('title') }}</a></{{ $heading ?? 'h2' }}>
        @if ($location = $project->locationLabel())
            <p class="mt-1.5 flex items-center gap-1.5 text-sm text-gray-500">@svg('lucide-map-pin', 'h-4 w-4 shrink-0', ['aria-hidden' => 'true']) {{ $location }}</p>
        @endif
        <ul class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-gray-100 pt-4 text-sm text-gray-600">
            @foreach (['available' => ['circle-check', 'text-emerald-600'], 'reserved' => ['clock', 'text-amber-600'], 'sold' => ['circle-x', 'text-gray-500']] as $status => [$icon, $tone])
                <li class="flex items-center gap-1.5">@svg('lucide-'.$icon, 'h-4 w-4 '.$tone, ['aria-hidden' => 'true']) {{ $number($counts[$status]) }} {{ __('projects.statuses.'.$status) }}</li>
            @endforeach
        </ul>
        <p class="mt-auto pe-36 pt-5 font-display text-gray-900">
            <span class="block whitespace-nowrap text-lg font-black">{{ $smallest !== null ? __('projects.area', ['area' => $number($smallest)]) : '—' }}</span>
            <span class="block text-xs font-semibold text-gray-500">{{ __('projects.smallest') }}</span>
        </p>
    </div>
    <span class="prop-card-notch"><a href="{{ $project->url() }}" class="prop-card-cta" tabindex="-1" aria-hidden="true" data-test="card-view">{{ __('properties.card.view') }}</a></span>
</article>
