<x-layouts.public :title="__('public.newsletter.done.'.$state.'.title')">
    <section class="mx-auto flex max-w-xl flex-col items-center px-4 py-16 text-center sm:px-6 sm:py-20" data-test="newsletter-{{ $state }}">
        <span class="flex h-16 w-16 items-center justify-center rounded-2xl bg-accent text-on-accent shadow-sm">@svg($state === 'confirmed' ? 'lucide-mail-check' : 'lucide-circle-check', 'h-8 w-8', ['aria-hidden' => 'true'])</span>
        <h1 class="mt-6 font-display text-2xl font-bold text-gray-900 sm:text-3xl">{{ __('public.newsletter.done.'.$state.'.title') }}</h1>
        <p class="mt-4 leading-relaxed text-gray-600">{{ __('public.newsletter.done.'.$state.'.body') }}</p>
        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <a href="{{ route('home') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-800 px-5 py-3 text-sm font-semibold text-white hover:bg-brand-900">@svg('lucide-home', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('ui.error_pages.home') }}</a>
            @if ($state === 'unsubscribed')
                <a href="{{ route('newsletter.show') }}" class="inline-flex items-center gap-2 rounded-xl bg-white px-5 py-3 text-sm font-semibold text-brand-800 ring-1 ring-brand-200 hover:bg-brand-50">@svg('lucide-mail-plus', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('public.newsletter.done.unsubscribed.again') }}</a>
            @endif
        </div>
    </section>
</x-layouts.public>
