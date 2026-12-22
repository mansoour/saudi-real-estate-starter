@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $localeDirection ?? 'ltr' }}">
    <head>
        @include('partials.head', ['title' => $title ? $title.' · '.__('admin.title') : __('admin.title')])
        <meta name="robots" content="noindex">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-white font-sans text-gray-900 antialiased">
        <x-logo-preloader />
        <x-skip-link />
        {{-- While the next page or an AI task loads: a bar along the top, then a badge (resources/js/page-loader.ts). --}}
        <div class="hidden" data-page-loader data-test="page-loader">
            <div class="fixed inset-x-0 top-0 z-[100] h-1 overflow-hidden bg-brand-100" aria-hidden="true"><div class="studio-progress h-full w-1/3 rounded-full bg-brand-600"></div></div>
            <p role="status" class="fixed start-1/2 top-3 z-[100] hidden -translate-x-1/2 items-center gap-2 rounded-full bg-brand-800 px-3 py-1.5 text-xs font-semibold text-white shadow-lg rtl:translate-x-1/2 [&:not(.hidden)]:inline-flex" data-page-loader-badge>@svg('lucide-loader-circle', 'h-4 w-4 animate-spin', ['aria-hidden' => 'true']){{ __('ui.loading') }}</p>
        </div>
        <x-maintenance-banner />
        <x-locale-suggestion />
        <div class="flex min-h-screen flex-col md:flex-row">
            <x-admin.sidebar />

            <div class="admin-canvas min-w-0 flex-1">
                <header class="sticky top-0 z-20 flex items-center justify-between gap-4 border-b border-gray-200 bg-white/90 px-4 py-3 backdrop-blur sm:px-6">
                    <h1 class="flex items-center gap-2.5 font-display text-lg font-bold text-gray-900"><span class="h-6 w-1.5 rounded-full bg-accent" aria-hidden="true"></span>{{ $title }}</h1>
                    <div class="flex items-center gap-4 text-sm">
                        {{-- Back to the website's home page, in a new tab so administration stays open. --}}
                        <a href="{{ route('home') }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-full bg-brand-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-900" data-test="admin-to-site">
                            @svg('lucide-house', 'h-4 w-4', ['aria-hidden' => 'true'])<span class="hidden sm:inline">{{ __('admin.nav.back_to_site') }}</span>
                        </a>
                        <x-notification-bell />
                <x-theme-switcher />
                        <x-locale-switcher />
                        <span class="hidden items-center gap-2 rounded-full bg-brand-50 py-1 pe-3 ps-1 font-medium text-brand-800 sm:inline-flex">@if ($photo = auth()->user()->avatarUrl())<img src="{{ $photo }}" alt="" class="h-6 w-6 rounded-full object-cover">@else<span class="flex h-6 w-6 items-center justify-center rounded-full bg-brand-800 text-xs font-bold text-accent" aria-hidden="true">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>@endif{{ auth()->user()->name }}</span>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="text-gray-600 underline hover:text-gray-900">{{ __('auth.logout') }}</button>
                        </form>
                    </div>
                </header>

                <main id="main" tabindex="-1" class="px-4 py-6 focus:outline-none sm:px-6">
                    <x-form-failure />
                    {{ $slot }}
                </main>
            </div>
        </div>
    </body>
</html>
