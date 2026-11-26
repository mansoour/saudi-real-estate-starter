<x-app-layout>
    <x-slot name="title">{{ __('store.downloads.title') }}</x-slot>
    <x-slot name="header">
        <x-account.header icon="download" :title="__('store.downloads.title')" :intro="__('store.downloads.intro')" />
    </x-slot>

    <x-account.page>
        @if ($grants->isEmpty())
            <p class="rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-12 text-center text-gray-600" data-test="downloads-empty">{{ __('store.downloads.none') }}</p>
        @else
            <ul class="divide-y divide-gray-100 rounded-2xl border border-gray-200 bg-white" data-test="downloads-list">
                @foreach ($grants as $grant)
                    <li class="flex flex-wrap items-center justify-between gap-3 p-4">
                        <span>
                            <span class="font-medium">{{ $grant->file?->name }}</span>
                            <span class="block text-sm text-gray-600">{{ $grant->orderItem?->displayName() }} · <a href="{{ route('orders.show', $grant->orderItem->order) }}" class="underline">{{ $grant->orderItem->order->label() }}</a></span>
                            <span class="block text-xs text-gray-500">
                                @if ($grant->remaining() !== null){{ trans_choice('store.downloads.left', $grant->remaining(), ['count' => $grant->remaining()]) }}@endif
                                @if ($grant->expires_at) · {{ __('store.downloads.until', ['date' => $grant->expires_at->timezone(config('saas.business_timezone'))->translatedFormat('j M Y')]) }}@endif
                            </span>
                        </span>
                        @if ($grant->problem() === null)
                            <a href="{{ $grant->url() }}" class="inline-flex items-center gap-1.5 rounded-lg bg-brand-600 px-3 py-1.5 text-sm font-medium text-on-primary hover:bg-brand-700">@svg('lucide-download', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('store.downloads.download') }}</a>
                        @else
                            <span class="text-sm text-gray-500">{{ __('store.downloads.problems.'.$grant->problem()) }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-account.page>
</x-app-layout>
