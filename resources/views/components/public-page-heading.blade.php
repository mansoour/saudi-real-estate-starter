{{-- A page's heading. With `page` (a key of App\Support\SitePages), a published custom version of that page
     (Admin → Pages) gives the title, intro and text instead of the built-in ones. --}}
@props(['title', 'intro' => null, 'icon' => 'file-text', 'illustration' => null, 'page' => null])
@php
    $custom = $page ? app(\App\Support\SitePages::class)->custom($page) : null;
    if ($custom) {
        $title = $custom->localized('title') ?: $title;
        $intro = $custom->localized('summary');
    }
    // A page that sets no description of its own is described by this intro in search results.
    app(\App\Support\PageMeta::class)->describe($intro);
    // Neutral placeholder illustrations in public/images/headings: replace the SVGs to rebrand.
    $illustrations = array_fill_keys(['help', 'contact', 'blog', 'privacy', 'terms', 'refunds', 'cookies', 'document', 'about'], true);
    $image = isset($illustrations[$illustration ?? '']) ? asset('images/headings/'.$illustration.'.svg') : null;
    // Teezaar's illustrated banners (public/images/banners): the drawing on one side, the title over the empty side.
    $banners = ['about' => 'about', 'blog' => 'blog', 'contact' => 'contact', 'cookies' => 'cookies', 'help' => 'help', 'listing' => 'list-your-property', 'newsletter' => 'newsletter',
        'privacy' => 'privacy', 'refunds' => 'refunds', 'wanted' => 'request-property', 'reviews' => 'reviews', 'terms' => 'terms', 'valuation' => 'valuation-request'];
    $banner = $banners[$illustration ?? ''] ?? $banners[$page ?? ''] ?? null;
@endphp
@if ($banner)
<header {{ $attributes->class('page-banner') }} data-test="page-banner">
    <img src="{{ asset('images/banners/'.$banner.'.webp') }}" alt="" width="1774" height="887" fetchpriority="high" decoding="async" class="page-banner-art ltr:-scale-x-100">
    <div class="page-banner-copy">
        @if (isset($eyebrow)){{ $eyebrow }}@endif
        <h1 class="public-heading-title !mt-0">{{ $title }}</h1>
        @if ($intro)<p class="public-heading-intro">{{ $intro }}</p>@endif
        {{ $slot }}
    </div>
</header>
@else
<header {{ $attributes->class('public-page-heading rounded-3xl border border-gray-200 bg-brand-50 p-6 sm:p-8') }}>
    <div @class(['public-heading-layout', 'public-heading-layout--illustrated' => $image])>
        <div class="min-w-0">
            @if (isset($eyebrow)){{ $eyebrow }}@endif
            {{-- The icon beside the title, on one line with it. --}}
            <div class="flex items-center gap-4">
                @if (! $image && $icon)
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-800 to-brand-600 text-accent" aria-hidden="true">@svg('lucide-'.$icon, 'h-6 w-6', ['aria-hidden' => 'true'])</span>
                @endif
                <h1 class="public-heading-title !mt-0 min-w-0">{{ $title }}</h1>
            </div>
            @if ($intro)<p class="public-heading-intro">{{ $intro }}</p>@endif
            {{ $slot }}
        </div>
        @if ($image)
            <div class="public-heading-art" data-reveal aria-hidden="true">
                {{-- At most 240 px wide on screen; often the largest picture on the page's first screen. --}}
                <img src="{{ $image }}" alt="{{ $title }}" width="1536" height="1024" fetchpriority="high" decoding="async">
            </div>
        @endif
    </div>
</header>
@endif
@if ($custom && filled($custom->localized('body')))
    <div class="public-surface-card public-content-prose prose dark:prose-invert prose-gray mt-8 max-w-none rounded-3xl border border-gray-200 p-6 prose-headings:font-display prose-a:text-brand-700 sm:p-8" data-test="custom-page-text">
        {!! $custom->html() !!}
    </div>
@endif
