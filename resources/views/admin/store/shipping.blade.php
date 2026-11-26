@php
    $field = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm';
    $store = app(\App\Store\Store::class);
@endphp
<x-layouts.admin :title="__('store.admin.nav.shipping')">
    <x-admin.section-tabs section="store_setup" />
    <p class="max-w-3xl text-sm text-gray-600">{{ __('store.admin.shipping.intro') }}</p>
    @if (session('status'))<p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('store.admin.common.'.session('status')) }}</p>@endif
    @if ($errors->any())<p role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ $errors->first() }}</p>@endif


    <div class="mt-6 space-y-6">
        @forelse ($zones as $zone)
            <section id="zone-{{ $zone->id }}" class="rounded-2xl border border-gray-200 bg-white p-5" data-test="shipping-zone" x-data="{ editZone: false }">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="font-semibold">{{ $zone->localized('name') }} @unless ($zone->is_active)<span class="text-xs font-normal text-gray-500">· {{ __('store.admin.common.hidden') }}</span>@endunless</h2>
                        <p class="text-sm text-gray-600">{{ collect($zone->countries)->map(fn ($code) => \App\Support\Countries::name($code))->implode(', ') }}@if ($zone->cities) · {{ implode(', ', $zone->cities) }}@endif</p>
                    </div>
                    <button type="button" class="text-sm font-medium text-brand-700 underline" @click="editZone = ! editZone">{{ __('store.admin.shipping.edit_zone') }}</button>
                </div>
                <div x-show="editZone" x-cloak class="mt-4">
                    @include('admin.store._zone-form', ['zone' => $zone])
                    <form method="POST" action="{{ route('admin.store.shipping.zones.destroy', $zone) }}" class="mt-2" onsubmit="return confirm(@js(__('store.admin.shipping.delete_zone_confirm')))">@csrf @method('DELETE')<button type="submit" class="text-xs text-red-700 underline">{{ __('store.admin.shipping.delete_zone') }}</button></form>
                </div>

                <ul class="mt-4 divide-y divide-gray-100 rounded-xl border border-gray-100">
                    @foreach ($zone->methods as $method)
                        <li class="p-3 text-sm" x-data="{ edit: false }">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <span>
                                    <span class="font-medium">{{ $method->localized('name') }}</span>
                                    @unless ($method->is_active)<span class="text-xs text-gray-500">· {{ __('store.admin.common.hidden') }}</span>@endunless
                                    <span class="block text-xs text-gray-500">
                                        {{ $method->rate_type === 'free' ? __('store.checkout.free') : $store->money($method->price).($method->rate_type === 'weight' ? ' + '.__('store.admin.shipping.per_kg_short', ['amount' => $store->money($method->per_kg)]) : '') }}
                                        @if ($method->free_over !== null) · {{ __('store.admin.shipping.free_over_short', ['amount' => $store->money($method->free_over)]) }}@endif
                                        @if ($method->cod_allowed) · {{ __('store.payment_methods.cod') }}@if ((float) $method->cod_fee > 0) (+{{ $store->money($method->cod_fee) }})@endif @endif
                                        @if ($method->is_pickup) · {{ __('store.admin.shipping.pickup') }}@endif
                                        @if ($method->carrier) · {{ $method->carrier->name }}@endif
                                    </span>
                                </span>
                                <button type="button" class="text-xs font-medium text-brand-700 underline" @click="edit = ! edit">{{ __('store.admin.orders.edit') }}</button>
                            </div>
                            <div x-show="edit" x-cloak class="mt-3">
                                @include('admin.store._method-form', ['zone' => $zone, 'method' => $method])
                                <form method="POST" action="{{ route('admin.store.shipping.methods.destroy', $method) }}" class="mt-2">@csrf @method('DELETE')<button type="submit" class="text-xs text-red-700 underline">{{ __('store.admin.common.delete') }}</button></form>
                            </div>
                        </li>
                    @endforeach
                </ul>
                <details class="mt-3">
                    <summary class="cursor-pointer text-sm font-medium text-brand-700">{{ __('store.admin.shipping.add_method') }}</summary>
                    <div class="mt-3">@include('admin.store._method-form', ['zone' => $zone, 'method' => null])</div>
                </details>
            </section>
        @empty
            <p class="rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-10 text-center text-sm text-gray-500">{{ __('store.admin.shipping.no_zones') }}</p>
        @endforelse

        <details class="rounded-2xl border border-gray-200 bg-white p-5" @if ($zones->isEmpty()) open @endif>
            <summary class="cursor-pointer font-semibold text-brand-800">{{ __('store.admin.shipping.add_zone') }}</summary>
            <div class="mt-4">@include('admin.store._zone-form', ['zone' => null])</div>
        </details>

        <section id="carriers" class="rounded-2xl border border-gray-200 bg-white p-5" aria-labelledby="carriers-title">
            <h2 id="carriers-title" class="font-semibold">{{ __('store.admin.shipping.carriers') }}</h2>
            <p class="text-sm text-gray-600">{{ __('store.admin.shipping.carriers_intro') }}</p>
            <ul class="mt-3 space-y-3">
                @foreach ($carriers as $carrier)
                    <li>
                        <form method="POST" action="{{ route('admin.store.shipping.carriers.update', $carrier) }}" class="flex flex-wrap items-end gap-3">
                            @csrf @method('PUT')
                            <div><x-input-label :for="'carrier-name-'.$carrier->id" :value="__('store.admin.shipping.carrier_name')" /><x-text-input :id="'carrier-name-'.$carrier->id" name="name" :value="$carrier->name" required maxlength="80" class="mt-1 block w-48" /></div>
                            <div class="flex-1"><x-input-label :for="'carrier-url-'.$carrier->id" :value="__('store.admin.shipping.tracking_url')" /><x-text-input :id="'carrier-url-'.$carrier->id" name="tracking_url" :value="$carrier->tracking_url" maxlength="300" dir="ltr" class="mt-1 block w-full" /></div>
                            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($carrier->is_active) class="rounded border-gray-300"> {{ __('store.admin.common.shown') }}</label>
                            <x-secondary-button type="submit">{{ __('ui.actions.save') }}</x-secondary-button>
                            <button type="submit" form="delete-carrier-{{ $carrier->id }}" class="text-xs text-red-700 underline">{{ __('store.admin.common.delete') }}</button>
                        </form>
                        <form id="delete-carrier-{{ $carrier->id }}" method="POST" action="{{ route('admin.store.shipping.carriers.destroy', $carrier) }}" class="hidden">@csrf @method('DELETE')</form>
                    </li>
                @endforeach
            </ul>
            <form method="POST" action="{{ route('admin.store.shipping.carriers.store') }}" class="mt-4 flex flex-wrap items-end gap-3 border-t border-gray-100 pt-4">
                @csrf
                <div><x-input-label for="new-carrier-name" :value="__('store.admin.shipping.carrier_name')" /><x-text-input id="new-carrier-name" name="name" required maxlength="80" class="mt-1 block w-48" /></div>
                <div class="flex-1"><x-input-label for="new-carrier-url" :value="__('store.admin.shipping.tracking_url')" /><x-text-input id="new-carrier-url" name="tracking_url" maxlength="300" dir="ltr" class="mt-1 block w-full" placeholder="https://carrier.example.test/track?number={number}" /></div>
                <input type="hidden" name="is_active" value="1">
                <x-primary-button>{{ __('store.admin.shipping.add_carrier') }}</x-primary-button>
            </form>
        </section>
    </div>
</x-layouts.admin>
