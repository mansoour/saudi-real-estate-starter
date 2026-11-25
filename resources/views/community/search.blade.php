<x-layouts.public :title="__('community.search.title').' · '.__('community.title')">
    <x-community.header :title="$term !== '' ? __('community.search.results_for', ['term' => $term]) : __('community.search.title')" />

    <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
        @if ($threads === null)
            <p class="text-sm text-gray-600">{{ __('community.search.too_short') }}</p>
        @elseif ($threads->isEmpty())
            <p class="rounded-3xl border border-dashed border-brand-300 bg-brand-100/40 px-6 py-10 text-center text-sm text-gray-600">{{ __('community.search.none') }}</p>
        @else
            <p class="text-sm text-gray-600">{{ trans_choice('community.count.threads', $threads->total(), ['count' => \Illuminate\Support\Number::format($threads->total(), locale: app()->getLocale())]) }}</p>
            <ul class="member-card mt-3 divide-y divide-gray-100" data-test="search-results">
                @foreach ($threads as $thread)
                    @include('community._thread-row', ['thread' => $thread, 'showCategory' => true])
                @endforeach
            </ul>
            <div class="mt-4">{{ $threads->links() }}</div>
        @endif
    </div>
</x-layouts.public>
