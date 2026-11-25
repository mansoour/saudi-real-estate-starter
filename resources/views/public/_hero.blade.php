{{--
    The animated homepage hero (Admin → Styling → Homepage hero). One fixed background and
    two shared buttons; each enabled scene has its own text and foreground pictures. Scene 1
    is drawn active by the server, and its entrance runs from CSS alone; resources/js/hero.ts
    adds rotation only when more than one scene is enabled.
--}}
@php
    $colors = $hero['colors'];
    $multiple = count($hero['scenes']) > 1;
    // A figure's width is its share of the stage: the column on phones (at most 30rem; 34rem on
    // tablets), at most 44rem beside the text. Phones then download the size they show.
    $figureSizes = fn (float $w): string => sprintf('(max-width: 639px) calc(min(100vw - 2rem, 30rem) * %1$s), (max-width: 1023px) calc(min(100vw - 2rem, 34rem) * %1$s), calc(44rem * %1$s)', round(max(10, $w) / 100, 3));
    $style = collect($colors)->except('overlay')->map(fn ($value, $name) => '--hero-'.str_replace('_', '-', $name).': '.$value)->values()
        ->push('--hero-bg-x: '.$hero['position']['desktop'][0].'%', '--hero-bg-y: '.$hero['position']['desktop'][1].'%')
        ->push('--hero-bg-mx: '.$hero['position']['mobile'][0].'%', '--hero-bg-my: '.$hero['position']['mobile'][1].'%')
        ->implode('; ');
@endphp
{{-- The background is the largest thing on a phone's first screen: fetched as soon as the page head arrives. --}}
@if ($hero['background'])
    @push('head')
        <link rel="preload" as="image" href="{{ $hero['background']['url'] }}" @if ($hero['background']['srcset']) imagesrcset="{{ $hero['background']['srcset'] }}" imagesizes="100vw" @endif fetchpriority="high">
    @endpush
@endif
<section @class(['hero', 'hero--animated' => $hero['animations']]) style="{{ $style }}" aria-labelledby="hero-title-0" data-hero data-logo-hero data-floating-after
         data-autoplay="{{ $hero['autoplay'] && $multiple ? '1' : '0' }}" data-duration="{{ $hero['duration'] * 1000 }}" data-test="hero">
    <div class="hero-bg" aria-hidden="true">
        @if ($hero['background'])
            <img src="{{ $hero['background']['url'] }}" @if ($hero['background']['srcset']) srcset="{{ $hero['background']['srcset'] }}" sizes="100vw" @endif
                 width="{{ $hero['background']['width'] }}" height="{{ $hero['background']['height'] }}" alt="{{ $hero['scenes'][0]['title'] ?? app(\App\Branding\Branding::class)->name() }}" fetchpriority="high" decoding="async" data-test="hero-background">
        @endif
        @if ($hero['overlay']['opacity'] > 0)
            <div class="hero-overlay" style="background-color: {{ $hero['overlay']['color'] }}; opacity: {{ $hero['overlay']['opacity'] }}"></div>
        @endif
    </div>

    <div class="hero-inner">
        <div class="hero-copy-column">
            @include('public._hero-logo')
            {{-- Every scene's text shares one grid cell, so the area keeps the tallest scene's height. --}}
            <div class="hero-copies" aria-live="off" data-hero-live>
                @foreach ($hero['scenes'] as $index => $scene)
                    <div @class(['hero-copy', 'is-active' => $index === 0]) data-hero-scene="{{ $index }}" @if ($index > 0) aria-hidden="true" @endif data-test="hero-scene">
                        @if ($index === 0)
                            <h1 id="hero-title-0" class="hero-title">{{ $scene['title'] }}</h1>
                        @else
                            <h2 id="hero-title-{{ $index }}" class="hero-title">{{ $scene['title'] }}</h2>
                        @endif
                        @if (filled($scene['description']))
                            <p class="hero-description">{{ $scene['description'] }}</p>
                        @endif
                    </div>
                @endforeach
            </div>

            @if ($hero['buttons'] !== [])
                <div class="hero-actions">
                    @foreach ($hero['buttons'] as $button)
                        @if ($button['video'] ?? null)
                            <button type="button" class="hero-button hero-button--{{ $button['style'] }}" data-hero-video="{{ $button['video'] }}" data-test="hero-video-button">
                                {{-- Before the label: on its right in Arabic, on its left in English. --}}
                                @svg('lucide-youtube', 'h-5 w-5 shrink-0', ['aria-hidden' => 'true', 'data-test' => 'hero-youtube-icon']){{ $button['label'] }}
                            </button>
                        @else
                            <a href="{{ $button['url'] }}" class="hero-button hero-button--{{ $button['style'] }}" data-test="hero-button"
                               @if ($button['new_tab']) target="_blank" rel="noopener noreferrer" @endif>
                                {{ $button['label'] }}
                                @if ($button['style'] === 'primary')
                                    @svg('lucide-arrow-right', 'button-arrow button-arrow--right h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])
                                @endif
                            </a>
                        @endif
                    @endforeach
                    @if (collect($hero['buttons'])->contains(fn ($button) => $button['video'] ?? null))
                        {{-- The video plays over the page; closing it stops it. Privacy-enhanced YouTube. --}}
                        <dialog class="hero-video" data-hero-video-dialog aria-label="{{ __('public.home.hero_video') }}">
                            <button type="button" class="hero-video-close" data-hero-video-close aria-label="{{ __('app.nav.close') }}">@svg('lucide-x', 'h-5 w-5', ['aria-hidden' => 'true'])</button>
                            <div class="hero-video-frame"></div>
                        </dialog>
                        <script>
                            (function () {
                                var dialog = document.querySelector('[data-hero-video-dialog]');
                                var frame = dialog.querySelector('.hero-video-frame');
                                function close() { frame.innerHTML = ''; if (dialog.open) { dialog.close(); } }
                                document.querySelectorAll('[data-hero-video]').forEach(function (button) {
                                    button.addEventListener('click', function () {
                                        var iframe = document.createElement('iframe');
                                        iframe.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(button.dataset.heroVideo) + '?autoplay=1&rel=0';
                                        iframe.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
                                        iframe.allowFullscreen = true;
                                        iframe.title = button.textContent.trim();
                                        frame.replaceChildren(iframe);
                                        dialog.showModal();
                                    });
                                });
                                dialog.querySelector('[data-hero-video-close]').addEventListener('click', close);
                                dialog.addEventListener('click', function (event) { if (event.target === dialog) { close(); } });
                                dialog.addEventListener('close', function () { frame.innerHTML = ''; });
                            })();
                        </script>
                    @endif
                </div>
            @endif

            @php($showDots = $multiple && $hero['show_scene_buttons'])
            @php($showToggle = $multiple && $hero['autoplay'] && $hero['show_pause_button'])
            @if ($showDots || $showToggle)
                {{-- Under the buttons on computers; centred at the foot of the hero on phones. --}}
                <div class="hero-controls" role="group" aria-label="{{ __('public.hero.scenes_label') }}" data-test="hero-controls">
                    @foreach ($showDots ? $hero['scenes'] : [] as $index => $scene)
                        <button type="button" class="hero-dot" data-hero-select="{{ $index }}" aria-current="{{ $index === 0 ? 'true' : 'false' }}"
                                aria-label="{{ __('public.hero.show_scene', ['number' => $index + 1, 'title' => $scene['title']]) }}"></button>
                    @endforeach
                    @if ($showToggle)
                        <button type="button" class="hero-toggle" data-hero-toggle aria-label="{{ __('public.hero.pause') }}"
                                data-label-pause="{{ __('public.hero.pause') }}" data-label-play="{{ __('public.hero.play') }}">
                            <span data-hero-icon="pause">@svg('lucide-pause', 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                            <span data-hero-icon="play" hidden>@svg('lucide-play', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</span>
                        </button>
                    @endif
                </div>
            @endif
            {{-- Without the floating logo, the text moves up into its place: an empty block of the logo's size
                 at the end keeps the column's height, so the centred column starts where the logo would. --}}
            @unless ($heroLogo['enabled'])
                <div class="brand-transfer-slot hero-logo-spacer" style="--logo-width: {{ $heroLogo['width'] }}px" aria-hidden="true"></div>
            @endunless
        </div>

        {{--
            Decorative artwork: the text above says what the scene is about. Each scene has two
            layers: a 5:4 illustration area for pictures placed by their centre, and a floor layer
            whose bottom edge is the hero's lower boundary, for a figure that stands on it (and can
            sink behind the next section as the visitor scrolls; see resources/js/hero.ts).
            Wrappers, outside in: placement, scroll descent, entrance, idle float.
        --}}
        <div class="hero-stage" aria-hidden="true">
            @foreach (['center' => 'hero-stage-box', 'bottom' => 'hero-stage-floor'] as $anchor => $layer)
                <div class="{{ $layer }}">
                    @foreach ($hero['scenes'] as $index => $scene)
                        @php($descent = $scene['descent'])
                        <div @class(['hero-art', 'hero-art--floor' => $anchor === 'bottom', 'is-active' => $index === 0]) data-hero-scene="{{ $index }}" data-hero-key="{{ $scene['key'] }}"
                             data-descent-range="{{ $descent['range'] }}" data-descent-travel="{{ $descent['travel'] }}" data-descent-mobile="{{ $descent['mobile'] ? '1' : '0' }}" data-descent-blur="{{ $descent['blur'] }}">
                            @foreach ($scene['elements'] as $element)
                                @continue(($element['anchor'] ?? 'center') !== $anchor)
                                <div @class(['hero-element', 'hero-element--desktop' => ! $element['mobile']]) data-enter="{{ $element['enter'] }}" data-role="{{ $element['role'] }}" data-anchor="{{ $anchor }}"
                                     style="--x: {{ $element['x'] }}; --y: {{ $element['y'] }}; --w: {{ $element['w'] }}; --z: {{ $element['z'] }}; --delay: {{ $element['delay'] }}ms; --duration: {{ $element['duration'] }}ms; --enter-distance: {{ $element['enter_distance'] }}px; --enter-shrink: {{ $element['enter_distance'] / 100 }}; --ratio: {{ round($element['image']['width'] / max($element['image']['height'], 1), 4) }}; --float-x: {{ $element['float_x'] }}px; --float-y: {{ $element['float_y'] }}px; --float-rotate: {{ $element['float_rotate'] }}deg; --float-duration: {{ $element['float_seconds'] }}s">
                                    <div class="hero-element-scroll" @if ($anchor === 'bottom' && $descent['enabled'] && $element['descend']) data-descend @elseif (($element['scroll_drift'] ?? 0) !== 0) data-drift="{{ $element['scroll_drift'] }}" @endif>
                                        <div class="hero-element-enter">
                                            <div @class(['hero-element-float', 'is-floating' => $element['float']])>
                                                {{-- Later scenes load their pictures just before they are shown. --}}
                                                <img @if ($index === 0) src="{{ $element['image']['url'] }}" @if ($element['image']['srcset']) srcset="{{ $element['image']['srcset'] }}" @endif @else data-src="{{ $element['image']['url'] }}" @if ($element['image']['srcset']) data-srcset="{{ $element['image']['srcset'] }}" @endif @endif
                                                     @if ($element['image']['srcset']) sizes="{{ $figureSizes($element['w']) }}" @endif
                                                     width="{{ $element['image']['width'] }}" height="{{ $element['image']['height'] }}" alt="{{ $scene['title'] }}" decoding="async">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
</section>
