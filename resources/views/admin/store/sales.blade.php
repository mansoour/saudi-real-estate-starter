<x-layouts.admin :title="__('store.admin.nav.sales')">
    <x-admin.section-tabs section="orders" />

    <div class="flex flex-wrap gap-2" aria-label="{{ __('store.admin.sales.period') }}">
        @foreach (array_keys(\App\Http\Controllers\Admin\Store\SalesController::PERIODS) as $option)
            <a href="{{ route('admin.store.sales', ['period' => $option]) }}" @class(['rounded-full px-3 py-1.5 text-sm font-medium', 'bg-brand-800 text-white' => $period === (string) $option, 'bg-white text-gray-700 ring-1 ring-gray-200' => $period !== (string) $option])>{{ __('store.admin.sales.periods.'.$option) }}</a>
        @endforeach
    </div>

    <x-admin.stats class="mt-4" data-test="sales-figures" :items="[
        ['label' => __('store.admin.sales.revenue'), 'value' => $figures['revenue'], 'icon' => 'trending-up', 'tone' => 'brand'],
        ['label' => __('store.admin.sales.orders'), 'value' => $figures['orders'], 'icon' => 'shopping-bag', 'tone' => 'accent'],
        ['label' => __('store.admin.sales.average'), 'value' => $figures['average'], 'icon' => 'calculator', 'tone' => 'accent'],
        ['label' => __('store.admin.sales.items'), 'value' => $figures['items'], 'icon' => 'package', 'tone' => 'accent'],
        ['label' => __('store.admin.sales.refunded'), 'value' => $figures['refunded'], 'icon' => 'undo-2', 'tone' => 'accent'],
        ['label' => __('store.admin.sales.cancelled'), 'value' => $figures['cancelled'], 'icon' => 'circle-x', 'tone' => 'accent'],
    ]" />

    <section class="mt-6 rounded-2xl border border-gray-200 bg-white p-5" aria-labelledby="by-day-title">
        <h2 id="by-day-title" class="font-semibold">{{ __('store.admin.sales.by_day') }}</h2>
        <div class="mt-4 flex h-40 items-end gap-px" role="img" aria-label="{{ __('store.admin.sales.by_day') }}">
            @foreach ($days as $day)
                <div class="group relative flex-1 rounded-t bg-brand-500/80 hover:bg-brand-600" style="height: {{ max(2, round($day['amount'] / $max * 100)) }}%" title="{{ $day['day']->translatedFormat('j M') }}: {{ $store->money($day['amount']) }} · {{ $day['orders'] }}"></div>
            @endforeach
        </div>
        <div class="mt-1 flex justify-between text-xs text-gray-500"><span>{{ $days[0]['day']->translatedFormat('j M') }}</span><span>{{ end($days)['day']->translatedFormat('j M') }}</span></div>
    </section>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <section class="rounded-2xl border border-gray-200 bg-white p-5 lg:col-span-2" aria-labelledby="top-title">
            <h2 id="top-title" class="font-semibold">{{ __('store.admin.sales.top') }}</h2>
            @if ($top->isEmpty())
                <p class="mt-3 text-sm text-gray-600">{{ __('store.admin.sales.none') }}</p>
            @else
                <table class="mt-3 w-full text-sm">
                    <thead class="text-xs uppercase text-gray-500"><tr><th class="py-1 text-start">{{ __('store.invoice.item') }}</th><th class="py-1 text-end">{{ __('store.admin.sales.sold') }}</th><th class="py-1 text-end">{{ __('store.admin.sales.amount') }}</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($top as $row)
                            <tr><td class="py-2">{{ $row['item']?->displayName() ?? '—' }}</td><td class="py-2 text-end tabular-nums">{{ $row['sold'] }}</td><td class="py-2 text-end tabular-nums">{{ $store->money($row['amount']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
        <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5 text-sm" aria-labelledby="methods-title">
            <h2 id="methods-title" class="font-semibold">{{ __('store.admin.sales.methods') }}</h2>
            <ul class="space-y-1">
                @forelse ($methods as $method => $count)
                    <li class="flex justify-between"><span>{{ __('store.payment_methods.'.$method) }}</span><span class="tabular-nums">{{ $count }}</span></li>
                @empty
                    <li class="text-gray-600">{{ __('store.admin.sales.none') }}</li>
                @endforelse
            </ul>
            <h2 class="border-t border-gray-100 pt-4 font-semibold">{{ __('store.admin.sales.cities') }}</h2>
            <ul class="space-y-1">
                @forelse ($cities as $city => $count)
                    <li class="flex justify-between"><span>{{ $city }}</span><span class="tabular-nums">{{ $count }}</span></li>
                @empty
                    <li class="text-gray-600">{{ __('store.admin.sales.none') }}</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-layouts.admin>
