<x-layouts.admin :title="__('places.admin.cities_title')">
    <p class="max-w-3xl text-sm text-gray-600">{{ __('places.admin.cities_intro') }}</p>
    @include('admin.cities._status')

    <ul class="mt-6 divide-y divide-gray-100 overflow-hidden rounded-lg border border-gray-200 bg-white" data-test="city-list">
        @foreach ($cities as $city)
            <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3" data-test="city-row">
                <div class="min-w-0">
                    <p class="font-medium text-gray-900"><a href="{{ route('admin.cities.edit', $city) }}" class="hover:underline">{{ $city->localized('name') }}</a> <span class="ms-1 font-mono text-xs text-gray-400" dir="ltr">{{ $city->code }}</span></p>
                    <p class="text-xs text-gray-500">{{ trans_choice('places.admin.districts_count', $city->districts_count, ['count' => $city->districts_count]) }} · {{ trans_choice('places.admin.used_by', $usage[$city->id], ['count' => $usage[$city->id]]) }}</p>
                </div>
                <div class="flex items-center gap-2 text-xs">
                    <span @class(['rounded-full px-2 py-0.5 font-medium', 'bg-green-50 text-green-700' => $city->is_active, 'bg-gray-100 text-gray-600' => ! $city->is_active])>{{ $city->is_active ? __('places.admin.shown') : __('places.admin.hidden') }}</span>
                    <a href="{{ route('admin.cities.edit', $city) }}" class="rounded-md px-2 py-1 text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('admin.common.edit') }}</a>
                </div>
            </li>
        @endforeach
    </ul>

    <form method="POST" action="{{ route('admin.cities.store') }}" class="mt-6 rounded-lg border border-gray-200 bg-white p-5" data-test="city-create">
        @csrf
        <h2 class="mb-3 font-semibold text-gray-900">{{ __('places.admin.add_city') }}</h2>
        @include('admin.cities._fields', ['item' => null, 'prefix' => 'new-city'])
        <p class="mt-2 text-xs text-gray-500">{{ __('places.admin.code_hint') }}</p>
        <x-primary-button class="mt-3">{{ __('places.admin.add') }}</x-primary-button>
    </form>
</x-layouts.admin>
