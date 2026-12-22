@props(['title' => null])

@php
    // [route name, label key]; pages hidden under Admin → Pages are left out.
    $sitePages = app(\App\Support\SitePages::class);
    $footerNav = [
        'ui.footer.product' => [['home', 'ui.nav.home'], ['properties.index', 'ui.nav.properties'], ['projects.index', 'ui.nav.projects'], ['cities.index', 'ui.nav.cities'], ['about', 'ui.nav.about'], ['reviews.index', 'ui.nav.reviews'], ['blog.index', 'ui.nav.blog'], ['contact', 'ui.nav.contact']],
        'ui.footer.support' => [['requests.wanted', 'ui.nav.wanted'], ['requests.listing', 'ui.nav.listing'], ['requests.valuation', 'ui.nav.valuation'], ['newsletter.show', 'ui.nav.newsletter'], ['help', 'ui.nav.help']],
        // Shown in the footer's bottom row.
        'ui.footer.legal' => [['privacy', 'ui.nav.privacy'], ['terms', 'ui.nav.terms'], ['refunds', 'ui.nav.refunds'], ['cookies', 'ui.nav.cookies']],
    ];
    $footerNav = array_map(fn (array $links) => array_values(array_filter($links, fn (array $link) => ! $sitePages->routeIsHidden($link[0]))), $footerNav);
    $navLink = 'text-sm font-medium text-gray-700 hover:text-gray-900';
    // Published pages edited in administration, in their footer column (not custom versions
    // of the site's own pages, which are already linked).
    $footerPages = \App\Models\Page::query()->published()->whereNotNull('footer_group')
        ->whereNotIn('slug', array_keys(\App\Support\SitePages::PAGES))->orderBy('sort_order')->orderBy('id')->get()->groupBy('footer_group');
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $localeDirection ?? 'ltr' }}">
    <head>
        @include('partials.head', ['title' => $title])
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="flex min-h-screen flex-col bg-cream font-sans text-gray-900 antialiased">
        <x-logo-preloader show-for />
        @guest
            <x-auth-overlay />
        @endguest
        <x-skip-link />
        <x-maintenance-banner />
        <x-locale-suggestion />

        <x-site-notices position="above" />
        @include('partials.site-header')
        <x-site-notices position="below" />

        <main id="main" data-scroll-page tabindex="-1" class="page-fade flex-1 focus:outline-none">
            <x-form-failure class="mx-4 mt-4 sm:mx-auto sm:max-w-3xl" />
            @if (session('feature_unavailable'))
                <p role="alert" class="mx-auto mt-4 max-w-3xl rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-900" data-test="feature-unavailable">{{ __('errors.feature_unavailable') }}</p>
            @endif
            {{ $slot }}
        </main>

        @include('partials.site-footer')
        <x-tracking />
        <x-cookie-notice />
        <x-activity-cards />
        <x-whatsapp-button />
    </body>
</html>
