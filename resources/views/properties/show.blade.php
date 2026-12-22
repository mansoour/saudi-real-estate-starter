@php
    $title = (string) $property->localized('title');
    $images = $property->images;
    $description = $property->localized('description');
    app(\App\Support\PageMeta::class)->describe($description ? \Illuminate\Support\Str::limit(strip_tags($description), 160) : $property->locationLabel());
    $tz = config('saas.business_timezone');
    $number = fn ($value) => \Illuminate\Support\Number::format((float) $value);
    // The figures shown in the details grid: [label key, value, icon]; empty ones are left out.
    $details = array_filter([
        ['purpose', __('properties.purposes.'.$property->purpose), 'tag'],
        ['type', $realEstate->typeName($property->type), 'home'],
        ['usage', $property->usage ? __('properties.usages.'.$property->usage) : null, 'briefcase'],
        ['condition', $property->condition ? __('properties.conditions.'.$property->condition) : null, 'sparkles'],
        ['area', $property->area ? __('properties.area_value', ['area' => $number($property->area)]) : null, 'ruler'],
        ['bedrooms', $property->hasRooms() && $property->bedrooms !== null ? $number($property->bedrooms) : null, 'bed-double'],
        ['bathrooms', $property->bathrooms !== null ? $number($property->bathrooms) : null, 'bath'],
        ['living_rooms', $property->hasRooms() && $property->living_rooms !== null ? $number($property->living_rooms) : null, 'sofa'],
        ['floor', $property->hasRooms() && $property->floor !== null ? ($property->floor === 0 ? __('properties.show.floor_ground') : $number($property->floor)) : null, 'layers'],
        ['age_years', $property->age_years !== null ? trans_choice('properties.show.age_value', $property->age_years, ['count' => $property->age_years]) : null, 'calendar'],
        ['street_width', $property->street_width ? __('properties.show.street_value', ['width' => $property->street_width]) : null, 'signpost'],
        ['streets_count', $property->streets_count ? trans_choice('properties.show.streets_value', $property->streets_count, ['count' => $property->streets_count]) : null, 'milestone'],
        ['facing', $property->facing ? __('properties.facings.'.$property->facing) : null, 'compass'],
        ['furnishing', $property->furnishing ? __('properties.furnishing.'.$property->furnishing) : null, 'sofa'],
        ['rent_period', $property->forRent() && $property->rent_period ? __('properties.rent_periods.'.$property->rent_period) : null, 'calendar-days'],
    ], fn (array $row) => $row[1] !== null);
    $listing = array_filter([
        '@context' => 'https://schema.org', '@type' => 'RealEstateListing', 'name' => $title, 'url' => $property->url(),
        'description' => $description ? \Illuminate\Support\Str::limit(strip_tags($description), 300) : null,
        'image' => $images->map(fn ($image) => $image->url(800))->all() ?: null,
        'datePosted' => $property->published_at?->toDateString(),
        'offers' => ['@type' => 'Offer', 'price' => number_format((float) $property->price, 2, '.', ''), 'priceCurrency' => config('saas.currency', 'SAR'),
            'availability' => $property->isListed() ? 'https://schema.org/InStock' : 'https://schema.org/SoldOut'],
    ], fn ($value) => $value !== null);
    // The first photo, for link previews (og:image).
    $shareFrom = $property->images->first();
@endphp
@if ($shareFrom && $property->isPublic())
    @push('head')
        {{-- Link previews show this property's own first photo, cut to a wide JPEG. --}}
        <meta property="og:image" content="{{ route('share.property', $property).'?v='.\App\Support\SharePicture::version($shareFrom->path) }}">
        <meta property="og:image:width" content="{{ \App\Support\SharePicture::WIDTH }}">
        <meta property="og:image:height" content="{{ \App\Support\SharePicture::HEIGHT }}">
        <meta property="og:image:alt" content="{{ $property->localized('title') }}">
    @endpush
@endif
<x-layouts.public :title="$title">
    <x-structured-data :items="[$listing]" />
    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8" data-test="property-page">
        <nav aria-label="{{ __('properties.show.breadcrumb') }}" class="text-sm text-gray-600">
            <a href="{{ route('properties.index') }}" class="hover:underline">{{ __('properties.all.title') }}</a>
            <span aria-hidden="true">/</span>
            <a href="{{ route($property->forRent() ? 'properties.rent' : 'properties.sale') }}" class="hover:underline">{{ __('properties.purposes.'.$property->purpose) }}</a>
            <span aria-hidden="true">/</span>
            <a href="{{ route($property->forRent() ? 'properties.rent' : 'properties.sale', ['city' => $property->city]) }}" class="hover:underline">{{ $realEstate->cityName($property->city) }}</a>
        </nav>

        @if ($property->status !== 'available')
            <p role="status" @class(['mt-4 rounded-md px-3 py-2 text-sm', 'bg-amber-50 text-amber-900' => $property->status === 'reserved', 'bg-gray-100 text-gray-800' => $property->status !== 'reserved']) data-test="property-status-notice">
                {{ __('properties.show.status_notice.'.$property->status) }}
            </p>
        @endif

        <div class="property-layout mt-4 grid gap-8 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="min-w-0 space-y-8">
                {{-- Pictures: the chosen one large, the others to pick from. --}}
                <section data-order="pictures" aria-label="{{ __('properties.show.pictures') }}" x-data="{ pictures: @js($images->map(fn ($picture) => $picture->url(800))->values()), shown: 0, step(by) { this.shown = (this.shown + by + this.pictures.length) % this.pictures.length } }">
                    <div class="group/gallery relative aspect-[16/10] overflow-hidden rounded-2xl border border-gray-200 bg-gray-50">
                        @if ($images->isNotEmpty())
                            <img :src="pictures[shown]" src="{{ $images->first()->url(800) }}" alt="{{ $title }}" class="h-full w-full object-cover">
                            @if ($images->count() > 1)
                                <button type="button" @click="step(-1)" class="picture-arrow picture-arrow--large start-3" aria-label="{{ __('properties.card.previous_picture') }}" data-test="gallery-previous">@svg('lucide-chevron-left', 'h-5 w-5 rtl:rotate-180', ['aria-hidden' => 'true'])</button>
                                <button type="button" @click="step(1)" class="picture-arrow picture-arrow--large end-3" aria-label="{{ __('properties.card.next_picture') }}" data-test="gallery-next">@svg('lucide-chevron-right', 'h-5 w-5 rtl:rotate-180', ['aria-hidden' => 'true'])</button>
                                <span class="absolute bottom-3 end-3 rounded-full bg-gray-900/70 px-2.5 py-1 text-xs font-medium text-white" dir="ltr" aria-hidden="true"><span x-text="shown + 1">1</span> / {{ $images->count() }}</span>
                            @endif
                        @else
                            <span class="flex h-full w-full items-center justify-center text-gray-300">@svg('lucide-building-2', 'h-16 w-16', ['aria-hidden' => 'true'])</span>
                        @endif
                    </div>
                    @if ($images->count() > 1)
                        <div class="mt-3 flex gap-2 overflow-x-auto pb-1">
                            @foreach ($images as $picture)
                                <button type="button" class="h-16 w-24 shrink-0 overflow-hidden rounded-lg border-2 focus:ring-2 focus:ring-brand-500" :class="shown === {{ $loop->index }} ? 'border-brand-700' : 'border-transparent'" @click="shown = {{ $loop->index }}" aria-label="{{ __('properties.show.show_picture', ['number' => $loop->iteration]) }}">
                                    <img src="{{ $picture->url(480) }}" alt="" loading="lazy" class="h-full w-full object-cover">
                                </button>
                            @endforeach
                        </div>
                    @endif
                </section>

                <section aria-labelledby="details-title" class="rounded-2xl border border-gray-200 bg-white p-5 dark:bg-surface">
                    <h2 id="details-title" class="font-display text-lg font-bold text-gray-900">{{ __('properties.show.details') }}</h2>
                    <dl class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-3" data-test="property-details">
                        @foreach ($details as [$key, $value, $icon])
                            <div class="rounded-xl border border-gray-100 bg-gray-50 p-3">
                                <dt class="flex items-center gap-2 text-xs text-gray-500">@svg('lucide-'.$icon, 'h-4 w-4 shrink-0 text-brand-700', ['aria-hidden' => 'true']) {{ __('properties.show.fields.'.$key) }}</dt>
                                <dd class="mt-1 text-sm font-semibold text-gray-900">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>

                @if ($description)
                    <section aria-labelledby="description-title" class="rounded-2xl border border-gray-200 bg-white p-5 dark:bg-surface">
                        <h2 id="description-title" class="font-display text-lg font-bold text-gray-900">{{ __('properties.show.description') }}</h2>
                        <p class="mt-3 whitespace-pre-line leading-relaxed text-gray-700" dir="auto">{{ $description }}</p>
                    </section>
                @endif

                @if (! empty($property->utilities))
                    <section aria-labelledby="utilities-title" class="rounded-2xl border border-gray-200 bg-white p-5 dark:bg-surface">
                        <h2 id="utilities-title" class="font-display text-lg font-bold text-gray-900">{{ __('properties.admin.sections.utilities') }}</h2>
                        <ul class="mt-3 grid grid-cols-2 gap-2 lg:grid-cols-3" data-test="property-utilities">
                            @foreach ($property->utilities as $utility)
                                <li class="flex items-center gap-2 text-sm text-gray-700">@svg('lucide-plug-zap', 'h-4 w-4 shrink-0 text-brand-700', ['aria-hidden' => 'true']) {{ __('properties.utilities.'.$utility) }}</li>
                            @endforeach
                        </ul>
                    </section>
                @endif
                @if (! empty($property->amenities))
                    <section aria-labelledby="amenities-title" class="rounded-2xl border border-gray-200 bg-white p-5 dark:bg-surface">
                        <h2 id="amenities-title" class="font-display text-lg font-bold text-gray-900">{{ __('properties.show.amenities') }}</h2>
                        <ul class="mt-3 grid grid-cols-2 gap-2 lg:grid-cols-3" data-test="property-amenities">
                            @foreach ($property->amenities as $amenity)
                                <li class="flex items-center gap-2 text-sm text-gray-700">@svg('lucide-check', 'h-4 w-4 shrink-0 text-brand-700', ['aria-hidden' => 'true']) {{ __('properties.amenities.'.$amenity) }}</li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <section aria-labelledby="location-title" class="rounded-2xl border border-gray-200 bg-white p-5 dark:bg-surface">
                    <h2 id="location-title" class="font-display text-lg font-bold text-gray-900">{{ __('properties.show.location') }}</h2>
                    <p class="mt-2 flex items-center gap-2 text-sm text-gray-700">@svg('lucide-map-pin', 'h-4 w-4 shrink-0 text-brand-700', ['aria-hidden' => 'true']) {{ $property->locationLabel() }}@if ($address = $property->localized('address')){{ __('properties.location_separator') }}{{ $address }}@endif</p>
                    @if ($property->hasLocation())
                        @if ($mapsKey)
                            <div class="mt-4" x-data="propertyLocation(@js(['key' => $mapsKey, 'lat' => (float) $property->latitude, 'lng' => (float) $property->longitude]))">
                                <div x-ref="canvas" class="h-72 w-full overflow-hidden rounded-xl border border-gray-200 bg-gray-100" role="region" aria-label="{{ __('properties.show.location') }}" data-test="property-location-map"></div>
                            </div>
                        @endif
                        <a href="{{ $property->mapLink() }}" target="_blank" rel="noopener" class="mt-3 inline-flex items-center gap-1.5 text-sm font-medium text-brand-700 underline" data-test="property-map-link">@svg('lucide-map', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('properties.show.open_map') }}</a>
                    @else
                        <p class="mt-2 text-sm text-gray-500">{{ __('properties.show.no_location') }}</p>
                    @endif
                </section>
            </div>

            {{-- The price and how to ask about it, kept in view on large screens. --}}
            <aside class="space-y-4 lg:sticky lg:top-24 lg:self-start">
                <section data-order="summary" aria-labelledby="property-title" class="rounded-2xl border border-gray-200 bg-white p-5 dark:bg-surface">
                    <p class="flex flex-wrap gap-1.5">
                        <span @class(['rounded-full px-2.5 py-0.5 text-xs font-semibold', 'bg-brand-700 text-white' => $property->purpose === 'sale', 'bg-accent text-brand-900' => $property->purpose === 'rent'])>{{ __('properties.purposes.'.$property->purpose) }}</span>
                        @if ($property->status !== 'available')<span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-semibold text-gray-800">{{ __('properties.statuses.'.$property->status) }}</span>@endif
                    </p>
                    <div class="mt-3 flex items-start justify-between gap-3">
                        <h1 id="property-title" class="font-display text-2xl font-bold text-gray-900">{{ $title }}</h1>
                        <x-favorite-button :property="$property" class="shrink-0" />
                    </div>
                    <p class="mt-1 text-sm text-gray-600">{{ $property->locationLabel() }}</p>
                    <p class="mt-4 font-display text-3xl font-bold text-brand-800" data-test="property-price">{{ $property->priceLabel() }}</p>
                    @if ($property->negotiable)<p class="mt-1 text-xs font-medium text-gray-600">{{ __('properties.card.negotiable') }}</p>@endif
                    <dl class="mt-4 space-y-1.5 border-t border-gray-100 pt-4 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('properties.show.reference') }}</dt><dd class="font-mono font-semibold" dir="ltr">{{ $property->reference() }}</dd></div>
                        @if ($fal = $property->falLicence())
                            <div class="flex justify-between gap-3" data-test="property-fal-licence"><dt class="text-gray-500">{{ __('ui.fal.label') }}</dt><dd class="font-mono" dir="ltr">{{ $fal }}</dd></div>
                        @endif
                        @if ($property->ad_license)
                            <div class="flex justify-between gap-3" data-test="property-ad-license"><dt class="text-gray-500">{{ __('properties.show.ad_license') }}</dt><dd class="font-mono" dir="ltr">{{ $property->ad_license }}</dd></div>
                        @endif
                        @if ($property->published_at)
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('properties.show.published') }}</dt><dd>{{ $property->published_at->timezone($tz)->translatedFormat('j F Y') }}</dd></div>
                        @endif
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('properties.admin.columns.views') }}</dt><dd>{{ trans_choice('properties.show.views', $property->views, ['count' => $number($property->views)]) }}</dd></div>
                    </dl>
                    {{-- Call or message the office about this property (Admin > Settings > Contact). --}}
                    @php
                        $contactSettings = app(\App\Settings\SettingsService::class);
                        $officePhone = $contactSettings->get('contact.phone');
                        $officeWhatsapp = $contactSettings->get('contact.whatsapp');
                    @endphp
                    @if ($property->isListed() && ($officePhone || $officeWhatsapp))
                        <div class="mt-4 grid grid-cols-2 gap-2 border-t border-gray-100 pt-4" data-test="property-contact">
                            @if ($officePhone)
                                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $officePhone) }}" class="inline-flex items-center justify-center gap-2 rounded-xl border border-gray-200 px-3 py-2.5 text-sm font-semibold text-gray-900 hover:border-brand-300 hover:bg-brand-50" data-test="property-call">@svg('lucide-phone', 'h-4 w-4 text-brand-700', ['aria-hidden' => 'true']){{ __('properties.show.call') }}</a>
                            @endif
                            @if ($officeWhatsapp)
                                <a href="https://wa.me/{{ ltrim($officeWhatsapp, '+') }}?text={{ rawurlencode(__('properties.show.whatsapp_message', ['title' => $title, 'reference' => $property->reference()])) }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#25D366] px-3 py-2.5 text-sm font-semibold text-white hover:bg-[#1fb857]" data-test="property-whatsapp">@svg('si-whatsapp', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('properties.show.whatsapp') }}</a>
                            @endif
                        </div>
                    @endif
                </section>

                {{-- Book a viewing or register interest: goes to Admin > Requests. Sold and rented properties take no requests; the form can be switched off (Admin > Properties > Request forms). --}}
                @php $requestForm = \App\Models\RequestForm::for('property'); @endphp
                @if ($requestForm['enabled'] || ! $property->isListed())
                <section data-order="request" id="request" class="scroll-mt-24 rounded-2xl bg-brand-800 p-5 text-white" aria-labelledby="interested-title" data-test="property-interest">
                    <h2 id="interested-title" class="font-display text-lg font-bold">{{ __('properties.show.interested') }}</h2>
                    @if ($property->isListed())
                        <p class="mt-1 text-sm text-white/85">{{ __('requests.property.intro') }}</p>
                        @if (session('status') === 'request-sent')
                            <div class="mt-4">@include('requests._sent')</div>
                        @endif
                        @php $requestKind = old('kind', 'viewing'); @endphp
                        @include('requests._gate', ['form' => $requestForm, 'dark' => true])
                        @php $blocked = $requestForm['requires_login'] && ! auth()->check(); @endphp
                        @unless ($blocked)
                        <form method="POST" action="{{ route('properties.requests.store', $property) }}" class="mt-4 space-y-4" novalidate x-data="{ kind: @js($requestKind) }">
                            @csrf
                            <div class="grid grid-cols-2 gap-1 rounded-xl bg-white/10 p-1" role="radiogroup" aria-label="{{ __('requests.property.choose') }}">
                                @foreach (\App\Services\Properties\PropertyRequests::PROPERTY_KINDS as $option)
                                    <label class="cursor-pointer rounded-lg px-2 py-1.5 text-center text-sm font-medium has-[:checked]:bg-accent has-[:checked]:text-brand-900">
                                        <input type="radio" name="kind" value="{{ $option }}" class="sr-only" x-model="kind" @checked($requestKind === $option)>
                                        {{ __('requests.property.kinds.'.$option) }}
                                    </label>
                                @endforeach
                            </div>
                            <div class="grid grid-cols-2 gap-3" x-show="kind === 'viewing'" @if ($requestKind !== 'viewing') x-cloak @endif>
                                <div>
                                    <label for="pr-date" class="block text-sm font-medium text-white">{{ __('requests.fields.preferred_date') }}</label>
                                    <input id="pr-date" name="preferred_date" type="date" min="{{ now(config('saas.business_timezone'))->toDateString() }}" value="{{ old('preferred_date') }}" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-sm">
                                    @error('preferred_date')<p class="mt-1 text-sm text-red-200">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="pr-time" class="block text-sm font-medium text-white">{{ __('requests.fields.preferred_time') }}</label>
                                    <select id="pr-time" name="preferred_time" class="mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-sm">
                                        <option value="">{{ __('requests.any_time') }}</option>
                                        @foreach (config('real_estate.viewing_times') as $time)
                                            <option value="{{ $time }}" @selected(old('preferred_time') === $time)>{{ __('requests.times.'.$time) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            @include('requests._contact', ['idPrefix' => 'pr', 'dark' => true])
                            @include('requests._questions', ['questions' => $requestForm['fields'], 'dark' => true])
                            <button type="submit" class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-accent px-4 py-2.5 text-sm font-semibold text-brand-900 hover:bg-accent/90">
                                <span x-text="kind === 'viewing' ? @js(__('requests.property.submit_viewing')) : @js(__('requests.property.submit_interest'))">{{ __('requests.property.submit_'.$requestKind) }}</span>
                            </button>
                        </form>
                        @endunless
                    @else
                        <p class="mt-1 text-sm text-white/85">{{ __('requests.property.closed') }}</p>
                        <a href="{{ route('requests.wanted') }}" class="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-accent px-4 py-2.5 text-sm font-semibold text-brand-900 hover:bg-accent/90">{{ __('requests.property.find_similar') }}</a>
                    @endif
                </section>
                @endif

                @can('properties.manage')
                    <a href="{{ route('admin.properties.edit', $property) }}" class="block text-center text-sm font-medium text-brand-700 underline">{{ __('admin.common.edit') }}</a>
                @endcan
            </aside>
        </div>

        @if ($similar->isNotEmpty())
            <section class="mt-12" aria-labelledby="similar-title">
                <h2 id="similar-title" class="font-display text-xl font-bold text-gray-900">{{ __('properties.show.similar') }}</h2>
                <div class="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($similar as $item)
                        @include('properties._card', ['property' => $item])
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</x-layouts.public>
