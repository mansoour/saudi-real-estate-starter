{{-- The period and filters, shared by the overview and the start journey. Expects $filters, $countries, $locales, $tab. --}}
<form method="GET" action="{{ route('admin.visits.index') }}#visits-{{ $tab }}" class="rounded-xl border border-gray-200 bg-white p-4" x-data="{ period: @js($filters['period']) }" data-test="visits-filters-{{ $tab }}">
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7">
        <div>
            <x-input-label :for="'period-'.$tab" :value="__('admin.visits.filters.period')" />
            <select id="period-{{ $tab }}" name="period" x-model="period" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                @foreach (\App\Services\Analytics\VisitReport::PERIODS as $period)
                    <option value="{{ $period }}" @selected($filters['period'] === $period)>{{ __('admin.visits.periods.'.$period) }}</option>
                @endforeach
            </select>
        </div>
        <div x-show="period === 'custom'" x-cloak>
            <x-input-label :for="'from-'.$tab" :value="__('admin.visits.filters.from')" />
            <input id="from-{{ $tab }}" type="date" name="from" value="{{ $filters['from'] }}" class="mt-1 block w-full rounded-md border-gray-300 text-sm" :disabled="period !== 'custom'">
        </div>
        <div x-show="period === 'custom'" x-cloak>
            <x-input-label :for="'to-'.$tab" :value="__('admin.visits.filters.to')" />
            <input id="to-{{ $tab }}" type="date" name="to" value="{{ $filters['to'] }}" class="mt-1 block w-full rounded-md border-gray-300 text-sm" :disabled="period !== 'custom'">
        </div>
        <div>
            <x-input-label :for="'country-'.$tab" :value="__('admin.visits.filters.country')" />
            <select id="country-{{ $tab }}" name="country" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                <option value="">{{ __('admin.visits.filters.any') }}</option>
                @foreach ($countries as $code)
                    <option value="{{ $code }}" @selected($filters['country'] === $code)>{{ \App\Support\Countries::name($code) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label :for="'device-'.$tab" :value="__('admin.visits.filters.device')" />
            <select id="device-{{ $tab }}" name="device" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                <option value="">{{ __('admin.visits.filters.any') }}</option>
                @foreach (\App\Models\AnalyticsSession::DEVICES as $device)
                    <option value="{{ $device }}" @selected($filters['device'] === $device)>{{ __('admin.visits.devices.'.$device) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label :for="'source-'.$tab" :value="__('admin.visits.filters.source')" />
            <select id="source-{{ $tab }}" name="source" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                <option value="">{{ __('admin.visits.filters.any') }}</option>
                @foreach (\App\Models\AnalyticsSession::SOURCES as $source)
                    <option value="{{ $source }}" @selected($filters['source'] === $source)>{{ __('admin.visits.sources.'.$source) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label :for="'locale-'.$tab" :value="__('admin.visits.filters.locale')" />
            <select id="locale-{{ $tab }}" name="locale" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                <option value="">{{ __('admin.visits.filters.any') }}</option>
                @foreach ($locales as $locale)
                    <option value="{{ $locale }}" @selected($filters['locale'] === $locale)>{{ strtoupper($locale) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label :for="'visitor-'.$tab" :value="__('admin.visits.filters.visitor')" />
            <select id="visitor-{{ $tab }}" name="visitor" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                <option value="">{{ __('admin.visits.filters.any') }}</option>
                @foreach (['new', 'returning'] as $kind)
                    <option value="{{ $kind }}" @selected($filters['visitor'] === $kind)>{{ __('admin.visits.visitor_kinds.'.$kind) }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="mt-3 flex flex-wrap items-center gap-2">
        <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-on-primary hover:bg-brand-700">{{ __('admin.visits.filters.apply') }}</button>
        <a href="{{ route('admin.visits.index') }}#visits-{{ $tab }}" class="rounded-md px-3 py-2 text-sm text-gray-600 hover:bg-gray-50">{{ __('admin.visits.filters.reset') }}</a>
    </div>
</form>
