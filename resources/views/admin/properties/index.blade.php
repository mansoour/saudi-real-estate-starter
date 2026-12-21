<x-layouts.admin :title="__('properties.admin.title')">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-3xl text-sm text-gray-600">{{ __('properties.admin.intro') }}</p>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.properties.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-900" data-test="property-create">@svg('lucide-plus', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('properties.admin.create_sale') }}</a>
            <a href="{{ route('admin.properties.create', ['purpose' => 'rent']) }}" class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-semibold text-brand-800 ring-1 ring-brand-300 hover:bg-brand-50">@svg('lucide-plus', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('properties.admin.create_rent') }}</a>
        </div>
    </div>
    @if (session('status') && Lang::has('properties.admin.flash.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('properties.admin.flash.'.session('status')) }}</p>
    @endif

    {{-- How many in each status; each one filters the list. --}}
    <div class="mt-4 flex flex-wrap gap-2 text-sm">
        <a href="{{ route('admin.properties.index') }}" @class(['rounded-full px-3 py-1 ring-1', 'bg-brand-700 text-white ring-brand-700' => empty($filters['status']), 'bg-white text-gray-700 ring-gray-200' => ! empty($filters['status'])])>{{ __('properties.admin.any_status') }} · {{ array_sum($counts) }}</a>
        @foreach (config('real_estate.statuses') as $status)
            @if (($counts[$status] ?? 0) > 0)
                <a href="{{ route('admin.properties.index', ['status' => $status]) }}" @class(['rounded-full px-3 py-1 ring-1', 'bg-brand-700 text-white ring-brand-700' => ($filters['status'] ?? '') === $status, 'bg-white text-gray-700 ring-gray-200' => ($filters['status'] ?? '') !== $status])>{{ __('properties.statuses.'.$status) }} · {{ $counts[$status] }}</a>
            @endif
        @endforeach
        @if ($licenceAttention > 0 || ($filters['licence'] ?? null))
            <a href="{{ route('admin.properties.index', ['licence' => 'attention']) }}" @class(['inline-flex items-center gap-1.5 rounded-full px-3 py-1 ring-1', 'bg-red-700 text-white ring-red-700' => ($filters['licence'] ?? null), 'bg-red-50 text-red-800 ring-red-200' => ! ($filters['licence'] ?? null)]) data-test="licence-attention">@svg('lucide-badge-alert', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('properties.admin.licence_attention') }} · {{ $licenceAttention }}</a>
        @endif
    </div>

    <form method="GET" class="mt-4 flex flex-wrap items-end gap-3">
        @if (! empty($filters['status']))<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
        <div class="grow sm:grow-0"><x-input-label for="q" :value="__('properties.filters.search')" /><x-text-input id="q" name="q" :value="$filters['q'] ?? ''" :placeholder="__('properties.admin.search')" class="mt-1 w-full sm:w-72" /></div>
        <div>
            <x-input-label for="purpose" :value="__('properties.admin.fields.purpose')" />
            <select id="purpose" name="purpose" class="mt-1 rounded-md border-gray-300 text-sm shadow-sm">
                <option value="">{{ __('properties.filters.any_purpose') }}</option>
                @foreach (config('real_estate.purposes') as $option)<option value="{{ $option }}" @selected(($filters['purpose'] ?? '') === $option)>{{ __('properties.purposes.'.$option) }}</option>@endforeach
            </select>
        </div>
        <div>
            <x-input-label for="type" :value="__('properties.admin.fields.type')" />
            <select id="type" name="type" class="mt-1 rounded-md border-gray-300 text-sm shadow-sm">
                <option value="">{{ __('properties.filters.any_type') }}</option>
                @foreach (array_keys($realEstate->types()) as $option)<option value="{{ $option }}" @selected(($filters['type'] ?? '') === $option)>{{ $realEstate->typeName($option) }}</option>@endforeach
            </select>
        </div>
        <div>
            <x-input-label for="city" :value="__('properties.admin.fields.city')" />
            <select id="city" name="city" class="mt-1 rounded-md border-gray-300 text-sm shadow-sm">
                <option value="">{{ __('properties.filters.any_city') }}</option>
                @foreach ($realEstate->cityCodes() as $option)<option value="{{ $option }}" @selected(($filters['city'] ?? '') === $option)>{{ $realEstate->cityName($option) }}</option>@endforeach
            </select>
        </div>
        <x-secondary-button type="submit">{{ __('properties.admin.filter') }}</x-secondary-button>
    </form>

    @if ($properties->isEmpty())
        <p class="mt-6 rounded-lg border border-dashed border-gray-300 bg-white px-6 py-10 text-center text-sm text-gray-500" data-test="properties-admin-empty">{{ __('properties.admin.empty') }}</p>
    @else
        <div class="mt-4 overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-xs font-medium uppercase text-gray-500">
                    <tr>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('properties.admin.columns.property') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('properties.admin.columns.price') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('properties.admin.columns.status') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('properties.admin.columns.views') }}</th>
                        <th scope="col" class="px-3 py-2"><span class="sr-only">{{ __('admin.common.edit') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($properties as $property)
                        <tr data-test="property-row">
                            <td class="px-3 py-2">
                                <div class="flex items-center gap-3">
                                    @if ($cover = $property->images->first())
                                        <img src="{{ $cover->url(480) }}" alt="" class="h-12 w-16 shrink-0 rounded-md object-cover">
                                    @else
                                        <span class="flex h-12 w-16 shrink-0 items-center justify-center rounded-md bg-gray-100 text-gray-300">@svg('lucide-building-2', 'h-5 w-5', ['aria-hidden' => 'true'])</span>
                                    @endif
                                    <span class="min-w-0">
                                        <a href="{{ route('admin.properties.edit', $property) }}" class="block font-medium text-gray-900 hover:underline">{{ $property->localized('title') }}</a>
                                        <span class="block text-xs text-gray-500"><span class="font-mono" dir="ltr">{{ $property->reference() }}</span> · {{ __('properties.purposes.'.$property->purpose) }} · {{ $realEstate->typeName($property->type) }} · {{ $property->locationLabel() }}</span>
                                        @if (in_array($licenceState = $property->adLicenseState(), ['expired', 'expiring'], true))
                                            <span @class(['mt-1 inline-block rounded-full px-2 py-0.5 text-xs font-medium', 'bg-red-100 text-red-800' => $licenceState === 'expired', 'bg-amber-100 text-amber-800' => $licenceState === 'expiring'])>{{ __('properties.admin.ad_license_badges.'.$licenceState, ['date' => $property->ad_license_expires_on->translatedFormat('j M Y')]) }}</span>
                                        @endif
                                    </span>
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-3 py-2">{{ $property->priceLabel() }}</td>
                            <td class="px-3 py-2">
                                <span @class(['rounded-full px-2 py-0.5 text-xs font-semibold',
                                    'bg-green-100 text-green-800' => $property->status === 'available',
                                    'bg-amber-100 text-amber-800' => $property->status === 'reserved',
                                    'bg-gray-100 text-gray-700' => in_array($property->status, ['draft', 'archived'], true),
                                    'bg-brand-100 text-brand-900' => in_array($property->status, ['sold', 'rented'], true)])>{{ __('properties.statuses.'.$property->status) }}</span>
                                @if ($property->is_featured)<span class="ms-1 text-xs text-gray-500">{{ __('properties.card.featured') }}</span>@endif
                            </td>
                            <td class="px-3 py-2 tabular-nums">{{ \Illuminate\Support\Number::format($property->views) }}</td>
                            <td class="px-3 py-2 text-end">
                                <a href="{{ route('admin.properties.edit', $property) }}" class="text-brand-700 underline">{{ __('admin.common.edit') }}</a>
                                @if ($property->isPublic())
                                    <a href="{{ $property->url() }}" target="_blank" rel="noopener" class="ms-2 text-gray-600 underline">{{ __('properties.admin.view_on_site') }}</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $properties->links() }}</div>
    @endif
</x-layouts.admin>
