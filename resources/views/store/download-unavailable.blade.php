<x-layouts.public :title="__('store.downloads.unavailable_title')">
    <div class="mx-auto max-w-md px-4 py-16 text-center sm:px-6" data-test="download-unavailable">
        <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-amber-50 text-amber-700">@svg('lucide-file-x', 'h-6 w-6', ['aria-hidden' => 'true'])</span>
        <h1 class="mt-4 font-display text-2xl font-bold text-gray-900">{{ __('store.downloads.unavailable_title') }}</h1>
        <p class="mt-2 text-gray-600">{{ __('store.downloads.problems.'.$problem) }}</p>
        <p class="mt-2 text-sm text-gray-600">{{ __('store.downloads.ask', ['number' => $order->number]) }}</p>
        <a href="{{ route('contact') }}" class="mt-6 inline-flex rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-on-primary hover:bg-brand-700">{{ __('ui.nav.contact') }}</a>
    </div>
</x-layouts.public>
