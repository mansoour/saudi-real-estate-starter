@php
    $footerService = app(\App\Branding\Footer::class);
    $footer = $footerService->all();
    $storeBadges = [
        // Black, to sit with the App Store and Google Play badges: Google's own badge artwork (its text in white) on a black card.
        'chrome' => ['file' => 'chrome-web-store-badge-black.webp', 'width' => 336, 'height' => 103],
        'apple' => ['file' => 'app-store-badge.svg', 'width' => 120, 'height' => 40],
        'android' => ['file' => 'google-play-badge.webp', 'width' => 336, 'height' => 130],
    ];
@endphp
<footer class="site-footer border-t border-gray-200 text-sm" data-test="site-footer">
    <div class="footer-upper mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8 lg:py-16">
        <div class="grid items-start gap-10 lg:grid-cols-12">
            <div class="space-y-5 lg:col-span-3">
                @if ($footer['show_logo'])<x-brand-mark size="h-12" class="max-w-full" data-test="footer-logo" />@endif
                @if ($description = $footerService->localized($footer['description']))<p class="whitespace-pre-line leading-relaxed text-gray-600">{{ $description }}</p>@endif
                @if ($footer['socials'])
                    <ul class="footer-socials" aria-label="{{ __('ui.footer.socials') }}">
                        @foreach ($footer['socials'] as $social)
                            <li><a href="{{ $social['url'] }}" class="footer-social-link" aria-label="{{ $social['label'] }}" target="_blank" rel="noopener noreferrer">
                                @svg('lucide-'.$social['icon'], 'h-3 w-3', ['aria-hidden' => 'true'])
                            </a></li>
                        @endforeach
                    </ul>
                @endif
            </div>
            <nav aria-label="{{ __('ui.footer.label') }}" class="grid grid-cols-2 gap-8 sm:grid-cols-3 lg:col-span-6 max-sm:[&>div:nth-child(3)]:col-span-2">
                @foreach ($footerNav as $heading => $links)
                    <div>
                        {{-- Menu items in Title Case (English; Arabic is left as written). --}}
                        <h2 class="font-bold text-gray-900">{{ \App\Support\TitleCase::english(__($heading)) }}</h2>
                        <ul class="mt-5 space-y-3 text-gray-900">
                            @foreach ($links as [$route, $label])
                                <li><a href="{{ route($route) }}" class="hover:underline" @if (request()->routeIs($route)) aria-current="page" @endif>{{ \App\Support\TitleCase::english(__($label)) }}</a></li>
                            @endforeach
                            @foreach ($footerPages->get(\Illuminate\Support\Str::afterLast($heading, '.')) ?? [] as $footerPage)
                                <li><a href="{{ $footerPage->url() }}" class="hover:underline" data-test="footer-page">{{ \App\Support\TitleCase::english($footerPage->localized('title')) }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </nav>
            <div class="flex flex-wrap gap-1 lg:col-span-3 lg:flex-col lg:items-end">
                @foreach (\App\Branding\Footer::STORES as $key => $icon)
                    @if ($footer['stores'][$key]['enabled'])
                        <a href="{{ $footer['stores'][$key]['url'] }}" class="footer-store-link" data-test="footer-store-{{ $key }}" target="_blank" rel="noopener noreferrer">
                            <img src="{{ asset($storeBadges[$key]['file']) }}" alt="{{ __('ui.footer.get_app').' '.__('ui.footer.stores.'.$key) }}" width="{{ $storeBadges[$key]['width'] }}" height="{{ $storeBadges[$key]['height'] }}" loading="lazy" decoding="async">
                        </a>
                    @endif
                @endforeach
            </div>
        </div>
    </div>
    @include('partials.footer-legal')
</footer>
