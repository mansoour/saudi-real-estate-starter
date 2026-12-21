@php
    $field = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
    $tz = config('saas.business_timezone');
    $mapsKey = config('services.google_maps.key');
    $districts = $realEstate->districtsByCity();
    $withoutRooms = $realEstate->typesWithoutRooms();
    $amenities = old('amenities', $property->amenities ?? []);
    $title = $property->exists ? $property->localized('title') : __('properties.admin.create_'.$property->purpose);
@endphp
<x-layouts.admin :title="$title">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('admin.properties.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>
        @if ($property->exists)
            <p class="flex flex-wrap items-center gap-3 text-sm">
                <span class="font-mono text-gray-600" dir="ltr">{{ $property->reference() }}</span>
                @if ($property->isPublic())<a href="{{ $property->url() }}" target="_blank" rel="noopener" class="font-medium text-brand-700 underline">{{ __('properties.admin.view_on_site') }}</a>@endif
            </p>
        @endif
    </div>
    @if (session('status') && Lang::has('properties.admin.flash.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('properties.admin.flash.'.session('status')) }}</p>
    @endif

    <form method="POST" action="{{ $property->exists ? route('admin.properties.update', $property) : route('admin.properties.store') }}" class="mt-4 grid gap-6 lg:grid-cols-3" data-test="property-form"
          x-data="{ purpose: @js(old('purpose', $property->purpose)), type: @js(old('type', $property->type)), city: @js(old('city', $property->city)), district: @js(old('district', $property->district)), districts: @js($districts), withoutRooms: @js($withoutRooms) }">
        @csrf
        @if ($property->exists) @method('PUT') @endif

        <div class="space-y-6 lg:col-span-2">
            <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
                <h2 class="font-semibold">{{ __('properties.admin.sections.texts') }}</h2>
                <x-admin.language-tabs :hint="__('properties.admin.hints.languages')" :values="['title' => $property->title ?? [], 'description' => $property->description ?? [], 'address' => $property->address ?? []]" :fields="[
                    ['title', __('properties.admin.fields.title'), 'input', 200, 1],
                    ['description', __('properties.admin.fields.description'), 'textarea', 10000, 8],
                    ['address', __('properties.admin.fields.address'), 'input', 255, 1],
                ]" />
            </section>

            <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
                <h2 class="font-semibold">{{ __('properties.admin.sections.price') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-input-label for="price" :value="__('properties.admin.fields.price')" />
                        <x-text-input id="price" name="price" type="number" step="1" min="0" :value="old('price', $property->price !== null ? (float) $property->price : null)" required class="mt-1 block w-full" />
                        <x-input-error :messages="$errors->get('price')" class="mt-1" />
                    </div>
                    <div x-show="purpose === 'rent'" x-cloak>
                        <x-input-label for="rent_period" :value="__('properties.admin.fields.rent_period')" />
                        <select id="rent_period" name="rent_period" class="{{ $field }}" :disabled="purpose !== 'rent'">
                            @foreach (config('real_estate.rent_periods') as $period)
                                <option value="{{ $period }}" @selected(old('rent_period', $property->rent_period ?? 'yearly') === $period)>{{ __('properties.rent_periods.'.$period) }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('rent_period')" class="mt-1" />
                    </div>
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="negotiable" value="0"><input type="checkbox" name="negotiable" value="1" @checked(old('negotiable', $property->negotiable)) class="rounded border-gray-300"> {{ __('properties.admin.fields.negotiable') }}</label>
            </section>

            <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
                <h2 class="font-semibold">{{ __('properties.admin.sections.details') }}</h2>
                <div class="grid gap-4 sm:grid-cols-3">
                    @foreach ([['area', 'any', 1], ['bedrooms', 1, 0], ['bathrooms', 1, 0], ['living_rooms', 1, 0], ['floor', 1, -5], ['age_years', 1, 0], ['street_width', 1, 1], ['streets_count', 1, 1]] as [$name, $step, $min])
                        <div @if (in_array($name, ['bedrooms', 'living_rooms', 'floor'], true)) x-show="! withoutRooms.includes(type)" @endif>
                            <x-input-label :for="$name" :value="__('properties.admin.fields.'.$name)" />
                            <x-text-input :id="$name" :name="$name" type="number" :step="$step" :min="$min" :value="old($name, $property->{$name} !== null ? ($name === 'area' ? (float) $property->area : $property->{$name}) : null)" class="mt-1 block w-full" />
                            <x-input-error :messages="$errors->get($name)" class="mt-1" />
                        </div>
                    @endforeach
                    @foreach (['usage' => 'usages', 'condition' => 'conditions', 'facing' => 'facings', 'furnishing' => 'furnishing'] as $name => $list)
                        <div>
                            <x-input-label :for="$name" :value="__('properties.admin.fields.'.$name)" />
                            <select id="{{ $name }}" name="{{ $name }}" class="{{ $field }}">
                                <option value="">{{ __('properties.admin.fields.not_set') }}</option>
                                @foreach (config('real_estate.'.$list) as $option)
                                    <option value="{{ $option }}" @selected(old($name, $property->{$name}) === $option)>{{ __('properties.'.$list.'.'.$option) }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="space-y-3 rounded-2xl border border-gray-200 bg-white p-5" data-test="property-utilities">
                <h2 class="font-semibold">{{ __('properties.admin.sections.utilities') }}</h2>
                <div class="grid gap-2 sm:grid-cols-3">
                    @foreach (config('real_estate.utilities') as $utility)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="utilities[]" value="{{ $utility }}" @checked(in_array($utility, (array) old('utilities', $property->utilities ?? []), true)) class="rounded border-gray-300"> {{ __('properties.utilities.'.$utility) }}</label>
                    @endforeach
                </div>
            </section>

            <section class="space-y-3 rounded-2xl border border-gray-200 bg-white p-5">
                <h2 class="font-semibold">{{ __('properties.admin.sections.amenities') }}</h2>
                <div class="grid gap-2 sm:grid-cols-3">
                    @foreach (config('real_estate.amenities') as $amenity)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="amenities[]" value="{{ $amenity }}" @checked(in_array($amenity, (array) $amenities, true)) class="rounded border-gray-300"> {{ __('properties.amenities.'.$amenity) }}</label>
                    @endforeach
                </div>
            </section>

            <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5" data-test="property-location">
                <h2 class="font-semibold">{{ __('properties.admin.sections.location') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-input-label for="city" :value="__('properties.admin.fields.city')" />
                        <select id="city" name="city" class="{{ $field }}" x-model="city" @change="district = ''" required>
                            @foreach ($realEstate->cityCodes() as $city)
                                <option value="{{ $city }}" @selected(old('city', $property->city) === $city)>{{ $realEstate->cityName($city) }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('city')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="district" :value="__('properties.admin.fields.district')" />
                        <select id="district" name="district" class="{{ $field }}" x-model="district">
                            <option value="">{{ __('properties.admin.fields.no_district') }}</option>
                            <template x-for="item in (districts[city] || [])" :key="city + item.code">
                                <option :value="item.code" x-text="item.name" :selected="item.code === district"></option>
                            </template>
                        </select>
                        <x-input-error :messages="$errors->get('district')" class="mt-1" />
                    </div>
                </div>

                <div x-data="locationPicker(@js(['key' => (string) $mapsKey, 'lat' => (string) old('latitude', $property->latitude !== null ? (float) $property->latitude : ''), 'lng' => (string) old('longitude', $property->longitude !== null ? (float) $property->longitude : ''), 'center' => config('real_estate.map_center')]))">
                    <p class="text-xs text-gray-500">{{ $mapsKey ? __('properties.admin.hints.location') : __('properties.admin.hints.location_no_map') }}</p>
                    @if ($mapsKey)
                        <div x-ref="canvas" class="mt-2 h-72 w-full overflow-hidden rounded-xl border border-gray-200 bg-gray-100" data-test="location-picker"></div>
                    @endif
                    <div class="mt-3 grid gap-4 sm:grid-cols-2">
                        <div>
                            <x-input-label for="latitude" :value="__('properties.admin.fields.latitude')" />
                            <input id="latitude" name="latitude" type="text" inputmode="decimal" dir="ltr" x-model="lat" value="{{ old('latitude', $property->latitude !== null ? (float) $property->latitude : '') }}" class="{{ $field }}">
                            <x-input-error :messages="$errors->get('latitude')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="longitude" :value="__('properties.admin.fields.longitude')" />
                            <input id="longitude" name="longitude" type="text" inputmode="decimal" dir="ltr" x-model="lng" value="{{ old('longitude', $property->longitude !== null ? (float) $property->longitude : '') }}" class="{{ $field }}">
                            <x-input-error :messages="$errors->get('longitude')" class="mt-1" />
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <div class="space-y-6">
            <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
                <h2 class="font-semibold">{{ __('properties.admin.sections.listing') }}</h2>
                <div>
                    <x-input-label for="status" :value="__('properties.admin.fields.status')" />
                    <select id="status" name="status" class="{{ $field }}">
                        @foreach (config('real_estate.statuses') as $status)
                            <option value="{{ $status }}" @selected(old('status', $property->status) === $status)>{{ __('properties.statuses.'.$status) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="purpose" :value="__('properties.admin.fields.purpose')" />
                    <select id="purpose" name="purpose" class="{{ $field }}" x-model="purpose">
                        @foreach (config('real_estate.purposes') as $purpose)
                            <option value="{{ $purpose }}" @selected(old('purpose', $property->purpose) === $purpose)>{{ __('properties.purposes.'.$purpose) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="type" :value="__('properties.admin.fields.type')" />
                    <select id="type" name="type" class="{{ $field }}" x-model="type">
                        @foreach (array_keys($realEstate->types()) as $type)
                            <option value="{{ $type }}" @selected(old('type', $property->type) === $type)>{{ $realEstate->typeName($type) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <x-input-label for="ad_license" :value="__('properties.admin.fields.ad_license')" />
                    <x-text-input id="ad_license" name="ad_license" :value="old('ad_license', $property->ad_license)" dir="ltr" maxlength="40" class="mt-1 block w-full" />
                    <p class="mt-1 text-xs text-gray-500">{{ __('properties.admin.hints.ad_license') }}</p>
                    <x-input-error :messages="$errors->get('ad_license')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="ad_license_expires_on" :value="__('properties.admin.fields.ad_license_expires_on')" />
                    <x-text-input id="ad_license_expires_on" name="ad_license_expires_on" type="date" :value="old('ad_license_expires_on', $property->ad_license_expires_on?->format('Y-m-d'))" class="mt-1 block w-full" />
                    @if ($state = $property->adLicenseState())
                        <p @class(['mt-1 text-xs font-medium', 'text-red-700' => $state === 'expired', 'text-amber-700' => $state === 'expiring', 'text-green-700' => $state === 'valid']) data-test="ad-license-state">{{ __('properties.admin.ad_license_states.'.$state) }}</p>
                    @endif
                    <p class="mt-1 text-xs text-gray-500">{{ __('properties.admin.hints.ad_license_expires_on') }} <a href="https://eservicesredp.rega.gov.sa/en/e-services" target="_blank" rel="noopener noreferrer" class="text-brand-700 underline">{{ __('properties.admin.verify_rega') }}</a></p>
                    <x-input-error :messages="$errors->get('ad_license_expires_on')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="fal_licence" :value="__('properties.admin.fields.fal_licence')" />
                    <x-text-input id="fal_licence" name="fal_licence" :value="old('fal_licence', $property->fal_licence)" dir="ltr" inputmode="numeric" maxlength="15" class="mt-1 block w-full" :placeholder="app(\App\Settings\SettingsService::class)->get('contact.fal_licence')" />
                    <p class="mt-1 text-xs text-gray-500">{{ __('properties.admin.hints.fal_licence') }}</p>
                    <x-input-error :messages="$errors->get('fal_licence')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="published_at" :value="__('properties.admin.fields.published_at')" />
                    <x-text-input id="published_at" name="published_at" type="datetime-local" :value="old('published_at', $property->published_at?->timezone($tz)->format('Y-m-d\TH:i'))" class="mt-1 block w-full" />
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_featured" value="0"><input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $property->is_featured)) class="rounded border-gray-300"> {{ __('properties.admin.fields.is_featured') }}</label>
                <x-primary-button class="w-full justify-center">{{ __('ui.actions.save') }}</x-primary-button>
            </section>
        </div>
    </form>

    {{-- Pictures: once the property is saved. --}}
    <section id="images" class="mt-6 space-y-4 rounded-2xl border border-gray-200 bg-white p-5" data-test="property-images">
        <h2 class="font-semibold">{{ __('properties.admin.sections.images') }}</h2>
        @if (! $property->exists)
            <p class="text-sm text-gray-600">{{ __('properties.admin.hints.images_after_save') }}</p>
        @else
            <p class="text-sm text-gray-600">{{ __('properties.admin.hints.images') }}</p>
            @if ($property->images->isNotEmpty())
                <ul class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
                    @foreach ($property->images as $image)
                        <li class="space-y-1 rounded-xl border border-gray-200 p-2" data-test="property-image">
                            <img src="{{ $image->url(480) }}" alt="" class="aspect-[4/3] w-full rounded-lg object-cover">
                            <p class="text-xs text-gray-500">{{ $loop->first ? __('properties.admin.cover') : __('properties.admin.picture', ['number' => $loop->iteration]) }}</p>
                            <div class="flex flex-wrap gap-2 text-xs">
                                @unless ($loop->first)
                                    <form method="POST" action="{{ route('admin.properties.images.sort', $property) }}">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="order[]" value="{{ $image->id }}">
                                        @foreach ($property->images->where('id', '!=', $image->id) as $other)<input type="hidden" name="order[]" value="{{ $other->id }}">@endforeach
                                        <button type="submit" class="text-brand-700 underline">{{ __('properties.admin.make_cover') }}</button>
                                    </form>
                                @endunless
                                <form method="POST" action="{{ route('admin.properties.images.destroy', [$property, $image]) }}">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-red-700 underline">{{ __('properties.admin.remove') }}</button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
            <form method="POST" action="{{ route('admin.properties.images.store', $property) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3 border-t border-gray-100 pt-4">
                @csrf
                <div>
                    <x-input-label for="images" :value="__('properties.admin.add_pictures')" />
                    <input id="images" name="images[]" type="file" multiple accept="image/jpeg,image/png,image/webp" required class="mt-1 block text-sm">
                    <x-input-error :messages="$errors->get('images')" class="mt-1" />
                    <x-input-error :messages="$errors->get('images.*')" class="mt-1" />
                </div>
                <x-primary-button>{{ __('properties.admin.upload') }}</x-primary-button>
            </form>
        @endif
    </section>

    @if ($property->exists)
        <form method="POST" action="{{ route('admin.properties.destroy', $property) }}" class="mt-6" onsubmit="return confirm(@js(__('properties.admin.delete_confirm')))">
            @csrf @method('DELETE')
            <button type="submit" class="text-sm text-red-700 underline">{{ __('properties.admin.delete') }}</button>
        </form>
    @endif
</x-layouts.admin>
