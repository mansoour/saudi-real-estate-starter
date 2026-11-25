<x-layouts.admin :title="__('admin.campaign_links.title')">
    <x-admin.section-tabs section="marketing" />
    @php
        $money = fn (float $amount) => \App\Billing\PlanPresenter::amount($amount, 'SAR');
        $rate = fn (int $part, int $whole) => $whole > 0 ? round($part / $whole * 100, 1).'%' : '—';
        $copy = fn (string $text) => 'navigator.clipboard?.writeText('.\Illuminate\Support\Js::from($text).'); copied = true; setTimeout(() => copied = false, 1500)';
    @endphp

    <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.campaign_links.intro') }}</p>

    @if (session('status') && Lang::has('admin.campaign_links.status.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.campaign_links.status.'.session('status')) }}</p>
    @endif

    {{-- What the links brought in the period chosen. --}}
    <x-admin.stats class="mt-4" data-test="campaign-totals" :items="[
        ['label' => __('admin.campaign_links.stats.clicks'), 'value' => number_format($totals['clicks']), 'icon' => 'mouse-pointer-click', 'tone' => 'brand'],
        ['label' => __('admin.campaign_links.stats.visits'), 'value' => number_format($totals['visits']), 'icon' => 'eye', 'tone' => 'accent'],
        ['label' => __('admin.campaign_links.stats.signups', ['rate' => $rate($totals['signups'], $totals['visitors'])]), 'value' => number_format($totals['signups']), 'icon' => 'user-plus', 'tone' => 'accent'],
        ['label' => __('admin.campaign_links.stats.paid', ['revenue' => $money($totals['revenue'])]), 'value' => number_format($totals['paid']), 'icon' => 'badge-dollar-sign', 'tone' => 'brand'],
    ]" />
    <p class="mt-2 text-xs text-gray-500">{{ __('admin.campaign_links.clicks_note') }}</p>

    <form method="GET" action="{{ route('admin.campaign-links.index') }}" class="mt-6 flex flex-wrap items-end gap-2 text-sm" data-test="campaign-filters">
        <select name="days" class="rounded-md border-gray-300 text-sm" aria-label="{{ __('admin.campaign_links.filters.days') }}">
            @foreach (\App\Http\Controllers\Admin\CampaignLinkController::DAYS as $days)
                <option value="{{ $days }}" @selected($filters['days'] === $days)>{{ __('admin.campaign_links.filters.last_days', ['days' => $days]) }}</option>
            @endforeach
        </select>
        <select name="source" class="rounded-md border-gray-300 text-sm" aria-label="{{ __('admin.campaign_links.filters.source') }}">
            <option value="">{{ __('admin.campaign_links.filters.every_source') }}</option>
            @foreach (\App\Models\CampaignLink::SOURCES as $source)
                <option value="{{ $source }}" @selected($filters['source'] === $source)>{{ __('admin.campaign_links.sources.'.$source) }}</option>
            @endforeach
        </select>
        <input type="search" name="search" value="{{ $filters['search'] }}" placeholder="{{ __('admin.campaign_links.filters.search') }}" class="min-w-[12rem] grow rounded-md border-gray-300 text-sm">
        <x-primary-button>{{ __('admin.campaign_links.filters.apply') }}</x-primary-button>
    </form>

    {{-- A new link. --}}
    <details class="mt-4 rounded-xl border border-gray-200 bg-white" @if ($errors->any() && ! old('link_id')) open @endif data-test="campaign-new">
        <summary class="cursor-pointer px-4 py-3 text-sm font-semibold">@svg('lucide-plus', 'me-1 inline h-4 w-4', ['aria-hidden' => 'true']){{ __('admin.campaign_links.new') }}</summary>
        <div class="border-t border-gray-100 p-4">
            @include('admin.campaign-links._form', ['link' => new \App\Models\CampaignLink(['destination' => '/', 'medium' => 'social', 'is_active' => true])])
        </div>
    </details>

    {{-- Each link: where it leads, its addresses to share, and what it brought. --}}
    <div class="mt-4 overflow-x-auto rounded-xl border border-gray-200 bg-white">
        <table class="w-full min-w-[60rem] text-sm" data-test="campaign-links">
            <thead class="bg-gray-50 text-xs text-gray-500">
                <tr>
                    <th scope="col" class="px-3 py-2 text-start">{{ __('admin.campaign_links.columns.link') }}</th>
                    @foreach (['clicks', 'visits', 'visitors', 'signups', 'checkouts', 'paid', 'revenue'] as $column)
                        <th scope="col" class="px-3 py-2 text-end">{{ __('admin.campaign_links.columns.'.$column) }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($links as $link)
                    @php($row = $stats[$link->id])
                    <tr @class(['align-top', 'opacity-60' => ! $link->is_active]) data-test="campaign-link">
                        <td class="px-3 py-3">
                            <p class="font-semibold text-gray-900" dir="auto">{{ $link->name }}@unless ($link->is_active) <span class="ms-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-normal text-gray-600">{{ __('admin.campaign_links.inactive') }}</span>@endunless</p>
                            <p class="mt-0.5 text-xs text-gray-500"><span class="font-mono" dir="ltr">{{ $link->source }} · {{ $link->medium }} · {{ $link->campaign }}</span> > <span dir="ltr">{{ $link->destination }}</span></p>
                            <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                                @foreach (['short' => $link->shortUrl(), 'full' => $link->trackedUrl()] as $kind => $address)
                                    <button type="button" x-data="{ copied: false }" @click="{{ $copy($address) }}" class="inline-flex items-center gap-1 rounded-md bg-gray-100 px-2 py-1 font-medium text-gray-700 hover:bg-gray-200" title="{{ $address }}" data-test="campaign-copy-{{ $kind }}">
                                        @svg('lucide-copy', 'h-3.5 w-3.5', ['aria-hidden' => 'true'])<span x-text="copied ? @js(__('admin.campaign_links.copied')) : @js(__('admin.campaign_links.copy_'.$kind))">{{ __('admin.campaign_links.copy_'.$kind) }}</span>
                                    </button>
                                @endforeach
                                <span class="font-mono text-gray-500" dir="ltr">{{ str_replace(['https://', 'http://'], '', $link->shortUrl()) }}</span>
                            </div>
                            <details class="mt-2" @if (old('link_id') == $link->id) open @endif>
                                <summary class="cursor-pointer text-xs font-medium text-brand-700">{{ __('admin.campaign_links.edit') }}</summary>
                                <div class="mt-2 rounded-lg border border-gray-200 bg-gray-50 p-3">
                                    @include('admin.campaign-links._form', ['link' => $link])
                                    <form method="POST" action="{{ route('admin.campaign-links.destroy', $link) }}" class="mt-3" onsubmit="return confirm(@js(__('admin.campaign_links.delete_confirm')))">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-xs text-red-700 underline">{{ __('admin.campaign_links.delete') }}</button>
                                    </form>
                                </div>
                            </details>
                        </td>
                        <td class="px-3 py-3 text-end tabular-nums">{{ number_format($link->clicks) }}</td>
                        <td class="px-3 py-3 text-end tabular-nums">{{ number_format($row['visits']) }}</td>
                        <td class="px-3 py-3 text-end tabular-nums">{{ number_format($row['visitors']) }}</td>
                        <td class="px-3 py-3 text-end tabular-nums">{{ number_format($row['signups']) }}<span class="block text-xs text-gray-500">{{ $rate($row['signups'], $row['visitors']) }}</span></td>
                        <td class="px-3 py-3 text-end tabular-nums">{{ number_format($row['checkouts']) }}</td>
                        <td class="px-3 py-3 text-end tabular-nums">{{ number_format($row['paid']) }}</td>
                        <td class="px-3 py-3 text-end tabular-nums">{{ $money($row['revenue']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-3 py-6 text-center text-gray-500">{{ __('admin.campaign_links.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- By platform, every tagged visit included (links here, tags typed by hand, apps' own tags). --}}
    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="rounded-xl border border-gray-200 bg-white p-4" data-test="campaign-sources">
            <h2 class="font-semibold text-gray-900">{{ __('admin.campaign_links.by_source') }}</h2>
            <table class="mt-3 w-full text-sm">
                <thead class="text-xs text-gray-500"><tr><th class="py-1 text-start">{{ __('admin.campaign_links.columns.source') }}</th><th class="py-1 text-end">{{ __('admin.campaign_links.columns.visits') }}</th><th class="py-1 text-end">{{ __('admin.campaign_links.columns.signups') }}</th><th class="py-1 text-end">{{ __('admin.campaign_links.columns.paid') }}</th><th class="py-1 text-end">{{ __('admin.campaign_links.columns.revenue') }}</th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($sources as $source => $row)
                        <tr><td class="py-1.5 font-mono" dir="ltr">{{ $source }}</td><td class="py-1.5 text-end tabular-nums">{{ number_format($row['visits']) }}</td><td class="py-1.5 text-end tabular-nums">{{ number_format($row['signups']) }}</td><td class="py-1.5 text-end tabular-nums">{{ number_format($row['paid']) }}</td><td class="py-1.5 text-end tabular-nums">{{ $money($row['revenue']) }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="py-3 text-gray-500">{{ __('admin.campaign_links.no_visits') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
        <section class="rounded-xl border border-gray-200 bg-white p-4" data-test="campaign-others">
            <h2 class="font-semibold text-gray-900">{{ __('admin.campaign_links.others') }}</h2>
            <p class="mt-1 text-xs text-gray-500">{{ __('admin.campaign_links.others_hint') }}</p>
            <ul class="mt-3 divide-y divide-gray-100 text-sm">
                @forelse (collect($others)->sortByDesc('visits')->take(15) as $tags => $row)
                    <li class="flex items-center justify-between gap-3 py-1.5"><span class="font-mono text-xs" dir="ltr">{{ str_replace('|', ' · ', $tags) }}</span><span class="tabular-nums">{{ number_format($row['visits']) }}</span></li>
                @empty
                    <li class="py-3 text-gray-500">{{ __('admin.campaign_links.no_visits') }}</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-layouts.admin>
