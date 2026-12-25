<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $bootstrap['locale']) }}" dir="{{ $bootstrap['direction'] }}">
    <head>
        {{-- The app's public pages tell search engines what they are (App\Support\AppPageSeo). --}}
        @if ($seo)
            @php(app(\App\Support\PageMeta::class)->describe($seo['description']))
            @push('head')
                @foreach ($seo['json_ld'] as $structured)
                    <script type="application/ld+json">{!! json_encode($structured, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
                @endforeach
            @endpush
        @else
            {{-- Every other app page is the same empty shell to a search engine (and most are for members). --}}
            @push('head')<meta name="robots" content="noindex, follow">@endpush
        @endif
        @include('partials.head', ['title' => $seo['title'] ?? null])
        {{-- Vue owns this page; Alpine (resources/js/app.js) is intentionally not loaded here. --}}
        @vite(['resources/css/app.css', 'resources/app/src/main.ts'])
    </head>
    <body class="bg-white font-sans text-gray-900 antialiased">
        {{-- The app draws its own header, so every site notice sits above it. --}}
        <x-site-notices position="above" />
        <x-site-notices position="below" />
        <div id="app" data-bootstrap="{{ json_encode($bootstrap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}">
            {{-- The page as plain HTML for search engines and AI assistants; the app replaces it as it starts (under the loading logo). --}}
            @if ($heading = $seo['heading'] ?? null)
                <main class="mx-auto max-w-3xl px-4 py-16 text-center">
                    <h1 class="font-display text-3xl font-bold text-gray-900">{{ $heading['title'] }}</h1>
                    <p class="mt-4 text-gray-600">{{ $heading['intro'] }}</p>
                </main>
            @endif
        </div>
        {{-- The animated logo over the page until the app has started; it then fades away (resources/app/src/main.ts).
             Announced once as "Loading", never per animation cycle. --}}
        <div class="preloader" role="status" aria-live="polite" data-preloader data-test="preloader">
            <span class="logo-loader"><img src="{{ asset('images/logo-loader.svg') }}?v={{ @filemtime(public_path('images/logo-loader.svg')) }}" alt="{{ app(\App\Branding\Branding::class)->name() }}" class="logo-loader-svg" width="210" height="82"></span>
            <span class="sr-only">{{ __('ui.loading') }}</span>
        </div>
        <noscript><p class="p-6 text-center">{{ __('ui.noscript') }}</p></noscript>
        @php($footerService = app(\App\Branding\Footer::class))
        @if ($footerService->sealShownOn('dashboard', auth()->check()))
            @php($footer = $footerService->all())
            @include('partials.seal-colors')
            <div class="sbc-verify-seal" data-token="{{ $footer['seal_token'] }}" data-position="bottom-{{ $bootstrap['direction'] === 'rtl' ? 'left' : 'right' }}" @if ($footerService->sealOnPhone('dashboard', false) === 'off') data-seal-hide-mobile @endif @if (! $footer['seal_desktop']) data-seal-hide-desktop @endif data-test="footer-sbc-seal"></div>
            <script src="https://eauthenticate.saudibusiness.gov.sa/EAuthSealApi/seal.js" async></script>
        @endif
        <x-cookie-notice />
        <x-activity-cards />
        <x-whatsapp-button />
    </body>
</html>
