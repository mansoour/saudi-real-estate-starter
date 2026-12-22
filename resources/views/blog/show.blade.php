@php
    $branding = app(\App\Branding\Branding::class);
    $canonical = $post->url();
    $description = $post->seoDescription();
    $contents = $post->contents();
    $category = $post->category;
    $categoryName = $category?->localized('name', $post->locale);
    $publisher = array_filter(['@type' => 'Organization', 'name' => $branding->name(), 'url' => url('/'), 'logo' => $branding->logoUrl() ? ['@type' => 'ImageObject', 'url' => $branding->logoUrl()] : null]);
    $structured = [
        array_filter([
            '@context' => 'https://schema.org',
            '@type' => $category?->slug === 'news' ? 'NewsArticle' : 'Article',
            'headline' => $post->title,
            'description' => $description,
            'inLanguage' => $post->locale,
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $canonical],
            'url' => $canonical,
            'image' => $post->coverUrl(),
            'datePublished' => $post->published_at?->toIso8601String(),
            'dateModified' => $post->updated_at->toIso8601String(),
            'keywords' => implode(', ', array_filter([$post->focus_keyword, ...($post->keywords ?? [])])),
            'wordCount' => \App\Models\Post::wordCount((string) $post->body),
            'author' => $post->author ? ['@type' => 'Organization', 'name' => $branding->name(), 'url' => url('/')] : $publisher,
            'publisher' => $publisher,
            'commentCount' => $comments->count() ?: null,
        ]),
        [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => collect([
                [__('blog.home'), url('/')],
                [__('blog.title'), route('blog.index')],
                $category ? [$categoryName, $category->url()] : null,
                [$post->title, $canonical],
            ])->filter()->values()->map(fn ($crumb, $index) => ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $crumb[0], 'item' => $crumb[1]])->all(),
        ],
    ];
    if ($post->faq) {
        $structured[] = [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn (array $item) => ['@type' => 'Question', 'name' => $item['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['answer']]], $post->faq),
        ];
    }
    $date = fn ($value) => $value?->timezone(config('saas.business_timezone'))->translatedFormat('j F Y');
@endphp

@push('head')
    <meta name="description" content="{{ $description }}">
    <link rel="canonical" href="{{ $canonical }}">
    @unless ($post->isPublished())
        <meta name="robots" content="noindex, nofollow">
    @endunless
    @if ($alternate)
        <link rel="alternate" hreflang="{{ $post->locale }}" href="{{ $canonical }}">
        <link rel="alternate" hreflang="{{ $alternate->locale }}" href="{{ $alternate->url() }}">
        <link rel="alternate" hreflang="x-default" href="{{ $post->locale === 'ar' ? $canonical : $alternate->url() }}">
    @else
        {{-- A post is in one language: no other-language address for it. --}}
        <link rel="alternate" hreflang="{{ $post->locale }}" href="{{ $canonical }}">
    @endif
    <meta property="og:type" content="article">
    <meta property="og:site_name" content="{{ $branding->name() }}">
    <meta property="og:locale" content="{{ $post->locale === 'ar' ? 'ar_SA' : 'en_US' }}">
    <meta property="og:title" content="{{ $post->seoTitle() }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $canonical }}">
    @if ($post->coverUrl())
        <meta property="og:image" content="{{ $post->coverUrl() }}">
        <meta property="og:image:alt" content="{{ $post->cover_alt }}">
    @endif
    @if ($post->published_at)
        <meta property="article:published_time" content="{{ $post->published_at->toIso8601String() }}">
    @endif
    <meta property="article:modified_time" content="{{ $post->updated_at->toIso8601String() }}">
    @if ($category)
        <meta property="article:section" content="{{ $categoryName }}">
    @endif
    <meta name="twitter:card" content="{{ $post->coverUrl() ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="{{ $post->seoTitle() }}">
    <meta name="twitter:description" content="{{ $description }}">
    @foreach ($structured as $data)
        <script type="application/ld+json">{!! json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    @endforeach
@endpush

<x-layouts.public :title="$post->seoTitle()">
    <article class="public-document-shell mx-auto max-w-5xl px-4 py-12 sm:px-6 lg:px-8" data-test="blog-post">
        @unless ($post->isPublished())
            <p role="status" class="mb-6 rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-900" data-test="draft-preview">{{ __('blog.draft_preview') }}</p>
        @endunless

        <nav aria-label="{{ __('blog.breadcrumb') }}" class="text-sm text-gray-500">
            <ol class="flex flex-wrap items-center gap-1">
                <li><a href="{{ url('/') }}" class="hover:text-gray-900">{{ __('blog.home') }}</a></li>
                <li aria-hidden="true">/</li>
                <li><a href="{{ route('blog.index') }}" class="hover:text-gray-900">{{ __('blog.title') }}</a></li>
                @if ($category)
                    <li aria-hidden="true">/</li>
                    <li><a href="{{ $category->url() }}" class="hover:text-gray-900">{{ $categoryName }}</a></li>
                @endif
            </ol>
        </nav>

        <x-public-page-heading class="mt-6" :title="$post->title" :intro="$post->excerpt" :icon="null">
            <p class="mt-4 flex flex-wrap gap-x-3 gap-y-1 text-sm text-gray-500">
                @if ($post->published_at)
                    <span>{{ __('blog.published', ['date' => $date($post->published_at)]) }}</span>
                @endif
                @if ($post->published_at && $post->updated_at->gt($post->published_at->copy()->addDay()))
                    <span>· {{ __('blog.updated', ['date' => $date($post->updated_at)]) }}</span>
                @endif
                <span>· {{ trans_choice('blog.reading_minutes', $post->readingMinutes(), ['count' => $post->readingMinutes()]) }}</span>
                <span class="inline-flex items-center gap-1" data-test="post-views">· @svg('lucide-eye', 'h-4 w-4', ['aria-hidden' => 'true']) {{ trans_choice('blog.views', $post->views, ['count' => number_format($post->views)]) }}</span>
                @if ($alternate)
                    <span>· <a href="{{ $alternate->url() }}" hreflang="{{ $alternate->locale }}" class="text-brand-700 underline">{{ __('blog.read_in.'.$alternate->locale) }}</a></span>
                @endif
                {{-- Staff who manage the blog edit the post from here; nobody else (search engines included) sees the link. --}}
                @can(\App\Enums\Permission::BlogManage->value)
                    <span>· <a href="{{ route('admin.blog.edit', $post) }}" class="inline-flex items-center gap-1 font-medium text-brand-700 underline" data-test="post-edit-link">@svg('lucide-pencil', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('blog.edit_post') }}</a></span>
                @endcan
            </p>
        </x-public-page-heading>

        @if ($post->coverUrl())
            <img src="{{ $post->coverUrl() }}" srcset="{{ $post->coverSrcset() }}" sizes="(min-width: 896px) 52rem, calc(100vw - 2rem)" width="1600" height="900" alt="{{ $post->cover_alt }}" class="mt-8 aspect-video w-full rounded-3xl object-cover" fetchpriority="high" decoding="async">
        @endif

        @if (count($contents) >= 3)
            <nav aria-labelledby="contents-title" class="blog-contents mt-8 rounded-3xl border border-gray-200 bg-white p-6 dark:bg-surface" data-test="blog-contents">
                <h2 id="contents-title" class="flex items-center gap-2 font-semibold text-gray-900">@svg('lucide-list', 'h-4 w-4 text-brand-600', ['aria-hidden' => 'true']){{ __('blog.contents') }}</h2>
                <ol class="mt-4 space-y-2 text-sm">
                    @foreach ($contents as $heading)
                        <li><a href="#{{ $heading['id'] }}" class="text-brand-700 hover:underline">{{ $heading['text'] }}</a></li>
                    @endforeach
                </ol>
            </nav>
        @endif

        <div class="public-surface-card public-content-prose blog-article prose prose-gray mt-8 max-w-none rounded-3xl border border-gray-200 p-6 dark:prose-invert prose-headings:font-display prose-headings:scroll-mt-24 prose-a:text-brand-700 sm:p-8">
            {!! $post->bodyHtml() !!}
        </div>

        @if ($post->faq)
            <section aria-labelledby="faq-title" class="mt-8" data-test="blog-faq">
                <h2 id="faq-title" class="font-display text-xl font-bold text-gray-900">{{ __('blog.faq_title') }}</h2>
                {{-- Answers stay in the page (for search engines and without JavaScript); the accordion only folds them. --}}
                <div class="public-surface-card mt-4 divide-y divide-gray-200 overflow-hidden rounded-3xl border border-gray-200" x-data="{ open: 0 }">
                    @foreach ($post->faq as $item)
                        <div data-test="faq-item">
                            <h3>
                                <button type="button" id="faq-q-{{ $loop->index }}" aria-controls="faq-a-{{ $loop->index }}"
                                        :aria-expanded="(open === {{ $loop->index }}).toString()" @click="open = open === {{ $loop->index }} ? null : {{ $loop->index }}"
                                        class="flex w-full items-center justify-between gap-4 px-5 py-4 text-start font-medium text-gray-900 transition-colors hover:bg-gray-50"
                                        :class="open === {{ $loop->index }} && 'bg-brand-50/60 text-brand-800'">
                                    <span>{{ $item['question'] }}</span>
                                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-gray-100 text-gray-600 transition-transform duration-300 ease-out"
                                          :class="open === {{ $loop->index }} && 'rotate-180 bg-brand-100 text-brand-700'">
                                        @svg('lucide-chevron-down', 'h-4 w-4', ['aria-hidden' => 'true'])
                                    </span>
                                </button>
                            </h3>
                            <div id="faq-a-{{ $loop->index }}" role="region" aria-labelledby="faq-q-{{ $loop->index }}"
                                 class="grid transition-[grid-template-rows] duration-300 ease-out" :class="open === {{ $loop->index }} ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'">
                                <div class="overflow-hidden">
                                    <p class="whitespace-pre-line px-5 pb-5 pt-1 text-gray-600 transition-opacity duration-300" :class="open === {{ $loop->index }} ? 'opacity-100' : 'opacity-0'">{{ $item['answer'] }}</p>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- After the article: the office's own next step, a property to browse or one to ask for. --}}
        @php($wantedUrl = app(\App\Support\SitePages::class)->url('wanted'))
        <aside class="relative mt-12 overflow-hidden rounded-3xl bg-gradient-to-br from-brand-900 to-brand-700 p-6 text-white sm:p-8" data-test="blog-cta">
            <div class="pointer-events-none absolute -end-16 -top-16 h-48 w-48 rounded-full bg-accent/25 blur-3xl" aria-hidden="true"></div>
            <div class="relative flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-4">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-accent text-brand-900" aria-hidden="true">@svg('lucide-house-plus', 'h-6 w-6')</span>
                    <div>
                        <p class="font-display text-xl font-bold">{{ __('blog.cta_title') }}</p>
                        <p class="mt-1.5 max-w-md text-sm leading-relaxed text-white/80">{{ __('blog.cta_body', ['brand' => $branding->name()]) }}</p>
                    </div>
                </div>
                <div class="flex shrink-0 flex-wrap gap-3">
                    <a href="{{ route('properties.index') }}" class="inline-flex items-center gap-2 rounded-full bg-accent px-5 py-2.5 text-sm font-semibold text-brand-900 hover:bg-accent/90">{{ __('blog.cta_browse') }}</a>
                    <a href="{{ $wantedUrl ?? route('contact') }}" class="inline-flex items-center gap-2 rounded-full px-5 py-2.5 text-sm font-semibold text-white ring-1 ring-white/30 hover:bg-white/10">{{ $wantedUrl ? __('blog.cta_request') : __('blog.cta_contact') }}</a>
                </div>
            </div>
        </aside>

        @include('blog._comments')

        @if ($related->isNotEmpty())
            <section aria-labelledby="related-title" class="mt-12">
                <h2 id="related-title" class="font-display text-xl font-bold text-gray-900">{{ __('blog.related') }}</h2>
                <ul class="mt-4 grid gap-6 sm:grid-cols-3">
                    @foreach ($related as $other)
                        <li>@include('blog._card', ['post' => $other])</li>
                    @endforeach
                </ul>
            </section>
        @endif
    </article>
</x-layouts.public>
