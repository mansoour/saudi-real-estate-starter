<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $localeDirection ?? 'ltr' }}">
    <head>
        @include('partials.head', ['title' => $title ?? null])
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <x-logo-preloader />
        <x-skip-link />
        <x-maintenance-banner />
        <x-locale-suggestion />
        @php($accountPage = auth()->check() && request()->routeIs('profile.edit', 'account.security', 'account.privacy', 'billing.*', 'usage.*', 'notifications.settings', 'member-profile.edit', 'partners.dashboard'))
        <div @class(['min-h-screen bg-gray-100', 'account-canvas' => $accountPage])>
            <x-site-notices position="above" />
            @include('layouts.navigation')
            <x-site-notices position="below" />
            @auth
                @if ($accountPage)
                    <x-account-nav />
                @endif
            @endauth

            @isset($header)
                <header @class(['bg-white shadow' => ! $accountPage, 'border-b border-gray-200/70 bg-white/80 backdrop-blur' => $accountPage])>
                    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <main id="main" tabindex="-1" class="page-fade focus:outline-none">
                <x-form-failure class="mx-4 mt-4 sm:mx-auto sm:max-w-3xl" />
                {{ $slot }}
            </main>
        </div>
        <footer class="site-footer text-sm">
            @include('partials.footer-legal')
        </footer>
        <x-tracking />
        <x-cookie-notice />
        <x-activity-cards />
        <x-whatsapp-button />
    </body>
</html>
