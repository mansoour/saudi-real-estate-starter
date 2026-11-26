{{-- A saved address's fields. Expects $address (a CustomerAddress, or null for a new one), $countries and $prefix (unique ids on the page). --}}
@php
    $field = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
    $value = fn (string $name) => old($name, $address?->{$name});
@endphp
<div class="grid gap-4 sm:grid-cols-2">
    <div>
        <x-input-label :for="$prefix.'-label'" :value="__('store.addresses.fields.label')" />
        <input id="{{ $prefix }}-label" name="label" value="{{ $value('label') }}" maxlength="40" class="{{ $field }}" placeholder="{{ __('store.addresses.label_placeholder') }}">
    </div>
    <div>
        <x-input-label :for="$prefix.'-name'" :value="__('store.addresses.fields.name')" />
        <input id="{{ $prefix }}-name" name="name" value="{{ $value('name') }}" maxlength="120" autocomplete="name" class="{{ $field }}">
    </div>
    <div>
        <x-input-label :for="$prefix.'-phone'" :value="__('store.addresses.fields.phone')" />
        <input id="{{ $prefix }}-phone" name="phone" type="tel" value="{{ $value('phone') }}" maxlength="20" autocomplete="tel" dir="ltr" class="{{ $field }}" placeholder="05XXXXXXXX">
        <x-input-error :messages="$errors->get('phone')" class="mt-1" />
    </div>
    <div>
        <x-input-label :for="$prefix.'-country'" :value="__('store.addresses.fields.country')" />
        <select id="{{ $prefix }}-country" name="country" required class="{{ $field }}">
            @foreach ($countries as $code => $countryName)
                <option value="{{ $code }}" @selected($value('country') === $code)>{{ $countryName }}</option>
            @endforeach
        </select>
        <x-input-error :messages="$errors->get('country')" class="mt-1" />
    </div>
    <div>
        <x-input-label :for="$prefix.'-city'" :value="__('store.addresses.fields.city')" />
        <input id="{{ $prefix }}-city" name="city" value="{{ $value('city') }}" required maxlength="80" autocomplete="address-level2" class="{{ $field }}">
        <x-input-error :messages="$errors->get('city')" class="mt-1" />
    </div>
    <div>
        <x-input-label :for="$prefix.'-district'" :value="__('store.addresses.fields.district')" />
        <input id="{{ $prefix }}-district" name="district" value="{{ $value('district') }}" maxlength="80" class="{{ $field }}">
    </div>
    <div>
        <x-input-label :for="$prefix.'-street'" :value="__('store.addresses.fields.street')" />
        <input id="{{ $prefix }}-street" name="street" value="{{ $value('street') }}" required maxlength="160" autocomplete="address-line1" class="{{ $field }}">
        <x-input-error :messages="$errors->get('street')" class="mt-1" />
    </div>
    <div>
        <x-input-label :for="$prefix.'-building'" :value="__('store.addresses.fields.building')" />
        <input id="{{ $prefix }}-building" name="building" value="{{ $value('building') }}" maxlength="40" class="{{ $field }}">
    </div>
    <div>
        <x-input-label :for="$prefix.'-postal'" :value="__('store.addresses.fields.postal_code')" />
        <input id="{{ $prefix }}-postal" name="postal_code" value="{{ $value('postal_code') }}" maxlength="12" autocomplete="postal-code" dir="ltr" class="{{ $field }}">
    </div>
    <div>
        <x-input-label :for="$prefix.'-notes'" :value="__('store.addresses.fields.notes')" />
        <input id="{{ $prefix }}-notes" name="notes" value="{{ $value('notes') }}" maxlength="300" class="{{ $field }}" placeholder="{{ __('store.checkout.notes_placeholder') }}">
    </div>
</div>
<label class="mt-4 flex items-center gap-2 text-sm">
    <input type="hidden" name="is_default" value="0">
    <input type="checkbox" name="is_default" value="1" class="rounded border-gray-300" @checked((bool) old('is_default', $address?->is_default))>
    {{ __('store.addresses.make_default') }}
</label>
