{{-- "Request a property", "List your property" and "Valuation request": what the visitor wants or has, then how to reach them, in numbered cards; beside them the price of a paid form (with its one button that opens the payment page) and what happens next. --}}
@php
    $sitePages = app(\App\Support\SitePages::class);
    $title = $sitePages->title($page, __("requests.{$kind}.title"));
    $field = 'form-field';
    $label = 'form-label';
    $blocked = $form['requires_login'] && ! auth()->check();
    $charges = $form['payment_mode'] !== 'none' && ($form['payment_amount'] ?? 0) > 0;
    $districts = $realEstate->districtsByCity();
    $has = fn (string $name) => in_array($name, \App\Services\Properties\PropertyRequests::DETAILS[$kind], true);
    $icon = ['wanted' => 'search', 'listing' => 'house-plus', 'valuation' => 'calculator'][$kind];
    // A number field: [name, label key, min, step, hint key or null].
    $numbers = array_values(array_filter([
        $has('budget_min') ? ['budget_min', 'requests.fields.budget_min', 0, 1000] : null,
        $has('budget_max') ? ['budget_max', 'requests.fields.budget_max', 0, 1000] : null,
        $has('price') ? ['price', 'requests.fields.price', 0, 1000] : null,
        $has('area_min') ? ['area_min', 'requests.fields.area_min', 0, 1] : null,
        $has('area') ? ['area', 'requests.fields.area', 1, 1] : null,
        $has('bedrooms') ? ['bedrooms', $kind === 'wanted' ? 'requests.fields.bedrooms_min' : 'requests.fields.bedrooms', 0, 1] : null,
        $has('bathrooms') ? ['bathrooms', 'requests.fields.bathrooms', 0, 1] : null,
        $has('age_years') ? ['age_years', 'requests.fields.age_years', 0, 1] : null,
    ]));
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

                <form id="request-form" method="POST" action="{{ route('requests.'.$kind.'.store') }}" @if ($kind === 'listing') enctype="multipart/form-data" @endif novalidate
                      class="space-y-6"
                      x-data="{ city: @js(old('city', '')), district: @js(old('district', '')), districts: @js($districts) }">
                    @csrf

                    <fieldset class="form-section space-y-5">
                        <legend class="sr-only">{{ __('requests.'.$kind.'.about') }}</legend>
                        <p class="form-section-head" aria-hidden="true"><span class="form-step">1</span>{{ __('requests.'.$kind.'.about') }}</p>

                        @if ($has('purpose'))
                            <div role="radiogroup" aria-labelledby="purpose-label">
                                <p id="purpose-label" class="{{ $label }}">{{ __('requests.fields.purpose_'.$kind) }}</p>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    @foreach (config('real_estate.purposes') as $purpose)
                                        <label class="form-chip">
                                            <input type="radio" name="purpose" value="{{ $purpose }}" class="sr-only" @checked(old('purpose', 'sale') === $purpose)>
                                            {{ __('requests.purposes_'.$kind.'.'.$purpose) }}
                                        </label>
                                    @endforeach
                                </div>
                                @error('purpose')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                        @endif

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label for="type" class="{{ $label }}">{{ __('requests.fields.type') }}</label>
                                <select id="type" name="type" class="{{ $field }}" required>
                                    <option value="">{{ __('requests.choose') }}</option>
                                    @foreach (array_keys($realEstate->types()) as $type)
                                        <option value="{{ $type }}" @selected(old('type') === $type)>{{ $realEstate->typeName($type) }}</option>
                                    @endforeach
                                </select>
                                @error('type')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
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
                                <label for="district" class="{{ $label }}">{{ __('requests.fields.district') }} <span class="form-optional">{{ __('requests.optional') }}</span></label>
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
                                    <label for="address" class="{{ $label }}">{{ __('requests.fields.address') }} <span class="form-optional">{{ __('requests.optional') }}</span></label>
                                    <input id="address" name="address" type="text" maxlength="255" class="{{ $field }}" value="{{ old('address') }}">
                                    @error('address')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                </div>
                            @endif
                        </div>
                        @if ($numbers !== [] || $has('ad_license'))
                        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                            @foreach ($numbers as [$name, $key, $min, $step])
                                <div>
                                    <label for="{{ $name }}" class="{{ $label }}">{{ __($key) }} <span class="form-optional">{{ __('requests.optional') }}</span></label>
                                    <input id="{{ $name }}" name="{{ $name }}" type="number" inputmode="numeric" min="{{ $min }}" step="{{ $step }}" dir="ltr" class="{{ $field }}" value="{{ old($name) }}">
                                    @error($name)<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                </div>
                            @endforeach
                            @if ($has('ad_license'))
                                <div>
                                    <label for="ad_license" class="{{ $label }}">{{ __('requests.fields.ad_license') }} <span class="form-optional">{{ __('requests.optional') }}</span></label>
                                    <input id="ad_license" name="ad_license" type="text" maxlength="40" dir="ltr" class="{{ $field }}" value="{{ old('ad_license') }}">
                                    @error('ad_license')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                </div>
                            @endif
                        </div>
                        @endif
                        <div class="grid gap-4 sm:grid-cols-2">
                            @if ($kind === 'valuation')
                                <div class="sm:col-span-2">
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
                        </div>

                        @if ($kind === 'listing')
                            @if ($mapsKey)
                                <div x-data="locationPicker(@js(['key' => (string) $mapsKey, 'lat' => (string) old('latitude', ''), 'lng' => (string) old('longitude', ''), 'center' => config('real_estate.map_center')]))">
                                    <p class="{{ $label }}">{{ __('requests.fields.location') }} <span class="form-optional">{{ __('requests.optional') }}</span></p>
                                    <p class="text-xs text-gray-500">{{ __('requests.hints.location') }}</p>
                                    <div x-ref="canvas" class="mt-2 h-64 w-full overflow-hidden rounded-xl border border-gray-200 bg-gray-100" role="region" aria-label="{{ __('requests.fields.location') }}"></div>
                                    <input type="hidden" name="latitude" x-model="lat">
                                    <input type="hidden" name="longitude" x-model="lng">
                                    @error('latitude')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                </div>
                            @endif
                            <div>
                                <label for="photos" class="{{ $label }}">{{ __('requests.fields.photos') }} <span class="form-optional">{{ __('requests.optional') }}</span></label>
                                <input id="photos" name="photos[]" type="file" multiple accept="image/jpeg,image/png,image/webp" class="mt-1 block w-full text-sm text-gray-700 file:me-3 file:rounded-md file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-brand-800">
                                <p class="mt-1 text-xs text-gray-500">{{ __('requests.hints.photos', ['count' => config('real_estate.listing_photos')]) }}</p>
                                @error('photos')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                @foreach ($errors->get('photos.*') as $messages)
                                    <p class="mt-1 text-sm text-red-600">{{ $messages[0] }}</p>
                                @endforeach
                            </div>
                        @endif
                    </fieldset>

                    <fieldset class="form-section space-y-4">
                        <legend class="sr-only">{{ __('requests.your_details') }}</legend>
                        <p class="form-section-head" aria-hidden="true"><span class="form-step">2</span>{{ __('requests.your_details') }}</p>
                        @include('requests._contact', ['idPrefix' => 'r', 'messageLabel' => __('requests.'.$kind.'.message')])
                    </fieldset>

                    @if ($form['fields'] !== [])
                        <fieldset class="form-section space-y-4">
                            <legend class="sr-only">{{ __('requests.more_questions') }}</legend>
                            <p class="form-section-head" aria-hidden="true"><span class="form-step">3</span>{{ __('requests.more_questions') }}</p>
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
                    @foreach (['1', '2', '3'] as $step)
                        <li class="flex items-start gap-3">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-700 text-sm font-bold text-white" aria-hidden="true">{{ $step }}</span>
                            <p class="text-sm text-gray-700">{{ __('requests.'.$kind.'.steps.'.$step) }}</p>
                        </li>
                    @endforeach
                </ol>
            </aside>
            </div>
        </div>
    </section>
</x-layouts.public>
