{{-- A shipping method's form in a zone (new when $method is null). --}}
@php($id = $method->id ?? 'new-'.$zone->id)
<form method="POST" action="{{ $method ? route('admin.store.shipping.methods.update', $method) : route('admin.store.shipping.methods.store', $zone) }}" class="space-y-4 rounded-xl bg-gray-50 p-4" x-data="{ rate: @js($method->rate_type ?? 'flat'), cod: @js((bool) ($method->cod_allowed ?? false)) }" data-test="method-form">
    @csrf
    @if ($method) @method('PUT') @endif
    <div class="grid gap-4 md:grid-cols-2">
        <x-admin.localized-field name="name" :label="__('store.admin.shipping.method_name')" :value="$method->name ?? []" required />
        <x-admin.localized-field name="description" :label="__('store.admin.shipping.method_description')" :value="$method->description ?? []" />
    </div>
    <div class="grid gap-4 sm:grid-cols-3 lg:grid-cols-6">
        <div>
            <x-input-label :for="'rate-'.$id" :value="__('store.admin.shipping.rate_type')" />
            <select id="rate-{{ $id }}" name="rate_type" x-model="rate" class="{{ $field }}">
                @foreach (\App\Models\ShippingMethod::RATE_TYPES as $type)<option value="{{ $type }}">{{ __('store.admin.shipping.rates.'.$type) }}</option>@endforeach
            </select>
        </div>
        <div x-show="rate !== 'free'"><x-input-label :for="'price-'.$id" :value="__('store.admin.shipping.price')" /><x-text-input :id="'price-'.$id" name="price" type="number" step="0.01" min="0" :value="$method->price ?? 0" class="mt-1 block w-full" /></div>
        <div x-show="rate === 'weight'" x-cloak><x-input-label :for="'perkg-'.$id" :value="__('store.admin.shipping.per_kg')" /><x-text-input :id="'perkg-'.$id" name="per_kg" type="number" step="0.01" min="0" :value="$method->per_kg ?? null" class="mt-1 block w-full" /></div>
        <div x-show="rate !== 'free'"><x-input-label :for="'free-'.$id" :value="__('store.admin.shipping.free_over')" /><x-text-input :id="'free-'.$id" name="free_over" type="number" step="0.01" min="0" :value="$method->free_over ?? null" class="mt-1 block w-full" /></div>
        <div><x-input-label :for="'min-'.$id" :value="__('store.admin.shipping.min_days')" /><x-text-input :id="'min-'.$id" name="min_days" type="number" min="0" :value="$method->min_days ?? null" class="mt-1 block w-full" /></div>
        <div><x-input-label :for="'max-'.$id" :value="__('store.admin.shipping.max_days')" /><x-text-input :id="'max-'.$id" name="max_days" type="number" min="0" :value="$method->max_days ?? null" class="mt-1 block w-full" /></div>
    </div>
    <div class="flex flex-wrap items-end gap-4">
        <div>
            <x-input-label :for="'carrier-'.$id" :value="__('store.admin.orders.carrier')" />
            <select id="carrier-{{ $id }}" name="store_carrier_id" class="{{ $field }}">
                <option value="">—</option>
                @foreach ($carriers as $carrier)<option value="{{ $carrier->id }}" @selected(($method->store_carrier_id ?? null) === $carrier->id)>{{ $carrier->name }}</option>@endforeach
            </select>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="cod_allowed" value="0"><input type="checkbox" name="cod_allowed" value="1" x-model="cod" class="rounded border-gray-300"> {{ __('store.admin.shipping.cod_allowed') }}</label>
        <div x-show="cod" x-cloak><x-input-label :for="'codfee-'.$id" :value="__('store.admin.shipping.cod_fee')" /><x-text-input :id="'codfee-'.$id" name="cod_fee" type="number" step="0.01" min="0" :value="$method->cod_fee ?? 0" class="mt-1 block w-28" /></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_pickup" value="0"><input type="checkbox" name="is_pickup" value="1" @checked($method->is_pickup ?? false) class="rounded border-gray-300"> {{ __('store.admin.shipping.pickup') }}</label>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($method->is_active ?? true) class="rounded border-gray-300"> {{ __('store.admin.common.shown') }}</label>
        <div><x-input-label :for="'msort-'.$id" :value="__('store.admin.products.fields.sort_order')" /><x-text-input :id="'msort-'.$id" name="sort_order" type="number" min="0" :value="$method->sort_order ?? 0" class="mt-1 block w-20" /></div>
        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
    </div>
</form>
