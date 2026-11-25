{{--
    A row of key figures in the theme's colours. $items: list of ['label' => …, 'value' => number or text, 'icon' => lucide name,
    'hint' => optional small text, 'tone' => optional: brand, accent, amber (warnings) or rose (failures)]. Without a tone the
    tiles alternate brand and accent. Numbers are formatted for the page's language.
--}}
@props(['items'])

@php
    $palette = [
        'brand' => 'admin-stat--brand',
        'accent' => 'admin-stat--accent',
        'amber' => 'admin-stat--amber',
        'rose' => 'admin-stat--rose',
        // Older tone names follow the theme too.
        'lime' => 'admin-stat--accent',
        'sky' => 'admin-stat--accent',
        'violet' => 'admin-stat--brand',
    ];
    $tones = ['brand', 'accent'];
    // One row when the figures fit (up to six), otherwise rows of four.
    $columns = ['', 'lg:grid-cols-1', 'lg:grid-cols-2', 'lg:grid-cols-3', 'lg:grid-cols-4', 'sm:grid-cols-3 lg:grid-cols-5', 'sm:grid-cols-3 lg:grid-cols-6'][count($items)] ?? 'lg:grid-cols-4';
@endphp
<dl {{ $attributes->merge(['class' => 'grid grid-cols-2 gap-3 '.$columns]) }}>
    @foreach ($items as $item)
        @php
            $tone = $palette[$item['tone'] ?? $tones[$loop->index % count($tones)]];
            $value = is_int($item['value']) ? \Illuminate\Support\Number::format($item['value'], locale: app()->getLocale()) : $item['value'];
        @endphp
        <div class="admin-stat {{ $tone }} rounded-2xl p-4">
            <dt class="flex items-center gap-2 text-xs font-medium">
                <span class="admin-stat__icon flex h-8 w-8 shrink-0 items-center justify-center rounded-xl" aria-hidden="true">@svg('lucide-'.$item['icon'], 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                <span class="min-w-0">{{ $item['label'] }}</span>
            </dt>
            <dd class="mt-3 font-display text-2xl font-bold tabular-nums text-gray-900">{{ $value }}</dd>
            @if (filled($item['hint'] ?? null))
                <dd class="mt-0.5 text-xs text-gray-600">{{ $item['hint'] }}</dd>
            @endif
        </div>
    @endforeach
</dl>
