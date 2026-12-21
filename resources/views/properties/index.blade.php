@php
    $sitePages = app(\App\Support\SitePages::class);
    $prefix = ['sale' => 'properties.sale.', 'rent' => 'properties.rent.', 'properties' => 'properties.all.'][$page];
    $title = $sitePages->title($page, __($prefix.'title'));
    $field = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
    $districts = collect(config('real_estate.cities'))->map(fn (array $codes, string $city) => collect($codes)->map(fn (string $code) => ['code' => $code, 'name' => __("properties.districts.{$city}.{$code}")])->values()->all())->all();
    $listRoute = ['sale' => 'properties.sale', 'rent' => 'properties.rent', 'properties' => 'properties.index'][$page];
    $query = request()->except(['page', 'view']);
    $tabs = [['properties.index', 'properties.all.title', null], ['properties.sale', 'properties.sale.title', 'sale'], ['properties.rent', 'properties.rent.title', 'rent']];
@endphp
<x-layouts.public :title="$title">
    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8" data-test="properties">
        <x-public-page-heading :page="$page" :title="$title" :intro="__($prefix.'intro')" icon="building-2" />

        {{-- All, for sale, for rent: the same filters carried over. --}}
        <nav class="mt-6 flex flex-wrap gap-2" aria-label="{{ __('properties.filters.purpose') }}">
            @foreach ($tabs as [$route, $label, $tabPurpose])
                <a href="{{ route($route, collect($query)->except('purpose')->all()) }}" @class([
                    'rounded-full px-4 py-1.5 text-sm font-medium ring-1',
                    'bg-brand-700 text-white ring-brand-700' => $purpose === $tabPurpose,
                    'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50' => $purpose !== $tabPurpose,
                ]) @if ($purpose === $tabPurpose) aria-current="page" @endif>{{ __($label) }}</a>
            @endforeach
        </nav>

        <div class="mt-6 grid gap-8 lg:grid-cols-[17rem_1fr]">
            {{-- Filters: a form that reloads the list (works without JavaScript). --}}
            <aside aria-label="{{ __('properties.filters.title') }}" x-data="{ open: false }">
                <button type="button" class="mb-3 inline-flex items-center gap-2 rounded-md bg-white px-3 py-2 text-sm font-medium ring-1 ring-gray-200 lg:hidden" @click="open = ! open" :aria-expanded="open.toString()">
                    @svg('lucide-sliders-horizontal', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('properties.filters.show_filters') }}
                </button>
                <form method="GET" action="{{ route($listRoute) }}" class="space-y-4 rounded-2xl border border-gray-200 bg-white p-4 lg:block" :class="open ? 'block' : 'hidden'" data-test="property-filters"
                      x-data="{ city: @js($filters['city'] ?? ''), district: @js($filters['district'] ?? ''), districts: @js($districts) }">
                    @if ($view === 'map')<input type="hidden" name="view" value="map">@endif
                    <div>
                        <label for="f-q" class="text-sm font-medium text-gray-700">{{ __('properties.filters.search') }}</label>
                        <input id="f-q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100" class="{{ $field }}" placeholder="{{ __('properties.filters.search_placeholder') }}">
                    </div>
                    <div>
                        <label for="f-type" class="text-sm font-medium text-gray-700">{{ __('properties.filters.type') }}</label>
                        <select id="f-type" name="type" class="{{ $field }}">
                            <option value="">{{ __('properties.filters.any_type') }}</option>
                            @foreach (config('real_estate.types') as $type)
                                <option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ __('properties.types.'.$type) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="f-city" class="text-sm font-medium text-gray-700">{{ __('properties.filters.city') }}</label>
                        <select id="f-city" name="city" class="{{ $field }}" x-model="city" @change="district = ''">
                            <option value="">{{ __('properties.filters.any_city') }}</option>
                            @foreach (array_keys(config('real_estate.cities')) as $city)
                                <option value="{{ $city }}" @selected(($filters['city'] ?? '') === $city)>{{ __('properties.cities.'.$city) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div x-show="city && (districts[city] || []).length" x-cloak>
                        <label for="f-district" class="text-sm font-medium text-gray-700">{{ __('properties.filters.district') }}</label>
                        <select id="f-district" name="district" class="{{ $field }}" x-model="district" :disabled="! city">
                            <option value="">{{ __('properties.filters.any_district') }}</option>
                            <template x-for="item in (districts[city] || [])" :key="item.code">
                                <option :value="item.code" x-text="item.name" :selected="item.code === district"></option>
                            </template>
                        </select>
                    </div>
                    <fieldset>
                        <legend class="text-sm font-medium text-gray-700">{{ __('properties.filters.price') }}</legend>
                        <div class="flex items-center gap-2">
                            <input type="number" name="min_price" min="0" step="1000" value="{{ $filters['min_price'] ?? '' }}" class="{{ $field }}" aria-label="{{ __('properties.filters.min_price') }}" placeholder="{{ __('properties.filters.min') }}">
                            <span class="mt-1 text-gray-400" aria-hidden="true">–</span>
                            <input type="number" name="max_price" min="0" step="1000" value="{{ $filters['max_price'] ?? '' }}" class="{{ $field }}" aria-label="{{ __('properties.filters.max_price') }}" placeholder="{{ __('properties.filters.max') }}">
                        </div>
                    </fieldset>
                    <fieldset>
                        <legend class="text-sm font-medium text-gray-700">{{ __('properties.filters.area') }}</legend>
                        <div class="flex items-center gap-2">
                            <input type="number" name="min_area" min="0" step="10" value="{{ $filters['min_area'] ?? '' }}" class="{{ $field }}" aria-label="{{ __('properties.filters.min_area') }}" placeholder="{{ __('properties.filters.min') }}">
                            <span class="mt-1 text-gray-400" aria-hidden="true">–</span>
                            <input type="number" name="max_area" min="0" step="10" value="{{ $filters['max_area'] ?? '' }}" class="{{ $field }}" aria-label="{{ __('properties.filters.max_area') }}" placeholder="{{ __('properties.filters.max') }}">
                        </div>
                    </fieldset>
                    <div>
                        <label for="f-bedrooms" class="text-sm font-medium text-gray-700">{{ __('properties.filters.bedrooms') }}</label>
                        <select id="f-bedrooms" name="bedrooms" class="{{ $field }}">
                            <option value="">{{ __('properties.filters.any_bedrooms') }}</option>
                            @foreach (range(1, 5) as $count)
                                <option value="{{ $count }}" @selected(($filters['bedrooms'] ?? null) === $count)>{{ __('properties.filters.bedrooms_at_least', ['count' => $count]) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="f-furnishing" class="text-sm font-medium text-gray-700">{{ __('properties.filters.furnishing') }}</label>
                        <select id="f-furnishing" name="furnishing" class="{{ $field }}">
                            <option value="">{{ __('properties.filters.any_furnishing') }}</option>
                            @foreach (config('real_estate.furnishing') as $option)
                                <option value="{{ $option }}" @selected(($filters['furnishing'] ?? '') === $option)>{{ __('properties.furnishing.'.$option) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="f-sort" class="text-sm font-medium text-gray-700">{{ __('properties.filters.sort') }}</label>
                        <select id="f-sort" name="sort" class="{{ $field }}">
                            @foreach (\App\Services\Properties\PropertySearch::SORTS as $sort)
                                <option value="{{ $sort }}" @selected(($filters['sort'] ?? 'newest') === $sort)>{{ __('properties.filters.sorts.'.$sort) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex items-center gap-3 pt-1">
                        <x-primary-button>{{ __('properties.filters.apply') }}</x-primary-button>
                        <a href="{{ route($listRoute, $view === 'map' ? ['view' => 'map'] : []) }}" class="text-sm text-gray-600 underline">{{ __('properties.filters.clear') }}</a>
                    </div>
                </form>
            </aside>

            <section aria-labelledby="results-title">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="results-title" class="text-sm font-medium text-gray-700" data-test="results-count">
                        @if ($view === 'map')
                            {{ trans_choice('properties.list.map_count', count($pins), ['count' => count($pins)]) }}
                        @else
                            {{ trans_choice('properties.list.count', $properties->total(), ['count' => \Illuminate\Support\Number::format($properties->total())]) }}
                        @endif
                    </h2>
                    <div class="inline-flex overflow-hidden rounded-lg ring-1 ring-gray-200" role="group" aria-label="{{ __('properties.list.view') }}">
                        <a href="{{ route($listRoute, $query) }}" @class(['inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium', 'bg-brand-700 text-white' => $view === 'list', 'bg-white text-gray-700 hover:bg-gray-50' => $view !== 'list']) @if ($view === 'list') aria-current="page" @endif data-test="view-list">
                            @svg('lucide-layout-grid', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('properties.list.view_list') }}
                        </a>
                        <a href="{{ route($listRoute, [...$query, 'view' => 'map']) }}" @class(['inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium', 'bg-brand-700 text-white' => $view === 'map', 'bg-white text-gray-700 hover:bg-gray-50' => $view !== 'map']) @if ($view === 'map') aria-current="page" @endif data-test="view-map">
                            @svg('lucide-map', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('properties.list.view_map') }}
                        </a>
                    </div>
                </div>

                @if ($view === 'map')
                    @if (! $mapsKey)
                        <p class="mt-4 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900" data-test="map-unavailable">{{ __('properties.list.map_unavailable') }}</p>
                        <p class="mt-2 text-sm"><a href="{{ route($listRoute, $query) }}" class="font-medium text-brand-700 underline">{{ __('properties.list.view_list') }}</a></p>
                    @elseif ($pins === [])
                        <p class="mt-4 rounded-2xl border border-dashed border-gray-300 px-6 py-10 text-center text-sm text-gray-600" data-test="map-empty">{{ __('properties.list.map_empty') }}</p>
                    @else
                        <div class="mt-4" x-data="propertyMap(@js(['key' => $mapsKey, 'pins' => $pins, 'center' => config('real_estate.map_center'), 'openLabel' => __('properties.list.open')]))" data-test="property-map">
                            <div x-ref="canvas" class="h-[32rem] w-full overflow-hidden rounded-2xl border border-gray-200 bg-gray-100" role="region" aria-label="{{ __('properties.list.map_label') }}"></div>
                            <p x-show="failed" x-cloak class="mt-2 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('properties.list.map_unavailable') }}</p>
                        </div>
                        {{-- The same properties as links, for screen readers and if the map cannot load. --}}
                        <ul class="sr-only">
                            @foreach ($pins as $pin)
                                <li><a href="{{ $pin['url'] }}">{{ $pin['title'] }}, {{ $pin['price'] }}, {{ $pin['location'] }}</a></li>
                            @endforeach
                        </ul>
                    @endif
                @elseif ($properties->isEmpty())
                    <div class="mt-4 rounded-2xl border border-dashed border-gray-300 px-6 py-10 text-center" data-test="properties-empty">
                        <p class="text-sm text-gray-600">{{ __('properties.list.empty') }}</p>
                        <a href="{{ route('contact') }}" class="mt-3 inline-flex text-sm font-medium text-brand-700 underline">{{ __('properties.show.contact') }}</a>
                    </div>
                @else
                    <div class="mt-4 grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($properties as $property)
                            @include('properties._card', ['property' => $property])
                        @endforeach
                    </div>
                    <div class="mt-8">{{ $properties->links() }}</div>
                @endif
            </section>
        </div>
    </div>
</x-layouts.public>
