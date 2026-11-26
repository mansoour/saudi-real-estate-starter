{{-- A shipping zone's form (new when $zone is null). --}}
<form method="POST" action="{{ $zone ? route('admin.store.shipping.zones.update', $zone) : route('admin.store.shipping.zones.store') }}" class="space-y-4" data-test="zone-form">
    @csrf
    @if ($zone) @method('PUT') @endif
    <x-admin.localized-field name="name" :label="__('store.admin.shipping.zone_name')" :value="$zone->name ?? []" required />
    <div>
        <x-input-label :for="'countries-'.($zone->id ?? 'new')" :value="__('store.admin.shipping.countries')" />
        <select id="countries-{{ $zone->id ?? 'new' }}" name="countries[]" multiple size="6" required class="{{ $field }}">
            @foreach ($countries as $code => $name)
                <option value="{{ $code }}" @selected(in_array($code, $zone->countries ?? [], true))>{{ $name }}</option>
            @endforeach
        </select>
        <p class="mt-1 text-xs text-gray-500">{{ __('store.admin.shipping.countries_hint') }}</p>
    </div>
    <div>
        <x-input-label :for="'cities-'.($zone->id ?? 'new')" :value="__('store.admin.shipping.cities')" />
        <textarea id="cities-{{ $zone->id ?? 'new' }}" name="cities" rows="2" class="{{ $field }}">{{ implode("\n", $zone->cities ?? []) }}</textarea>
        <p class="mt-1 text-xs text-gray-500">{{ __('store.admin.shipping.cities_hint') }}</p>
    </div>
    <div class="flex flex-wrap items-end gap-4">
        <div><x-input-label :for="'zone-sort-'.($zone->id ?? 'new')" :value="__('store.admin.products.fields.sort_order')" /><x-text-input :id="'zone-sort-'.($zone->id ?? 'new')" name="sort_order" type="number" min="0" :value="$zone->sort_order ?? 0" class="mt-1 block w-24" /></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($zone->is_active ?? true) class="rounded border-gray-300"> {{ __('store.admin.common.shown') }}</label>
        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
    </div>
</form>
