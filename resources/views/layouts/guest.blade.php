<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $localeDirection ?? 'ltr' }}">
    <head>
        {{-- Search results describe the page by its subheading (sign in, sign up). --}}
        @isset($subheading)
            @php(app(\App\Support\PageMeta::class)->describe((string) $subheading))
        @endisset
        @include('partials.head', ['title' => $title ?? null])
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="flex min-h-screen flex-col bg-gray-100 font-sans text-gray-900 antialiased">
        <x-logo-preloader />
        <x-skip-link />
        <x-locale-suggestion />

        {{-- The same site header as every other page. --}}
        <x-site-notices position="above" />
        @include('partials.site-header')
        <x-site-notices position="below" />

        @if ($authPage)
            {{-- Sign in / sign up: the form on one side, a picture with a short message on the other. --}}
            @php($background = app(\App\Branding\Branding::class)->authBackgroundUrl($authPage))
            <div class="grid flex-1 bg-white lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)]" data-test="auth-split">
                <div class="flex items-center justify-center px-4 py-10 sm:px-10">
                    <main id="main" tabindex="-1" class="page-fade w-full max-w-md focus:outline-none">
                        @isset($heading)
                            <h1 class="font-display text-3xl font-bold tracking-tight text-gray-900">{{ $heading }}</h1>
                        @endisset
                        @isset($subheading)
                            <p class="mt-2 text-sm leading-relaxed text-gray-600">{{ $subheading }}</p>
                        @endisset
                        <div class="mt-7"><x-form-failure />
                            {{-- Sent from a plan's checkout: sign in or sign up, then back to pay. --}}
                            @if (session('checkout_notice'))
                                <p class="mb-4 flex gap-2 rounded-xl bg-brand-50 px-3 py-2 text-sm text-brand-900" role="status" data-test="checkout-notice">@svg('lucide-shopping-bag', 'mt-0.5 h-4 w-4 shrink-0', ['aria-hidden' => 'true']) {{ __('billing.checkout.notice', ['plan' => session('checkout_notice')]) }}</p>
                            @endif
                            {{ $slot }}</div>
                    </main>
                </div>

                <aside class="relative hidden bg-primary lg:flex lg:flex-col lg:justify-end" aria-hidden="true" data-test="auth-aside">
                    <div class="absolute inset-0 overflow-hidden">
                        @if ($background)
                            <img src="{{ $background }}" alt="{{ app(\App\Branding\Branding::class)->name() }}" class="h-full w-full object-cover" decoding="async">
                        @else
                            <div class="absolute -end-24 -top-24 h-96 w-96 rounded-full bg-accent/25 blur-3xl"></div>
                            <div class="absolute -bottom-32 -start-16 h-96 w-96 rounded-full bg-white/10 blur-3xl"></div>
                        @endif
                    </div>
                    {{-- Sticks to the bottom of the screen, so the whole message shows without scrolling. --}}
                    <div class="sticky bottom-0 bg-gradient-to-t from-black/75 via-black/45 to-transparent p-10 pt-32 text-white xl:p-14 xl:pt-40">
                        <p class="max-w-md font-display text-3xl font-bold leading-tight">{{ __("auth.aside.{$authPage}.title") }}</p>
                        <p class="mt-3 max-w-md text-sm leading-relaxed text-white/85">{{ __("auth.aside.{$authPage}.text") }}</p>
                        <ul class="mt-6 flex max-w-lg flex-wrap gap-2 text-xs font-semibold">
                            @foreach (__("auth.aside.{$authPage}.points") as $point)
                                <li class="flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1.5 ring-1 ring-white/25 backdrop-blur">
                                    @svg('lucide-check', 'h-3.5 w-3.5 text-accent', ['aria-hidden' => 'true']){{ $point }}
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </aside>
            </div>
        @else
            <div class="flex flex-1 flex-col items-center px-4 py-10 sm:justify-center">
                <main id="main" tabindex="-1" class="page-fade w-full overflow-hidden bg-white px-6 py-4 shadow-md focus:outline-none sm:max-w-md sm:rounded-lg">
                    @isset($heading)
                        <h1 class="mb-4 font-display text-xl font-semibold text-gray-900">{{ $heading }}</h1>
                    @endisset

                    {{ $slot }}
                </main>
            </div>
        @endif
        <x-cookie-notice />
    </body>
</html>
