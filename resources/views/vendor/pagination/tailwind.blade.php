{{--
    Page links for every paginated list. Written with logical sides only, so in Arabic the
    first page and "previous" sit on the right and the list reads right to left.
--}}
@if ($paginator->hasPages())
    @php
        $base = 'inline-flex min-h-10 min-w-10 items-center justify-center rounded-xl border px-3 text-sm font-medium transition';
        $idle = $base.' border-gray-200 bg-white text-gray-700 hover:border-brand-300 hover:bg-brand-50 hover:text-brand-700';
        $off = $base.' cursor-not-allowed border-gray-100 bg-gray-50 text-gray-300';
    @endphp
    <nav role="navigation" aria-label="{{ __('pagination.label') }}" class="flex flex-wrap items-center justify-between gap-3" data-test="pagination">
        <p class="text-sm text-gray-600">
            {{ __('pagination.showing', ['first' => $paginator->firstItem() ?? 0, 'last' => $paginator->lastItem() ?? 0, 'total' => $paginator->total()]) }}
        </p>

        <div class="flex flex-wrap items-center gap-1.5">
            @if ($paginator->onFirstPage())
                <span class="{{ $off }}" aria-disabled="true" aria-label="{{ __('pagination.previous_page') }}">@svg('lucide-chevron-left', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $idle }}" aria-label="{{ __('pagination.previous_page') }}">@svg('lucide-chevron-left', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="{{ $base }} border-transparent text-gray-400" aria-hidden="true">{{ $element }}</span>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span class="{{ $base }} border-primary bg-primary text-on-primary" aria-current="page">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="{{ $idle }}" aria-label="{{ __('pagination.go_to', ['page' => $page]) }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $idle }}" aria-label="{{ __('pagination.next_page') }}">@svg('lucide-chevron-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</a>
            @else
                <span class="{{ $off }}" aria-disabled="true" aria-label="{{ __('pagination.next_page') }}">@svg('lucide-chevron-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</span>
            @endif
        </div>
    </nav>
@endif
