{{-- "Request a property", "List your property" and "Valuation request": what the visitor wants or has, then how to reach them, in numbered cards; beside them the price of a paid form (with its one button that opens the payment page) and what happens next. Listing a property asks for everything staff enter for a property (Admin > Properties): the property, its details and price, amenities and utilities, licences and pictures. --}}
@php
    $sitePages = app(\App\Support\SitePages::class);
    $title = $sitePages->title($page, __("requests.{$kind}.title"));
    $field = 'form-field';
    $label = 'form-label';
    $blocked = $form['requires_login'] && ! auth()->check();
    $charges = $form['payment_mode'] !== 'none' && ($form['payment_amount'] ?? 0) > 0;
    $districts = $realEstate->districtsByCity();
    $has = fn (string $name) => in_array($name, \App\Services\Properties\PropertyRequests::DETAILS[$kind], true);
    $listing = $kind === 'listing';
    $icon = ['wanted' => 'search', 'listing' => 'house-plus', 'valuation' => 'calculator'][$kind];
    $optional = '<span class="form-optional">'.e(__('requests.optional')).'</span>';
    // A number field: [name, label key, min, step].
    $numbers = array_values(array_filter([
        $has('budget_min') ? ['budget_min', 'requests.fields.budget_min', 0, 1000] : null,
        $has('budget_max') ? ['budget_max', 'requests.fields.budget_max', 0, 1000] : null,
        $has('area_min') ? ['area_min', 'requests.fields.area_min', 0, 1] : null,
        $has('area') ? ['area', 'requests.fields.area', 1, 1] : null,
        $has('bedrooms') ? ['bedrooms', $kind === 'wanted' ? 'requests.fields.bedrooms_min' : 'requests.fields.bedrooms', 0, 1] : null,
        $has('bathrooms') ? ['bathrooms', 'requests.fields.bathrooms', 0, 1] : null,
        $has('living_rooms') ? ['living_rooms', 'properties.admin.fields.living_rooms', 0, 1] : null,
        $has('floor') ? ['floor', 'properties.admin.fields.floor', -5, 1] : null,
        $has('age_years') ? ['age_years', 'requests.fields.age_years', 0, 1] : null,
        $has('street_width') ? ['street_width', 'properties.admin.fields.street_width', 1, 1] : null,
    ]));
    // A list to choose from: [name, label key, options => label].
    $choices = array_values(array_filter([
        $has('streets_count') ? ['streets_count', 'properties.admin.fields.streets_count', array_combine([1, 2, 3, 4], [1, 2, 3, 4])] : null,
        $has('facing') ? ['facing', 'properties.admin.fields.facing', collect(config('real_estate.facings'))->mapWithKeys(fn ($code) => [$code => __('properties.facings.'.$code)])->all()] : null,
        $has('furnishing') ? ['furnishing', 'properties.admin.fields.furnishing', collect(config('real_estate.furnishing'))->mapWithKeys(fn ($code) => [$code => __('properties.furnishing.'.$code)])->all()] : null,
        $has('usage') ? ['usage', 'properties.admin.fields.usage', collect(config('real_estate.usages'))->mapWithKeys(fn ($code) => [$code => __('properties.usages.'.$code)])->all()] : null,
        $has('condition') ? ['condition', 'properties.admin.fields.condition', collect(config('real_estate.conditions'))->mapWithKeys(fn ($code) => [$code => __('properties.conditions.'.$code)])->all()] : null,
    ]));
    $step = 0;
@endphp
<x-layouts.public :title="$title">
    <section class="mx-auto max-w-6xl px-4 py-10 sm:px-6 lg:px-8" data-test="request-page" data-kind="{{ $kind }}">
        <x-public-page-heading :page="$page" :title="$title" :intro="__('requests.'.$kind.'.intro')" :icon="$icon" />

        <div class="mt-8 grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start">
            <div class="min-w-0 space-y-6">
                @if (session('status') === 'request-sent' || $blocked)
                    <div class="form-section">
                        @include('requests._sent')
                        @include('requests._gate', ['form' => $form, 'showCost' => false])
                    </div>
                @endif
                @unless ($blocked)

                <form id="request-form" method="POST" action="{{ route('requests.'.$kind.'.store') }}" @if ($listing) enctype="multipart/form-data" @endif novalidate
                      class="space-y-6"
                      x-data="{ purpose: @js(old('purpose', 'sale')), city: @js(old('city', '')), district: @js(old('district', '')), districts: @js($districts) }">
                    @csrf

                    {{-- The property: what it is, where it is. --}}
                    <fieldset class="form-section space-y-5">
                        <legend class="sr-only">{{ __('requests.'.$kind.'.about') }}</legend>
                        <p class="form-section-head" aria-hidden="true"><span class="form-step">{{ ++$step }}</span>{{ __('requests.'.$kind.'.about') }}</p>

                        @if ($has('purpose'))
                            <div class="flex flex-wrap items-end gap-4">
                                <div role="radiogroup" aria-labelledby="purpose-label">
                                    <p id="purpose-label" class="{{ $label }}">{{ __('requests.fields.purpose_'.$kind) }}</p>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        @foreach (config('real_estate.purposes') as $purpose)
                                            <label class="form-chip">
                                                <input type="radio" name="purpose" value="{{ $purpose }}" class="sr-only" x-model="purpose" @checked(old('purpose', 'sale') === $purpose)>
                                                {{ __('requests.purposes_'.$kind.'.'.$purpose) }}
                                            </label>
                                        @endforeach
                                    </div>
                                    @error('purpose')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                </div>
                                @if ($has('rent_period'))
                                    <div class="min-w-[12rem] flex-1" x-show="purpose === 'rent'" @if (old('purpose', 'sale') !== 'rent') x-cloak @endif>
                                        <label for="rent_period" class="{{ $label }}">{{ __('properties.admin.fields.rent_period') }}</label>
                                        <select id="rent_period" name="rent_period" class="{{ $field }}" :disabled="purpose !== 'rent'">
                                            @foreach (config('real_estate.rent_periods') as $period)
                                                <option value="{{ $period }}" @selected(old('rent_period', 'yearly') === $period)>{{ __('properties.rent_periods.'.$period) }}</option>
                                            @endforeach
                                        </select>
                                        @error('rent_period')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                    </div>
                                @endif
                            </div>
                        @endif

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div @class(['sm:col-span-2' => ! $listing])>
                                <label for="type" class="{{ $label }}">{{ __('requests.fields.type') }}</label>
                                <select id="type" name="type" class="{{ $field }}" required>
                                    <option value="">{{ __('requests.choose') }}</option>
                                    @foreach (array_keys($realEstate->types()) as $type)
                                        <option value="{{ $type }}" @selected(old('type') === $type)>{{ $realEstate->typeName($type) }}</option>
                                    @endforeach
                                </select>
                                @error('type')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                            @if ($has('title'))
                                <div>
                                    <label for="title" class="{{ $label }}">{{ __('requests.fields.listing_title') }} {!! $optional !!}</label>
                                    <input id="title" name="title" type="text" maxlength="200" class="{{ $field }}" value="{{ old('title') }}" placeholder="{{ __('requests.hints.listing_title') }}">
                                    @error('title')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                </div>
                            @endif
                            <div>
                                <label for="city" class="{{ $label }}">{{ __('requests.fields.city') }}</label>
                                <select id="city" name="city" class="{{ $field }}" required x-model="city" @change="district = ''">
                                    <option value="">{{ __('requests.choose') }}</option>
                                    @foreach ($realEstate->cityCodes() as $city)
                                        <option value="{{ $city }}" @selected(old('city') === $city)>{{ $realEstate->cityName($city) }}</option>
                                    @endforeach
                                </select>
                                @error('city')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="district" class="{{ $label }}">{{ __('requests.fields.district') }} {!! $optional !!}</label>
                                <select id="district" name="district" class="{{ $field }}" x-model="district" :disabled="! city">
                                    <option value="">{{ __('requests.any_district') }}</option>
                                    <template x-for="item in (districts[city] || [])" :key="item.code">
                                        <option :value="item.code" x-text="item.name" :selected="item.code === district"></option>
                                    </template>
                                </select>
                                @error('district')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                            @if ($has('address'))
                                <div class="sm:col-span-2">
                                    <label for="address" class="{{ $label }}">{{ __('requests.fields.address') }} {!! $optional !!}</label>
                                    <input id="address" name="address" type="text" maxlength="255" class="{{ $field }}" value="{{ old('address') }}">
                                    @error('address')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                </div>
                            @endif
                        </div>

                        @unless ($listing)
                            @if ($numbers !== [])
                                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                    @foreach ($numbers as [$name, $key, $min, $numberStep])
                                        <div>
                                            <label for="{{ $name }}" class="{{ $label }}">{{ __($key) }} {!! $optional !!}</label>
                                            <input id="{{ $name }}" name="{{ $name }}" type="number" inputmode="numeric" min="{{ $min }}" step="{{ $numberStep }}" dir="ltr" class="{{ $field }}" value="{{ old($name) }}">
                                            @error($name)<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                            @if ($kind === 'valuation')
                                <div>
                                    <label for="reason" class="{{ $label }}">{{ __('requests.fields.reason') }}</label>
                                    <select id="reason" name="reason" class="{{ $field }}" required>
                                        <option value="">{{ __('requests.choose') }}</option>
                                        @foreach (config('real_estate.valuation_reasons') as $reason)
                                            <option value="{{ $reason }}" @selected(old('reason') === $reason)>{{ __('requests.reasons.'.$reason) }}</option>
                                        @endforeach
                                    </select>
                                    @error('reason')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                </div>
                            @endif
                        @endunless

                        @if ($listing && $mapsKey)
                            <div x-data="locationPicker(@js(['key' => (string) $mapsKey, 'lat' => (string) old('latitude', ''), 'lng' => (string) old('longitude', ''), 'center' => config('real_estate.map_center')]))">
                                <p class="{{ $label }}">{{ __('requests.fields.location') }} {!! $optional !!}</p>
                                <p class="text-xs text-gray-500">{{ __('requests.hints.location') }}</p>
                                <div x-ref="canvas" class="mt-2 h-64 w-full overflow-hidden rounded-xl border border-gray-200 bg-gray-100" role="region" aria-label="{{ __('requests.fields.location') }}"></div>
                                <input type="hidden" name="latitude" x-model="lat">
                                <input type="hidden" name="longitude" x-model="lng">
                                @error('latitude')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                        @endif
                    </fieldset>

                    @if ($listing)
                        {{-- Its details and price, as staff enter them. --}}
                        <fieldset class="form-section space-y-5" data-test="listing-details">
                            <legend class="sr-only">{{ __('requests.listing.details') }}</legend>
                            <p class="form-section-head" aria-hidden="true"><span class="form-step">{{ ++$step }}</span>{{ __('requests.listing.details') }}</p>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="price" class="{{ $label }}">{{ __('requests.fields.price') }}</label>
                                    <input id="price" name="price" type="number" inputmode="numeric" min="1" step="1000" dir="ltr" required class="{{ $field }}" value="{{ old('price') }}">
                                    @error('price')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                </div>
                                <label class="flex items-center gap-3 self-end rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm font-medium text-gray-800">
                                    <input type="checkbox" name="negotiable" value="1" @checked(old('negotiable')) class="h-4 w-4 rounded border-gray-300 text-brand-700">
                                    {{ __('properties.admin.fields.negotiable') }}
                                </label>
                            </div>
                            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                @foreach ($numbers as [$name, $key, $min, $numberStep])
                                    <div>
                                        <label for="{{ $name }}" class="{{ $label }}">{{ __($key) }} {!! $optional !!}</label>
                                        <input id="{{ $name }}" name="{{ $name }}" type="number" inputmode="numeric" min="{{ $min }}" step="{{ $numberStep }}" dir="ltr" class="{{ $field }}" value="{{ old($name) }}">
                                        @error($name)<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                    </div>
                                @endforeach
                                @foreach ($choices as [$name, $key, $options])
                                    <div>
                                        <label for="{{ $name }}" class="{{ $label }}">{{ __($key) }} {!! $optional !!}</label>
                                        <select id="{{ $name }}" name="{{ $name }}" class="{{ $field }}">
                                            <option value="">{{ __('requests.choose') }}</option>
                                            @foreach ($options as $value => $text)
                                                <option value="{{ $value }}" @selected((string) old($name) === (string) $value)>{{ $text }}</option>
                                            @endforeach
                                        </select>
                                        @error($name)<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>

                        {{-- What it has: amenities and utilities. --}}
                        <fieldset class="form-section space-y-5" data-test="listing-features">
                            <legend class="sr-only">{{ __('requests.listing.features') }}</legend>
                            <p class="form-section-head" aria-hidden="true"><span class="form-step">{{ ++$step }}</span>{{ __('requests.listing.features') }}</p>
                            @foreach (['amenities' => 'amenities', 'utilities' => 'utilities'] as $group => $labels)
                                <div>
                                    <p class="{{ $label }}">{{ __('requests.listing.'.$group) }}</p>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        @foreach (config('real_estate.'.$group) as $code)
                                            <label class="form-chip">
                                                <input type="checkbox" name="{{ $group }}[]" value="{{ $code }}" class="sr-only" @checked(in_array($code, (array) old($group, []), true))>
                                                {{ __('properties.'.$labels.'.'.$code) }}
                                            </label>
                                        @endforeach
                                    </div>
                                    @error($group.'.*')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                </div>
                            @endforeach
                        </fieldset>

                        {{-- Its licences (REGA): the advertising licence and its end, and the broker's FAL licence when a broker markets it. --}}
                        <fieldset class="form-section space-y-5" data-test="listing-licences">
                            <legend class="sr-only">{{ __('requests.listing.licences') }}</legend>
                            <p class="form-section-head" aria-hidden="true"><span class="form-step">{{ ++$step }}</span>{{ __('requests.listing.licences') }}</p>
                            <div class="grid gap-4 sm:grid-cols-3">
                                <div>
                                    <label for="ad_license" class="{{ $label }}">{{ __('requests.fields.ad_license') }} {!! $optional !!}</label>
                                    <input id="ad_license" name="ad_license" type="text" maxlength="40" dir="ltr" class="{{ $field }}" value="{{ old('ad_license') }}">
                                    @error('ad_license')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="ad_license_expires_on" class="{{ $label }}">{{ __('properties.admin.fields.ad_license_expires_on') }} {!! $optional !!}</label>
                                    <input id="ad_license_expires_on" name="ad_license_expires_on" type="date" class="{{ $field }}" value="{{ old('ad_license_expires_on') }}">
                                    @error('ad_license_expires_on')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="fal_licence" class="{{ $label }}">{{ __('properties.admin.fields.fal_licence') }} {!! $optional !!}</label>
                                    <input id="fal_licence" name="fal_licence" type="text" inputmode="numeric" maxlength="15" dir="ltr" class="{{ $field }}" value="{{ old('fal_licence') }}">
                                    @error('fal_licence')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                </div>
                            </div>
                        </fieldset>

                        {{-- Its pictures. --}}
                        <fieldset class="form-section space-y-4">
                            <legend class="sr-only">{{ __('requests.fields.photos') }}</legend>
                            <p class="form-section-head" aria-hidden="true"><span class="form-step">{{ ++$step }}</span>{{ __('requests.fields.photos') }}</p>
                            <div>
                                <input id="photos" name="photos[]" type="file" multiple accept="image/jpeg,image/png,image/webp" aria-label="{{ __('requests.fields.photos') }}" class="block w-full text-sm text-gray-700 file:me-3 file:rounded-md file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-brand-800">
                                <p class="mt-1 text-xs text-gray-500">{{ __('requests.hints.photos', ['count' => config('real_estate.listing_photos')]) }}</p>
                                @error('photos')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                @foreach ($errors->get('photos.*') as $messages)
                                    <p class="mt-1 text-sm text-red-600">{{ $messages[0] }}</p>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif

                    <fieldset class="form-section space-y-4">
                        <legend class="sr-only">{{ __('requests.your_details') }}</legend>
                        <p class="form-section-head" aria-hidden="true"><span class="form-step">{{ ++$step }}</span>{{ __('requests.your_details') }}</p>
                        @include('requests._contact', ['idPrefix' => 'r', 'messageLabel' => __('requests.'.$kind.'.message')])
                    </fieldset>

                    @if ($form['fields'] !== [])
                        <fieldset class="form-section space-y-4">
                            <legend class="sr-only">{{ __('requests.more_questions') }}</legend>
                            <p class="form-section-head" aria-hidden="true"><span class="form-step">{{ ++$step }}</span>{{ __('requests.more_questions') }}</p>
                            @include('requests._questions', ['questions' => $form['fields']])
                        </fieldset>
                    @endif

                    {{-- A paid form is sent by the button in its pricing card, which then opens the payment page. --}}
                    @unless ($charges)
                        <div class="flex justify-end">
                            <button type="submit" class="home-btn" data-test="request-submit">{{ __('requests.'.$kind.'.submit') }} @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</button>
                        </div>
                    @endunless
                </form>
                @endunless
            </div>

            <div class="space-y-6 lg:sticky lg:top-24">
            @if ($charges && ! $blocked)
                @include('requests._pricing', ['form' => $form, 'formId' => 'request-form', 'service' => $title])
            @endif
            <aside class="rounded-3xl border border-gray-200 bg-white p-6" aria-labelledby="steps-title">
                <h2 id="steps-title" class="font-display text-lg font-bold text-gray-900">{{ __('requests.steps_title') }}</h2>
                <ol class="mt-4 space-y-4">
                    @foreach (['1', '2', '3'] as $stepNumber)
                        <li class="flex items-start gap-3">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-700 text-sm font-bold text-white" aria-hidden="true">{{ $stepNumber }}</span>
                            <p class="text-sm text-gray-700">{{ __('requests.'.$kind.'.steps.'.$stepNumber) }}</p>
                        </li>
                    @endforeach
                </ol>
            </aside>
            </div>
        </div>
    </section>
</x-layouts.public>
