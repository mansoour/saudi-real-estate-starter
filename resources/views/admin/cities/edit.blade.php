<x-layouts.admin :title="$city->localized('name')">
    <a href="{{ route('admin.cities.index') }}" class="inline-flex items-center gap-1 text-sm font-medium text-brand-700 hover:underline">@svg('lucide-arrow-left', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true']) {{ __('places.admin.all_cities') }}</a>
    @include('admin.cities._status')

    <form method="POST" action="{{ route('admin.cities.update', $city) }}" enctype="multipart/form-data" class="mt-4 space-y-5 rounded-lg border border-gray-200 bg-white p-5" data-test="city-form">
        @csrf
        @method('PUT')
        <p class="text-sm text-gray-500">{{ __('places.admin.code') }}: <span class="font-mono" dir="ltr">{{ $city->code }}</span>@if (Route::has('cities.show')) · <a href="{{ route('cities.show', $city->code) }}" target="_blank" rel="noopener" class="text-brand-700 underline">{{ __('places.admin.view_page') }}</a>@endif</p>
        @include('admin.cities._fields', ['item' => $city, 'prefix' => 'city'])
        <x-admin.localized-field name="description" :label="__('places.admin.description')" :value="$city->description ?? []" textarea :rows="3" :hint="__('places.admin.description_hint')" />
        <fieldset class="space-y-2">
            <legend class="text-sm font-medium text-gray-700">{{ __('places.admin.image') }}</legend>
            <p class="text-xs text-gray-500">{{ __('places.admin.image_hint') }}</p>
            @if ($city->image_path)
                <img src="{{ route('media.city', $city) }}?w=480" alt="" class="h-32 rounded-lg object-cover">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remove_image" value="1" class="rounded border-gray-300"> {{ __('places.admin.remove_image') }}</label>
            @endif
            <input type="file" name="image" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm">
        </fieldset>
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <x-input-label for="latitude" :value="__('properties.admin.fields.latitude')" />
                <input id="latitude" name="latitude" type="text" inputmode="decimal" dir="ltr" value="{{ old('latitude', $city->latitude) }}" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
            </div>
            <div>
                <x-input-label for="longitude" :value="__('properties.admin.fields.longitude')" />
                <input id="longitude" name="longitude" type="text" inputmode="decimal" dir="ltr" value="{{ old('longitude', $city->longitude) }}" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
            </div>
        </div>
        <p class="text-xs text-gray-500">{{ __('places.admin.center_hint') }}</p>
        <x-primary-button>{{ __('places.admin.save') }}</x-primary-button>
    </form>

    <section id="districts" class="mt-8 scroll-mt-24" aria-labelledby="districts-title">
        <h2 id="districts-title" class="font-semibold text-gray-900">{{ __('places.admin.districts') }}</h2>
        <ul class="mt-3 divide-y divide-gray-100 overflow-hidden rounded-lg border border-gray-200 bg-white" data-test="district-list">
            @forelse ($districts as $district)
                <li class="px-4 py-3" x-data="{ open: false }" data-test="district-row">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-medium text-gray-900">{{ $district->localized('name') }} <span class="ms-1 font-mono text-xs text-gray-400" dir="ltr">{{ $district->code }}</span></p>
                            <p class="text-xs text-gray-500">{{ trans_choice('places.admin.used_by', $usage[$district->id], ['count' => $usage[$district->id]]) }}</p>
                        </div>
                        <div class="flex items-center gap-2 text-xs">
                            <span @class(['rounded-full px-2 py-0.5 font-medium', 'bg-green-50 text-green-700' => $district->is_active, 'bg-gray-100 text-gray-600' => ! $district->is_active])>{{ $district->is_active ? __('places.admin.shown') : __('places.admin.hidden') }}</span>
                            <button type="button" class="rounded-md px-2 py-1 text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50" @click="open = ! open" :aria-expanded="open.toString()">{{ __('admin.common.edit') }}</button>
                            @if ($usage[$district->id] === 0)
                                <form method="POST" action="{{ route('admin.districts.destroy', $district) }}" onsubmit="return confirm(@js(__('places.admin.delete_confirm')))">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-md px-2 py-1 text-red-700 ring-1 ring-gray-200 hover:bg-red-50">{{ __('admin.common.delete') }}</button>
                                </form>
                            @endif
                        </div>
                    </div>
                    <form method="POST" action="{{ route('admin.districts.update', $district) }}" class="mt-3 rounded-lg bg-gray-50 p-4" x-show="open" x-cloak>
                        @csrf
                        @method('PUT')
                        @include('admin.cities._fields', ['item' => $district, 'prefix' => 'district-'.$district->id])
                        <x-primary-button class="mt-3">{{ __('places.admin.save') }}</x-primary-button>
                    </form>
                </li>
            @empty
                <li class="px-4 py-6 text-center text-sm text-gray-500">{{ __('places.admin.no_districts') }}</li>
            @endforelse
        </ul>
        <form method="POST" action="{{ route('admin.cities.districts.store', $city) }}" class="mt-4 rounded-lg border border-gray-200 bg-white p-5" data-test="district-create">
            @csrf
            <h3 class="mb-3 font-semibold text-gray-900">{{ __('places.admin.add_district') }}</h3>
            @include('admin.cities._fields', ['item' => null, 'prefix' => 'new-district'])
            <x-primary-button class="mt-3">{{ __('places.admin.add') }}</x-primary-button>
        </form>
    </section>

    @if ($city->usage() === 0 && $districts->every(fn ($d) => $usage[$d->id] === 0))
        <form method="POST" action="{{ route('admin.cities.destroy', $city) }}" class="mt-8" onsubmit="return confirm(@js(__('places.admin.delete_city_confirm')))">
            @csrf
            @method('DELETE')
            <button type="submit" class="text-sm font-medium text-red-700 underline">{{ __('places.admin.delete_city') }}</button>
        </form>
    @endif
</x-layouts.admin>
