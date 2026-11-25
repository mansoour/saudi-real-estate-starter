{{-- Visits overview: totals, the series, where visits came from, what they used, the pages, and each visit. --}}
@php
    $totals = $overview['totals'];
    $share = fn (int $part) => $totals['visits'] ? (int) round($part * 100 / $totals['visits']) : 0;
    $tiles = [
        ['visits', 'mouse-pointer-click', $number($totals['visits']), null],
        ['visitors', 'users', $number($totals['visitors']), null],
        ['new', 'user-plus', $number($totals['new']), $share($totals['new']).'%'],
        ['returning', 'repeat', $number($totals['returning']), $share($totals['returning']).'%'],
        ['page_views', 'file-text', $number($totals['page_views']), null],
        ['pages_per_visit', 'layers', $number($totals['pages_per_visit']), null],
        ['duration', 'timer', $length($totals['duration']), null],
        ['bounce', 'log-out', $totals['bounce'].'%', null],
    ];
    $peak = max(1, collect($overview['series'])->max('visits') ?? 1);
    $format = fn (string $bucket) => $overview['monthly']
        ? \Illuminate\Support\Carbon::parse($bucket.'-01')->locale(app()->getLocale())->translatedFormat('M Y')
        : \Illuminate\Support\Carbon::parse($bucket)->locale(app()->getLocale())->translatedFormat('j M');
@endphp

<dl class="mt-6 grid grid-cols-2 gap-3 md:grid-cols-4" data-test="visits-totals">
    @foreach ($tiles as [$key, $icon, $value, $note])
        <div class="rounded-xl border border-gray-200 bg-white p-4">
            <dt class="flex items-center gap-1.5 text-xs font-medium text-gray-500">@svg('lucide-'.$icon, 'h-4 w-4 text-brand-600', ['aria-hidden' => 'true']){{ __('admin.visits.totals.'.$key) }}</dt>
            <dd class="mt-1 flex items-baseline gap-2"><span class="text-2xl font-semibold tabular-nums" dir="ltr">{{ $value }}</span>@if ($note)<span class="text-xs text-gray-500" dir="ltr">{{ $note }}</span>@endif</dd>
        </div>
    @endforeach
</dl>

{{-- Visits per day (or month for long periods). --}}
<section class="mt-6 rounded-xl border border-gray-200 bg-white p-4" aria-labelledby="visits-series-title" data-test="visits-series">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 id="visits-series-title" class="text-sm font-semibold">{{ __('admin.visits.series.'.($overview['monthly'] ? 'monthly' : 'daily')) }}</h2>
        <p class="flex items-center gap-3 text-xs text-gray-500"><span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-sm bg-brand-600"></span>{{ __('admin.visits.totals.visits') }}</span><span class="inline-flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-sm bg-accent"></span>{{ __('admin.visits.totals.visitors') }}</span></p>
    </div>
    @if ($overview['series'] === [])
        <p class="mt-4 text-sm text-gray-500">{{ __('admin.visits.none') }}</p>
    @else
        <div class="mt-4 flex h-44 items-end gap-1 overflow-x-auto" dir="ltr">
            @foreach ($overview['series'] as $point)
                <div class="group relative flex h-full min-w-[10px] flex-1 flex-col justify-end" title="{{ $format($point['bucket']) }}: {{ $point['visits'] }} / {{ $point['visitors'] }}">
                    <div class="relative w-full rounded-t bg-brand-600 transition group-hover:bg-brand-700" style="height: {{ max(2, round($point['visits'] * 100 / $peak)) }}%">
                        <div class="absolute bottom-0 left-1/4 w-1/2 rounded-t bg-accent" style="height: {{ $point['visits'] ? round($point['visitors'] * 100 / $point['visits']) : 0 }}%"></div>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="mt-1 flex justify-between text-[11px] text-gray-500" dir="ltr">
            <span>{{ $format($overview['series'][0]['bucket']) }}</span>
            <span>{{ $format($overview['series'][array_key_last($overview['series'])]['bucket']) }}</span>
        </div>
    @endif
</section>

{{-- Where visits came from, and what they used. --}}
<div class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3" data-test="visits-breakdowns">
    @foreach (['country' => 'globe-2', 'source' => 'compass', 'referrer' => 'link-2', 'utm_campaign' => 'megaphone', 'device' => 'monitor-smartphone', 'browser' => 'app-window', 'os' => 'cpu', 'locale' => 'languages', 'browser_language' => 'message-square', 'landing_path' => 'log-in', 'exit_path' => 'log-out'] as $breakdown => $icon)
        <section class="rounded-xl border border-gray-200 bg-white p-4" aria-labelledby="breakdown-{{ $breakdown }}" data-test="breakdown-{{ $breakdown }}">
            @include('admin.visits._card-heading', ['key' => $breakdown, 'icon' => $icon])
            <ul class="mt-3 space-y-2">
                @forelse ($overview['breakdowns'][$breakdown] as $row)
                    <li>
                        <div class="flex items-center justify-between gap-3 text-sm">
                            @include('admin.visits._value', ['breakdown' => $breakdown, 'value' => $row['value']])
                            <span class="shrink-0 tabular-nums text-gray-600">{{ $number($row['total']) }} <span class="text-xs text-gray-400">· {{ $row['share'] }}%</span></span>
                        </div>
                        <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-brand-500" style="width: {{ $row['share'] }}%"></div></div>
                    </li>
                @empty
                    <li class="text-sm text-gray-500">—</li>
                @endforelse
            </ul>
        </section>
    @endforeach

    <section class="rounded-xl border border-gray-200 bg-white p-4" aria-labelledby="breakdown-pages" data-test="breakdown-pages">
        @include('admin.visits._card-heading', ['key' => 'pages', 'icon' => 'file-text'])
        @php($topViews = max(1, collect($overview['pages'])->max('total') ?? 1))
        <ul class="mt-3 space-y-2">
            @forelse ($overview['pages'] as $page)
                <li>
                    <div class="flex items-center justify-between gap-3 text-sm">
                        @include('admin.visits._value', ['breakdown' => 'pages', 'value' => $page['path']])
                        <span class="flex shrink-0 items-center gap-2 text-gray-600">
                            <span class="tabular-nums">{{ trans_choice('admin.visits.views_count', $page['total'], ['count' => $number($page['total'])]) }}</span>
                            <span class="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs" title="{{ __('admin.visits.time_on_page') }}">@svg('lucide-timer', 'h-3 w-3', ['aria-hidden' => 'true'])<span class="tabular-nums" dir="ltr">{{ $length($page['seconds']) }}</span></span>
                        </span>
                    </div>
                    <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-brand-500" style="width: {{ round($page['total'] * 100 / $topViews) }}%"></div></div>
                </li>
            @empty
                <li class="text-sm text-gray-500">—</li>
            @endforelse
        </ul>
    </section>
</div>

@include('admin.visits._ai-reads')

{{-- Each visit, newest first, with its pages. --}}
<section class="mt-6 overflow-hidden rounded-xl border border-gray-200 bg-white" aria-labelledby="visits-list-title" data-test="visits-list">
    <h2 id="visits-list-title" class="border-b border-gray-100 px-4 py-3 text-sm font-semibold">{{ __('admin.visits.list') }}</h2>
    @if ($recentVisits->isEmpty())
        <p class="px-4 py-6 text-sm text-gray-500">{{ __('admin.visits.none') }}</p>
    @else
        <ul class="divide-y divide-gray-100">
            @foreach ($recentVisits as $visit)
                <li data-test="visit">
                    <details class="group">
                        <summary class="flex cursor-pointer flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 text-sm hover:bg-gray-50">
                            <span class="w-28 shrink-0 text-xs text-gray-500" dir="ltr">{{ $visit->started_at->timezone(config('saas.business_timezone'))->format('Y-m-d H:i') }}</span>
                            <span class="inline-flex min-w-[8rem] items-center gap-1.5"><span class="country-code" aria-hidden="true">{{ $flag($visit->country) }}</span>{{ $countryName($visit->country) }}</span>
                            <span class="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs">{{ __('admin.visits.sources.'.$visit->source) }}@if ($visit->referrer_host) · <a href="{{ $visit->referrer ?: 'https://'.$visit->referrer_host }}" target="_blank" rel="noopener noreferrer" class="text-brand-700 hover:underline" dir="ltr" title="{{ $visit->referrer }}">{{ $visit->referrer_host }}</a>@elseif ($visit->utm_source) · <span dir="ltr" data-test="visit-utm-source">{{ $visit->utm_source }}</span>@endif @if ($visit->utm_campaign) · <span dir="ltr">{{ $visit->utm_campaign }}</span>@endif</span>
                            <span class="text-xs text-gray-600">{{ __('admin.visits.devices.'.$visit->device) }}@if ($visit->browser) · {{ $visit->browser }}@endif @if ($visit->os) · {{ $visit->os }}@endif · {{ strtoupper((string) $visit->locale) }}</span>
                            <span class="text-xs tabular-nums text-gray-600">{{ trans_choice('admin.visits.pages_count', $visit->page_views, ['count' => $visit->page_views]) }} · <span dir="ltr">{{ $length($visit->duration) }}</span></span>
                            <span @class(['rounded-full px-2 py-0.5 text-xs font-medium', 'bg-brand-100 text-brand-800' => $visit->returning, 'bg-accent/10 text-brand-800' => ! $visit->returning])>{{ __('admin.visits.visitor_kinds.'.($visit->returning ? 'returning' : 'new')) }}</span>
                            @if ($visit->user)
                                <a href="{{ route('admin.members.show', $visit->user) }}" class="text-xs font-medium text-brand-700 underline">{{ $visit->user->name }}</a>
                            @endif
                        </summary>
                        <ol class="space-y-1 border-t border-gray-100 bg-gray-50/60 px-6 py-3 text-xs">
                            @if ($visit->referrer)
                                <li class="flex min-w-0 items-center gap-1 text-gray-500">{{ __('admin.visits.came_from') }} <a href="{{ $visit->referrer }}" target="_blank" rel="noopener noreferrer" class="min-w-0 truncate font-mono text-brand-700 hover:underline" dir="ltr" title="{{ $visit->referrer }}">{{ $visit->referrer }}</a></li>
                            @endif
                            @foreach ($visit->pages as $page)
                                <li class="flex items-center gap-3"><span class="w-12 shrink-0 text-gray-500" dir="ltr">{{ $page->viewed_at->timezone(config('saas.business_timezone'))->format('H:i') }}</span><x-admin.page-link :path="$page->path" class="flex-1" /><span class="ms-auto shrink-0 tabular-nums text-gray-500" dir="ltr">{{ $length($page->seconds) }}</span></li>
                            @endforeach
                        </ol>
                    </details>
                </li>
            @endforeach
        </ul>
        <div class="border-t border-gray-100 px-4 py-3">{{ $recentVisits->links() }}</div>
    @endif
</section>
