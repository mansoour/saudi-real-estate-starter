{{--
    Add or edit an extra-use pack: the feature, how many uses and the discount; the price is
    worked out from the feature's price per use and shown as it is typed. Expects $pack,
    $action, $method and $features (by code, with their price per use). The new pack's form
    reads back what was typed after a failed check.
--}}
@php
    $id = $pack->exists ? 'pack-'.$pack->id : 'pack-new';
    $value = fn (string $field, mixed $default = null) => $pack->exists ? ($pack->{$field} ?? $default) : old($field, $pack->{$field} ?? $default);
    $errorsFor = fn (string $field) => $pack->exists ? [] : $errors->get($field);
    $perUse = $features->map(fn ($feature) => $feature->extra_use_price === null ? null : (float) $feature->extra_use_price)->all();
@endphp
<form method="POST" action="{{ $action }}" class="space-y-4 text-sm" data-test="usage-pack-form"
      x-data="{ feature: @js($value('feature_code', 'ai_writing')), amount: @js((int) $value('amount', 10)), discount: @js((int) $value('discount_percent', 0)), perUse: @js($perUse) }">
    @csrf
    @if ($method !== 'POST') @method($method) @endif

    <div class="grid gap-4 sm:grid-cols-4">
        <div>
            <x-input-label :for="$id.'-feature'" :value="__('admin.usage_packs.feature')" />
            <select id="{{ $id }}-feature" name="feature_code" x-model="feature" required class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                @foreach ($features as $code => $feature)
                    <option value="{{ $code }}" @selected($value('feature_code') === $code)>{{ __('admin.usage_packs.features.'.$code) }}</option>
                @endforeach
            </select>
            <x-input-error :messages="$errorsFor('feature_code')" class="mt-1" />
        </div>
        <div>
            <x-input-label :for="$id.'-amount'" :value="__('admin.usage_packs.amount')" />
            <x-text-input :id="$id.'-amount'" name="amount" type="number" min="1" max="10000" required x-model.number="amount" :value="$value('amount')" class="mt-1 block w-full" />
            <x-input-error :messages="$errorsFor('amount')" class="mt-1" />
        </div>
        <div>
            <x-input-label :for="$id.'-discount'" :value="__('admin.usage_packs.discount')" />
            <x-text-input :id="$id.'-discount'" name="discount_percent" type="number" min="0" max="90" x-model.number="discount" :value="$value('discount_percent', 0)" class="mt-1 block w-full" />
            <x-input-error :messages="$errorsFor('discount_percent')" class="mt-1" />
        </div>
        <div>
            <x-input-label :for="$id.'-sort_order'" :value="__('admin.payment_accounts.sort_order')" />
            <x-text-input :id="$id.'-sort_order'" name="sort_order" type="number" min="0" max="999" :value="$value('sort_order', 0)" class="mt-1 block w-28" />
        </div>
    </div>

    {{-- The price as it will be charged: uses × price per use, less the discount. --}}
    <p class="rounded-md bg-gray-50 px-3 py-2 text-gray-700" data-test="usage-pack-price">
        <span x-show="perUse[feature] !== null" x-text="@js(__('admin.usage_packs.price_preview', ['amount' => '__A__', 'per_use' => '__P__', 'discount' => '__D__', 'price' => '__T__']))
            .replace('__A__', amount).replace('__P__', (perUse[feature] ?? 0).toFixed(2)).replace('__D__', discount || 0)
            .replace('__T__', (Math.round((amount || 0) * (perUse[feature] ?? 0) * (100 - (discount || 0))) / 100).toFixed(2))"></span>
        <span x-show="perUse[feature] === null" x-cloak class="text-amber-800">{{ __('admin.usage_packs.errors.no_price') }}</span>
    </p>

    <label class="flex items-center gap-2">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" @checked($value('is_active', true)) class="rounded border-gray-300">
        {{ __('admin.usage_packs.active') }}
    </label>

    <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
</form>
