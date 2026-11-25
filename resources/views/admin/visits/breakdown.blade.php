<x-layouts.admin :title="__('admin.visits.breakdowns.'.$breakdown)">
    <x-admin.section-tabs section="insights" />
    @php
        $number = fn (int|float $value) => \Illuminate\Support\Number::format($value, maxPrecision: 1, locale: 'en');
        $length = fn (int $seconds) => $seconds >= 3600 ? sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60) : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
        $pages = $breakdown === 'pages';
        $narrowed = collect(['country', 'device', 'source', 'locale', 'visitor'])->filter(fn (string $key) => filled($filters[$key]));
    @endphp
    <a href="{{ route('admin.visits.index', array_filter($filters)) }}#visits-overview" class="inline-flex items-center gap-1 text-sm text-gray-600 hover:text-gray-900">@svg('lucide-arrow-left', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true']){{ __('admin.visits.back') }}</a>

    <p class="mt-3 flex flex-wrap items-center gap-2 text-sm text-gray-600">
        <span class="rounded-full bg-brand-50 px-3 py-1 font-medium text-brand-800">{{ $filters['period'] === 'custom' ? $filters['from'].' – '.($filters['to'] ?? $filters['from']) : __('admin.visits.periods.'.$filters['period']) }}</span>
        @foreach ($narrowed as $key)
            <span class="rounded-full bg-gray-100 px-3 py-1">{{ __('admin.visits.filters.'.$key) }}: @include('admin.visits._value', ['breakdown' => $key === 'visitor' ? 'visitor' : $key, 'value' => $key === 'visitor' ? __('admin.visits.visitor_kinds.'.$filters[$key]) : $filters[$key]])</span>
        @endforeach
        <span class="text-gray-500">{{ trans_choice('admin.visits.values_count', $rows->total(), ['count' => $number($rows->total())]) }}</span>
    </p>

    <section class="mt-4 overflow-hidden rounded-xl border border-gray-200 bg-white" data-test="breakdown-list">
        @if ($rows->isEmpty())
            <p class="px-4 py-6 text-sm text-gray-500">{{ __('admin.visits.none') }}</p>
        @else
            <ol class="divide-y divide-gray-100">
                @foreach ($rows as $row)
                    <li class="px-4 py-2.5" data-test="breakdown-row">
                        <div class="flex items-center gap-3 text-sm">
                            <span class="w-8 shrink-0 text-xs tabular-nums text-gray-400">{{ $rows->firstItem() + $loop->index }}</span>
                            <span class="flex min-w-0 flex-1">@include('admin.visits._value', ['breakdown' => $breakdown, 'value' => $row['value']])</span>
                            <span class="flex shrink-0 items-center gap-2 text-gray-600">
                                <span class="tabular-nums">{{ $pages ? trans_choice('admin.visits.views_count', $row['total'], ['count' => $number($row['total'])]) : trans_choice('admin.visits.visits_count', $row['total'], ['count' => $number($row['total'])]) }}</span>
                                <span class="w-10 text-end text-xs tabular-nums text-gray-400" dir="ltr">{{ $row['share'] }}%</span>
                                @if ($pages)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs" title="{{ __('admin.visits.time_on_page') }}">@svg('lucide-timer', 'h-3 w-3', ['aria-hidden' => 'true'])<span class="tabular-nums" dir="ltr">{{ $length($row['seconds']) }}</span></span>
                                @endif
                            </span>
                        </div>
                        <div class="ms-11 mt-1 h-1.5 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-brand-500" style="width: {{ max(1, $row['share']) }}%"></div></div>
                    </li>
                @endforeach
            </ol>
            <div class="border-t border-gray-100 px-4 py-3">{{ $rows->links() }}</div>
        @endif
    </section>
</x-layouts.admin>
