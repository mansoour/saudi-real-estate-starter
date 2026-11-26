@php($tz = config('saas.business_timezone'))
<x-layouts.admin :title="$coupon->exists ? $coupon->code : __('store.admin.coupons.create')">
    <x-admin.section-tabs section="store_setup" />
    <a href="{{ route('admin.store.coupons.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>

    <form method="POST" action="{{ $coupon->exists ? route('admin.store.coupons.update', $coupon) : route('admin.store.coupons.store') }}" class="mt-4 grid gap-6 lg:grid-cols-2" x-data="{ type: @js(old('type', $coupon->type)) }" data-test="coupon-form">
        @csrf
        @if ($coupon->exists) @method('PUT') @endif
        <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
            <div><x-input-label for="code" :value="__('admin.promo_codes.fields.code')" /><x-text-input id="code" name="code" :value="old('code', $coupon->code)" required maxlength="40" dir="ltr" class="mt-1 block w-full font-mono uppercase" /><x-input-error :messages="$errors->get('code')" class="mt-1" /></div>
            <div><x-input-label for="description" :value="__('admin.promo_codes.fields.description')" /><x-text-input id="description" name="description" :value="old('description', $coupon->description)" maxlength="255" class="mt-1 block w-full" /></div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="type" :value="__('store.admin.coupons.type')" />
                    <select id="type" name="type" x-model="type" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                        @foreach (\App\Models\Coupon::TYPES as $type)<option value="{{ $type }}">{{ __('store.admin.coupons.types.'.$type) }}</option>@endforeach
                    </select>
                </div>
                <div x-show="type !== 'free_shipping'"><x-input-label for="value" :value="__('store.admin.coupons.value')" /><x-text-input id="value" name="value" type="number" step="0.01" min="0" :value="old('value', $coupon->value)" class="mt-1 block w-full" /><x-input-error :messages="$errors->get('value')" class="mt-1" /></div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div><x-input-label for="min_subtotal" :value="__('store.admin.coupons.min_subtotal')" /><x-text-input id="min_subtotal" name="min_subtotal" type="number" step="0.01" min="0" :value="old('min_subtotal', $coupon->min_subtotal)" class="mt-1 block w-full" /></div>
                <div x-show="type === 'percent'"><x-input-label for="max_discount" :value="__('store.admin.coupons.max_discount')" /><x-text-input id="max_discount" name="max_discount" type="number" step="0.01" min="0" :value="old('max_discount', $coupon->max_discount)" class="mt-1 block w-full" /></div>
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $coupon->is_active)) class="rounded border-gray-300"> {{ __('admin.promo_codes.fields.is_active') }}</label>
        </section>
        <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
            <div class="grid gap-4 sm:grid-cols-2">
                <div><x-input-label for="starts_at" :value="__('admin.promo_codes.fields.starts_at')" /><x-text-input id="starts_at" name="starts_at" type="datetime-local" :value="old('starts_at', $coupon->starts_at?->timezone($tz)->format('Y-m-d\TH:i'))" class="mt-1 block w-full" /></div>
                <div><x-input-label for="ends_at" :value="__('admin.promo_codes.fields.ends_at')" /><x-text-input id="ends_at" name="ends_at" type="datetime-local" :value="old('ends_at', $coupon->ends_at?->timezone($tz)->format('Y-m-d\TH:i'))" class="mt-1 block w-full" /><x-input-error :messages="$errors->get('ends_at')" class="mt-1" /></div>
                <div><x-input-label for="max_uses" :value="__('admin.promo_codes.fields.max_uses')" /><x-text-input id="max_uses" name="max_uses" type="number" min="1" :value="old('max_uses', $coupon->max_uses)" class="mt-1 block w-full" /></div>
                <div><x-input-label for="max_uses_per_customer" :value="__('store.admin.coupons.per_customer')" /><x-text-input id="max_uses_per_customer" name="max_uses_per_customer" type="number" min="1" :value="old('max_uses_per_customer', $coupon->max_uses_per_customer)" class="mt-1 block w-full" /></div>
            </div>
            <div>
                <x-input-label for="category_ids" :value="__('store.admin.coupons.categories')" />
                <select id="category_ids" name="category_ids[]" multiple size="4" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                    @foreach ($categories as $category)<option value="{{ $category->id }}" @selected(in_array($category->id, old('category_ids', $coupon->category_ids ?? [])))>{{ $category->localized('name') }}</option>@endforeach
                </select>
            </div>
            <div>
                <x-input-label for="product_ids" :value="__('store.admin.coupons.products')" />
                <select id="product_ids" name="product_ids[]" multiple size="6" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                    @foreach ($products as $product)<option value="{{ $product->id }}" @selected(in_array($product->id, old('product_ids', $coupon->product_ids ?? [])))>{{ $product->localized('name') }}@if ($product->sku) ({{ $product->sku }})@endif</option>@endforeach
                </select>
                <p class="mt-1 text-xs text-gray-500">{{ __('store.admin.coupons.limit_hint') }}</p>
            </div>
        </section>
        <div class="lg:col-span-2"><x-primary-button>{{ __('ui.actions.save') }}</x-primary-button></div>
    </form>
    @if ($coupon->exists)
        <form method="POST" action="{{ route('admin.store.coupons.destroy', $coupon) }}" class="mt-4" onsubmit="return confirm(@js(__('store.admin.coupons.delete_confirm')))">@csrf @method('DELETE')<button type="submit" class="text-sm font-medium text-red-700 underline">{{ __('store.admin.common.delete') }}</button></form>
    @endif
</x-layouts.admin>
