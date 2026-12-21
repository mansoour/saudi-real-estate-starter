{{-- The figures (Admin → Home page → Statistics), on a dark green band, counting up as they come into view. --}}
@php
    $icons = ['years' => 'award', 'deals' => 'handshake', 'properties' => 'building-2', 'cities' => 'map-pin', 'members' => 'users', 'posts' => 'newspaper'];
    $metrics = array_values(array_diff($homepage->section('stats')['metrics'], app(\App\Support\SitePages::class)->url('blog') ? [] : ['posts']));
    $animate = $homepage->section('stats')['animate'];
@endphp
@if ($metrics !== [])
<section aria-labelledby="stats-title" class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8" data-test="home-stats">
    <h2 id="stats-title" class="sr-only">{{ $homepage->text('public.home.stats.title') }}</h2>
    <ul data-reveal @class(['home-stats grid grid-cols-2 overflow-hidden rounded-[2rem]', 'lg:grid-cols-4' => count($metrics) >= 4, 'lg:grid-cols-3' => count($metrics) === 3])>
        @foreach ($metrics as $stat)
            @php($shown = $homepage->statValue($stat, (int) ($stats[$stat] ?? 0)))
            <li class="home-stat flex flex-col items-center gap-3 px-4 py-9 text-center sm:flex-row sm:justify-center sm:text-start" data-test="home-stat-{{ $stat }}">
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-white/10 text-accent ring-1 ring-white/15" aria-hidden="true">@svg('lucide-'.$icons[$stat], 'h-5 w-5')</span>
                <span>
                    <span class="block font-display text-4xl font-medium leading-none text-white tabular-nums sm:text-5xl"><span class="sr-only">{{ $number($shown) }}</span><span aria-hidden="true" @if ($animate) data-count="{{ $shown }}" @endif>{{ $number($shown) }}</span></span>
                    <span class="mt-2 block text-sm text-white/75">{{ $homepage->text("public.home.stats.{$stat}") }}</span>
                </span>
            </li>
        @endforeach
    </ul>
</section>
@endif
