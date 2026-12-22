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

    <div id="visits-overview" class="mt-6 space-y-6">
        @include('admin.visits._filters', ['tab' => 'overview'])
        @include('admin.visits._overview')
    </div>
</x-layouts.admin>
