{{-- About: a picture (Admin → Home page → About) in a rounded frame, the introduction with a link to About us, and three promises. --}}
@php
    $aboutImage = $homepage->image('about');
    $brand = app(\App\Branding\Branding::class)->name();
@endphp
<section class="relative mx-auto max-w-7xl px-4 py-20 sm:px-6 lg:px-8" aria-labelledby="home-about-title" data-test="home-about">
    <div class="grid items-center gap-12 lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1.1fr)_minmax(0,.85fr)] lg:gap-10">
        <div data-reveal class="home-about-frame">
            @if ($aboutImage)
                <img src="{{ $aboutImage['url'] }}" alt="{{ $homepage->text('public.home.about_title') }}" width="{{ $aboutImage['width'] }}" height="{{ $aboutImage['height'] }}" loading="lazy" decoding="async" class="h-full w-full object-cover" data-test="home-about-image">
            @else
                <div class="flex h-full w-full items-center justify-center bg-gradient-to-br from-brand-800 via-brand-700 to-brand-500 text-white/90" aria-hidden="true">
                    <img src="{{ asset('images/logo-mark.svg') }}" alt="" width="64" height="64" class="h-28 w-28 brightness-0 invert opacity-80">
                </div>
            @endif
        </div>
        <div data-reveal style="--reveal-delay: 80ms">
            <p class="home-pill">{{ $homepage->text('public.home.about_kicker', ['brand' => $brand]) }}</p>
            <h2 id="home-about-title" class="mt-5 font-display text-4xl font-medium leading-tight text-gray-900 sm:text-5xl">{{ $homepage->text('public.home.about_title') }}</h2>
            <p class="mt-5 max-w-lg leading-relaxed text-gray-600">{{ $homepage->text('public.home.about_body') }}</p>
            @if (app(\App\Support\SitePages::class)->url('about'))
                <a href="{{ route('about') }}" class="home-btn mt-8">{{ $homepage->text('public.home.about_cta') }} @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</a>
            @endif
        </div>
        <ul data-reveal style="--reveal-delay: 160ms" class="space-y-7 lg:border-s lg:border-gray-300 lg:ps-10" data-test="home-about-promises">
            @foreach (['trusted' => 'house', 'secure' => 'shield-check', 'support' => 'headset'] as $promise => $icon)
                <li class="flex items-center gap-4">
                    <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-sage text-brand-800" aria-hidden="true">@svg('lucide-'.$icon, 'h-6 w-6')</span>
                    <span>
                        <span class="block font-semibold text-gray-900">{{ $homepage->text('public.home.about_promises.'.$promise.'.title') }}</span>
                        <span class="mt-0.5 block text-sm text-gray-600">{{ $homepage->text('public.home.about_promises.'.$promise.'.body') }}</span>
                    </span>
                </li>
            @endforeach
        </ul>
    </div>
</section>
