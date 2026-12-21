@php($branding = app(\App\Branding\Branding::class))
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="saas-password-labels" content="{{ json_encode(['show' => __('ui.password.show'), 'hide' => __('ui.password.hide')], JSON_UNESCAPED_UNICODE) }}">
<meta name="saas-file-labels" content="{{ json_encode(['choose' => __('ui.files.choose'), 'choose_many' => __('ui.files.choose_many'), 'drop' => __('ui.files.drop'), 'clear' => __('ui.files.clear'), 'unsaved' => __('ui.files.unsaved')], JSON_UNESCAPED_UNICODE) }}">

<title>{{ isset($title) && $title ? $title.' · '.$branding->name() : $branding->name() }}</title>

@php($pushedHead = $__env->yieldPushContent('head'))
{!! $pushedHead !!}
{{-- Pages that set no description are described by their heading's intro (App\Support\PageMeta). --}}
@if (! str_contains($pushedHead, 'name="description"') && ! request()->is('admin', 'admin/*') && ($pageDescription = app(\App\Support\PageMeta::class)->description()))
    <meta name="description" content="{{ $pageDescription }}">
    @unless (str_contains($pushedHead, 'og:description'))
        <meta property="og:description" content="{{ $pageDescription }}">
    @endunless
@endif
{{-- Each language of a page has its own address (?lang=), so search engines can index both. --}}
@php($localizedUrls = app(\App\Localization\LocalizedUrls::class))
@php($pageUrl = $localizedUrls->current())
@unless (str_contains($pushedHead, 'rel="canonical"') || request()->is('admin', 'admin/*'))
    <link rel="canonical" href="{{ $localizedUrls->for($pageUrl, app()->getLocale()) }}">
@endunless
@unless (str_contains($pushedHead, 'hreflang') || request()->is('admin', 'admin/*'))
    @foreach ($localizedUrls->alternates($pageUrl) as $code => $href)
        <link rel="alternate" hreflang="{{ $code }}" href="{{ $href }}">
    @endforeach
    <link rel="alternate" hreflang="x-default" href="{{ $localizedUrls->for($pageUrl, $localizedUrls->defaultLocale()) }}">
@endunless
@unless (str_contains($pushedHead, 'og:url'))
    <meta property="og:url" content="{{ $localizedUrls->for($pageUrl, app()->getLocale()) }}">
@endunless
{{-- Link previews on social media: a sharp 1200×630 picture unless the page has its own (a blog cover). --}}
@unless (str_contains($pushedHead, 'og:title'))
    <meta property="og:title" content="{{ isset($title) && $title ? $title.' · '.$branding->name() : $branding->name() }}">
@endunless
@unless (str_contains($pushedHead, 'og:site_name'))
    <meta property="og:site_name" content="{{ app(\App\Branding\SearchAppearance::class)->siteName() }}">
@endunless
<meta property="og:locale" content="{{ app()->getLocale() === 'ar' ? 'ar_SA' : 'en_US' }}">
@unless (str_contains($pushedHead, 'og:image'))
    <meta property="og:image" content="{{ app(\App\Branding\ShareImage::class)->url() }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ $branding->name() }}">
@endunless
@unless (str_contains($pushedHead, 'twitter:card'))
    <meta name="twitter:card" content="summary_large_image">
@endunless

{{-- Square icons at multiples of 48 px for search results, plus the home screen and installed app. --}}
<link rel="icon" href="{{ $branding->faviconUrl() ?? asset('favicon.ico') }}" sizes="any">
@unless ($branding->faviconUrl())<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">@endunless
<link rel="icon" type="image/png" sizes="48x48" href="{{ asset('icons/icon-48.png') }}">
<link rel="icon" type="image/png" sizes="192x192" href="{{ asset('icons/icon-192.png') }}">
<link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
<link rel="manifest" href="{{ asset('site.webmanifest') }}">
@php($stylingService = app(\App\Branding\Styling::class))
<meta name="theme-color" content="{{ $stylingService->all()['light']['primary'] }}">
<style data-saas-styling>{{ $stylingService->cssVariables() }}</style>
{{-- Arabic pages fetch their two main font files with the page, so the text does not change font, and move, once drawn. --}}
@if (app()->getLocale() === 'ar')
    @foreach ($stylingService->arabicFontFiles() as $fontFile)
        <link rel="preload" as="font" type="font/woff2" href="{{ asset($fontFile) }}" crossorigin>
    @endforeach
@endif
{{-- Font files swap in when they arrive (font-display: swap), so their stylesheets do not hold up the first paint. --}}
<link rel="preload" as="style" href="{{ asset('fonts/fonts.css') }}" onload="this.onload=null;this.rel='stylesheet'">
<noscript><link rel="stylesheet" href="{{ asset('fonts/fonts.css') }}"></noscript>
@if ($googleFontsUrl = $stylingService->googleFontsUrl())
    {{-- No early connection to fonts.gstatic.com: an Arabic page often needs none of its font files. --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preload" as="style" href="{{ $googleFontsUrl }}" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link rel="stylesheet" href="{{ $googleFontsUrl }}"></noscript>
@endif
@php($theme ??= ['switchable' => false, 'default' => 'light'])
{{-- Applies the theme before the page paints (no light flash): the visitor's choice when switching is on, else the default. --}}
<script>
    (function () {
        var theme = @js($theme), choice = theme['default'];
        try { if (theme.switchable) { choice = localStorage.getItem('theme') || choice; } } catch (e) {}
        var dark = choice === 'dark' || (choice === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.classList.toggle('dark', dark);
        document.documentElement.dataset.themeSwitchable = theme.switchable ? '1' : '0';
        document.documentElement.dataset.themeDefault = theme['default'];
        // The heartbeat always runs: it keeps visit statistics (length, pages in the app) and, when on, the live view.
        document.documentElement.dataset.live = '1';
    })();
</script>
