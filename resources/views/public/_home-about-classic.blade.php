{{-- About, classic layout: a picture (Admin → Home page → About) in a rounded frame, the introduction with a link to About us, and beside it
     the office's FAL licence number (Admin → Settings → Contact) and up to three figures (Admin → Home page → Statistics). --}}
@php
    $aboutImage = $homepage->image('about');
    $brand = app(\App\Branding\Branding::class)->name();
    $falLicence = app(\App\Settings\SettingsService::class)->get('contact.fal_licence');
    $statIcons = ['years' => 'award', 'deals' => 'handshake', 'properties' => 'building-2', 'cities' => 'map-pin', 'members' => 'users', 'posts' => 'newspaper'];
    $metrics = $homepage->enabled('stats')
        ? array_slice(array_values(array_diff($homepage->section('stats')['metrics'], app(\App\Support\SitePages::class)->url('blog') ? [] : ['posts'])), 0, 3)
        : [];
    $animate = $homepage->section('stats')['animate'];
    $hasFigures = $falLicence || $metrics !== [];
@endphp
<section class="relative mx-auto max-w-7xl px-4 py-20 sm:px-6 lg:px-8" aria-labelledby="home-about-title" data-test="home-about">
    <div @class(['grid items-center gap-12 lg:gap-10', 'lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1.1fr)_minmax(0,.85fr)]' => $hasFigures, 'lg:grid-cols-2' => ! $hasFigures])>
        <div data-reveal="start" class="home-about-frame">
            <img src="{{ $aboutImage['url'] }}" alt="{{ $homepage->text('public.home.about_title') }}" width="{{ $aboutImage['width'] }}" height="{{ $aboutImage['height'] }}" loading="lazy" decoding="async" class="h-full w-full object-cover" data-test="home-about-image">
        </div>
        <div data-reveal style="--reveal-delay: 80ms">
            <p class="home-pill">{{ $homepage->text('public.home.about_kicker', ['brand' => $brand]) }}</p>
            <h2 id="home-about-title" class="mt-5 font-display text-4xl font-black leading-tight text-gray-900 sm:text-5xl">{{ $homepage->text('public.home.about_title') }}</h2>
            <p class="mt-5 max-w-lg leading-relaxed text-gray-600">{{ $homepage->text('public.home.about_body') }}</p>
            @if (app(\App\Support\SitePages::class)->url('about'))
                <a href="{{ route('about') }}" class="home-btn mt-8">{{ $homepage->text('public.home.about_cta') }} @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</a>
            @endif
        </div>
        @if ($hasFigures)
            <div data-reveal="end" style="--reveal-delay: 200ms" class="lg:border-s lg:border-gray-300 lg:ps-10">
                <h3 id="home-figures-title" class="sr-only">{{ $homepage->text('public.home.about_figures') }}</h3>
                <ul class="space-y-6" aria-labelledby="home-figures-title" data-test="home-stats">
                    @if ($falLicence)
                        <li class="flex items-center gap-4" data-test="home-stat-fal">
                            <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-brand-800 to-brand-600 text-accent" aria-hidden="true">@svg('lucide-badge-check', 'h-6 w-6')</span>
                            <span>
                                <span class="block font-display text-2xl font-semibold leading-none text-gray-900 lining-nums tabular-nums" dir="ltr">{{ $falLicence }}</span>
                                <span class="mt-1 block text-sm text-gray-600">{{ $homepage->text('public.home.about_fal') }}</span>
                            </span>
                        </li>
                    @endif
                    @foreach ($metrics as $stat)
                        @php
                            $shown = $homepage->statValue($stat, (int) ($stats[$stat] ?? 0));
                        @endphp
                        <li class="flex items-center gap-4" data-test="home-stat-{{ $stat }}">
                            <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-brand-800 to-brand-600 text-accent" aria-hidden="true">@svg('lucide-'.$statIcons[$stat], 'h-6 w-6')</span>
                            <span>
                                <span class="block font-display text-3xl font-semibold leading-none text-gray-900 lining-nums tabular-nums"><span class="sr-only">{{ $number($shown) }}</span><span aria-hidden="true" @if ($animate) data-count="{{ $shown }}" @endif>{{ $number($shown) }}</span></span>
                                <span class="mt-1 block text-sm text-gray-600">{{ $homepage->text("public.home.stats.{$stat}") }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</section>
