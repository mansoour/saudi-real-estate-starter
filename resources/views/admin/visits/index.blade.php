<x-layouts.admin :title="__('admin.visits.title')">
    <x-admin.section-tabs section="insights" />
    @php
        // Western digits, as across the site.
        $number = fn (int|float $value) => \Illuminate\Support\Number::format($value, maxPrecision: 1, locale: 'en');
        // Lengths as m:ss (or h:mm:ss), the same in both languages.
        $length = fn (int $seconds) => $seconds >= 3600 ? sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60) : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
        $flag = fn (?string $code) => $code ? strtoupper($code) : '—';
        $countryName = fn (?string $code) => $code ? \App\Support\Countries::name($code) : __('admin.visits.unknown');
    @endphp
    <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.visits.intro') }}</p>

    <x-admin.tabs id="visits" :label="__('admin.visits.title')" :tabs="[
        'overview' => ['label' => __('admin.visits.tabs.overview'), 'icon' => 'chart-no-axes-combined'],
        'live' => ['label' => __('admin.visits.tabs.live'), 'icon' => 'radio', 'badge' => $counts['online'] ? $number($counts['online']) : null],
        'journeys' => ['label' => __('admin.visits.tabs.journeys'), 'icon' => 'footprints', 'badge' => $journeyStats['started'] ? $number($journeyStats['started']) : null],
    ]">
        <x-admin.tab-panel name="overview">
            @include('admin.visits._filters', ['tab' => 'overview'])
            @include('admin.visits._overview')
        </x-admin.tab-panel>

        <x-admin.tab-panel name="live">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="max-w-2xl text-sm text-gray-600">{{ __('admin.live.intro') }}</p>
                <p class="inline-flex items-center gap-2 text-xs text-gray-500" aria-live="polite">
                    <span class="relative flex h-2.5 w-2.5"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-green-400 opacity-75"></span><span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-green-500"></span></span>
                    {{ __('admin.live.refreshing') }}
                </p>
            </div>
            @unless ($enabled)
                <p class="mt-4 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800">{{ __('admin.live.off') }} <a href="{{ route('admin.settings.edit') }}#settings-engagement" class="font-medium underline">{{ __('admin.live.settings') }}</a></p>
            @endunless
            <div class="mt-6" x-data="{ refresh() { fetch(@js(route('admin.live.index', ['fragment' => 1])), { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(r => r.ok ? r.text() : null).then(html => { if (html) { this.$refs.list.innerHTML = html; } }).catch(() => {}); } }"
                 x-init="setInterval(() => refresh(), 10000)" x-ref="list">
                @include('admin.live._visitors')
            </div>
        </x-admin.tab-panel>

        <x-admin.tab-panel name="journeys">
            @include('admin.visits._filters', ['tab' => 'journeys'])
            @include('admin.visits._journeys')
        </x-admin.tab-panel>
    </x-admin.tabs>
</x-layouts.admin>
