{{-- A post in a list: cover (or a branded block), section, title, summary, date and reading time. $large for the featured post. --}}
@php($large ??= false)
<article @class(['public-surface-card blog-editorial-card group flex h-full flex-col overflow-hidden rounded-3xl border border-gray-200 transition hover:-translate-y-0.5 hover:border-brand-300', 'lg:flex-row' => $large])
         lang="{{ $post->locale }}" dir="{{ $post->locale === 'ar' ? 'rtl' : 'ltr' }}" data-test="blog-card">
    <a href="{{ $post->url() }}" tabindex="-1" aria-hidden="true" @class(['block shrink-0 overflow-hidden', 'lg:w-1/2' => $large])>
        @if ($post->coverUrl())
            <img src="{{ $post->coverUrl() }}" srcset="{{ $post->coverSrcset() }}" sizes="{{ $large ? '(min-width: 1024px) 40vw, calc(100vw - 2rem)' : '(min-width: 1024px) 26vw, (min-width: 640px) 45vw, calc(100vw - 2rem)' }}" width="1600" height="900" alt="{{ $post->title }}" @class(['w-full object-cover transition duration-300 group-hover:scale-105', 'aspect-video lg:h-full' => $large, 'aspect-video' => ! $large]) loading="{{ $large ? 'eager' : 'lazy' }}">
        @else
            <div @class(['flex w-full items-center justify-center bg-brand-50 text-brand-700', 'aspect-video lg:h-full' => $large, 'aspect-[16/7]' => ! $large])>
                @svg('lucide-newspaper', $large ? 'h-14 w-14' : 'h-9 w-9', ['aria-hidden' => 'true'])
            </div>
        @endif
    </a>
    <div class="flex min-w-0 flex-1 flex-col">
    <div @class(['flex flex-1 flex-col', 'p-6 lg:p-8' => $large, 'p-5' => ! $large])>
        @if ($post->category)
            <a href="{{ $post->category->url() }}" class="text-xs font-semibold uppercase tracking-wide text-brand-700 hover:underline">{{ $post->category->localized('name', $post->locale) }}</a>
        @endif
        <h3 @class(['mt-1 font-display font-bold leading-snug text-gray-900', 'text-2xl lg:text-3xl' => $large, 'text-lg' => ! $large])>
            <a href="{{ $post->url() }}" class="hover:text-brand-700">{{ $post->title }}</a>
        </h3>
        <p @class(['mt-3 flex-1 leading-relaxed text-gray-600', 'text-base line-clamp-4' => $large, 'text-sm line-clamp-3' => ! $large])>{{ $post->excerpt ?: $post->seoDescription() }}</p>
    </div>
    {{-- The card's footer: date, reading time and views, each with its icon. --}}
    <footer @class(['blog-card-footer flex flex-wrap items-center gap-x-4 gap-y-1 py-3 text-xs text-gray-600', 'px-6 lg:px-8' => $large, 'px-5' => ! $large])>
        <time datetime="{{ $post->published_at?->toDateString() }}" class="inline-flex items-center gap-1.5">@svg('lucide-calendar', 'h-3.5 w-3.5 text-brand-600', ['aria-hidden' => 'true']){{ $post->published_at?->timezone(config('saas.business_timezone'))->locale($post->locale)->translatedFormat('j F Y') }}</time>
        <span class="inline-flex items-center gap-1.5">@svg('lucide-clock', 'h-3.5 w-3.5 text-brand-600', ['aria-hidden' => 'true']){{ trans_choice('blog.reading_minutes', $post->readingMinutes(), ['count' => $post->readingMinutes()], $post->locale) }}</span>
        <span class="inline-flex items-center gap-1.5" data-test="post-views">@svg('lucide-eye', 'h-3.5 w-3.5 text-brand-600', ['aria-hidden' => 'true']){{ trans_choice('blog.views', $post->views, ['count' => number_format($post->views)], $post->locale) }}</span>
    </footer>
    </div>
</article>
