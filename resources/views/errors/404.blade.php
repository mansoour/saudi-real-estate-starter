@php
    // Staff can replace the wording in administration (Pages → Not found page); the links stay.
    $custom = rescue(fn () => \App\Models\Page::query()->published()->where('slug', 'not-found')->first(), null, false);
    $title = $custom?->localized('title') ?: __('ui.error_pages.404.title');
@endphp
<x-layouts.public :title="$title">
    <section class="mx-auto flex max-w-2xl flex-col items-center px-4 py-16 text-center sm:px-6 sm:py-24" data-test="error-404">
        <span class="flex h-16 w-16 items-center justify-center rounded-2xl bg-accent text-on-accent shadow-sm">
            @svg('lucide-compass', 'h-8 w-8', ['aria-hidden' => 'true'])
        </span>
        <p class="mt-6 font-display text-7xl font-bold leading-none text-brand-800 sm:text-8xl" aria-hidden="true">404</p>
        <h1 class="mt-6 font-display text-2xl font-bold text-gray-900 sm:text-3xl">{{ $title }}</h1>
        @if ($custom && filled($custom->localized('body')))
            <div class="prose prose-sm mt-4 max-w-md text-gray-600 sm:prose-base" data-test="error-404-custom">{!! $custom->html() !!}</div>
        @else
            <p class="mt-4 max-w-md leading-relaxed text-gray-600">{{ __('ui.error_pages.404.body') }}</p>
        @endif
        <div class="mt-10 flex flex-wrap justify-center gap-3">
            <a href="{{ route('home') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-800 px-5 py-3 text-sm font-semibold text-white hover:bg-brand-900">
                @svg('lucide-home', 'h-4 w-4 shrink-0', ['aria-hidden' => 'true'])<span>{{ __('ui.error_pages.home') }}</span>
            </a>
            <a href="{{ route('help') }}" class="inline-flex items-center gap-2 rounded-xl bg-accent px-5 py-3 text-sm font-semibold text-on-accent hover:brightness-95">
                @svg('lucide-circle-help', 'h-4 w-4 shrink-0', ['aria-hidden' => 'true'])<span>{{ __('ui.error_pages.help') }}</span>
            </a>
            <a href="{{ route('contact') }}" class="inline-flex items-center gap-2 rounded-xl bg-white px-5 py-3 text-sm font-semibold text-brand-800 ring-1 ring-brand-200 hover:bg-brand-50">
                @svg('lucide-life-buoy', 'h-4 w-4 shrink-0', ['aria-hidden' => 'true'])<span>{{ __('ui.error_pages.contact') }}</span>
            </a>
        </div>
    </section>
</x-layouts.public>
