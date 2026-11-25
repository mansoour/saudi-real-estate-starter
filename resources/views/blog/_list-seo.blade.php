{{-- Search tags for a blog list page: $heading, $description, $canonical, $crumbs ([name, url]…), $items (posts on the page). --}}
@php
    $branding = app(\App\Branding\Branding::class);
    // The lists show the posts in the page's language, so each language has its own address.
    $canonical = app(\App\Localization\LocalizedUrls::class)->for($canonical, app()->getLocale());
    $structured = [
        [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => $heading,
            'description' => $description,
            'url' => $canonical,
            'inLanguage' => app()->getLocale(),
            'isPartOf' => ['@type' => 'Blog', 'name' => __('blog.title').' · '.$branding->name(), 'url' => route('blog.index')],
            'mainEntity' => [
                '@type' => 'ItemList',
                'itemListElement' => $items->values()->map(fn ($post, $index) => ['@type' => 'ListItem', 'position' => $index + 1, 'url' => $post->url(), 'name' => $post->title])->all(),
            ],
        ],
        [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => collect($crumbs)->values()->map(fn ($crumb, $index) => ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $crumb[0], 'item' => $crumb[1]])->all(),
        ],
    ];
@endphp
@push('head')
    <meta name="description" content="{{ $description }}">
    <link rel="canonical" href="{{ $canonical }}">
    @if ($noindex ?? false)
        <meta name="robots" content="noindex, follow">
    @endif
    @isset($paginator)
        @if ($paginator->previousPageUrl())
            <link rel="prev" href="{{ $paginator->previousPageUrl() }}">
        @endif
        @if ($paginator->nextPageUrl())
            <link rel="next" href="{{ $paginator->nextPageUrl() }}">
        @endif
    @endisset
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $branding->name() }}">
    <meta property="og:title" content="{{ $heading }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta name="twitter:card" content="summary">
    @foreach ($structured as $data)
        <script type="application/ld+json">{!! json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    @endforeach
@endpush
