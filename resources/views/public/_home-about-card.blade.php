{{-- About, card layout (the default): a picture (Admin → Home page → About) in a rounded frame, the introduction with a link to About us, and beside it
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
    {{-- One wide card: the picture with a short line written on it, beside the introduction and a row of figures. --}}
    <div data-reveal="zoom" class="home-about-card grid overflow-hidden rounded-[2rem] border border-gray-200/80 bg-white lg:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)] dark:bg-surface">
        <div class="relative min-h-[18rem] lg:min-h-full" data-reveal-wipe>
            <img src="{{ $aboutImage['url'] }}" alt="{{ $homepage->text('public.home.about_title') }}" width="{{ $aboutImage['width'] }}" height="{{ $aboutImage['height'] }}" loading="lazy" decoding="async" class="absolute inset-0 h-full w-full object-cover" data-test="home-about-image">
            <div class="absolute inset-0 bg-gradient-to-br from-brand-900/55 via-brand-900/10 to-transparent rtl:bg-gradient-to-bl" aria-hidden="true"></div>
            <p class="home-about-tagline absolute start-6 top-6 max-w-[13rem] sm:start-8 sm:top-8" aria-hidden="true">{{ $homepage->text('public.home.about_tagline') }}</p>
        </div>
        <div data-reveal="end" style="--reveal-delay: 250ms" class="flex flex-col justify-center p-7 text-center sm:p-10 lg:p-12 lg:text-start">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-accent">{{ $homepage->text('public.home.about_kicker', ['brand' => $brand]) }}</p>
            <h2 id="home-about-title" class="mt-3 font-display text-3xl font-black leading-tight text-gray-900 sm:text-4xl">{{ $homepage->text('public.home.about_title') }}</h2>
            <p class="mx-auto mt-4 max-w-xl leading-relaxed text-gray-600 lg:mx-0">{{ $homepage->text('public.home.about_body') }}</p>
            @if (app(\App\Support\SitePages::class)->url('about'))
                <a href="{{ route('about') }}" class="mx-auto mt-5 inline-flex w-fit items-center gap-2 text-sm font-semibold lg:mx-0 text-brand-700 underline-offset-4 hover:underline">{{ $homepage->text('public.home.about_cta') }} @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</a>
            @endif
            @if ($hasFigures)
                <h3 id="home-figures-title" class="sr-only">{{ $homepage->text('public.home.about_figures') }}</h3>
                <ul class="mt-8 grid grid-cols-2 gap-y-6 border-t border-gray-100 pt-7 sm:grid-cols-4" aria-labelledby="home-figures-title" data-test="home-stats">
                    @foreach ($metrics as $stat)
                        @php
                            $shown = $homepage->statValue($stat, (int) ($stats[$stat] ?? 0));
                        @endphp
                        <li data-reveal class="home-about-stat" style="--reveal-delay: {{ 400 + $loop->index * 110 }}ms" data-test="home-stat-{{ $stat }}">
                            <span class="block font-display text-3xl font-black leading-none text-brand-800 lining-nums tabular-nums"><span class="sr-only">{{ $number($shown) }}</span><span aria-hidden="true" @if ($animate) data-count="{{ $shown }}" @endif>{{ $number($shown) }}</span>+</span>
                            <span class="mt-2 block text-sm text-gray-600">{{ $homepage->text("public.home.stats.{$stat}") }}</span>
                        </li>
                    @endforeach
                    @if ($falLicence)
                        <li data-reveal class="home-about-stat" style="--reveal-delay: {{ 400 + count($metrics) * 110 }}ms" data-test="home-stat-fal">
                            <span class="block font-display text-lg font-black leading-[1.9rem] text-brand-800 lining-nums tabular-nums" dir="ltr">{{ $falLicence }}</span>
                            <span class="mt-2 block text-sm text-gray-600">{{ $homepage->text('public.home.about_fal') }}</span>
                        </li>
                    @endif
                </ul>
            @endif
        </div>
    </div>
</section>
