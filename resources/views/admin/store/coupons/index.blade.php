@php($store = app(\App\Store\Store::class))
<x-layouts.admin :title="__('store.admin.nav.coupons')">
    <x-admin.section-tabs section="store_setup" />
    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-3xl text-sm text-gray-600">{{ __('store.admin.coupons.intro') }}</p>
        <a href="{{ route('admin.store.coupons.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-900" data-test="coupon-create">@svg('lucide-plus', 'h-4 w-4 text-accent', ['aria-hidden' => 'true']){{ __('store.admin.coupons.create') }}</a>
    </div>
    @if (session('status'))<p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('store.admin.common.'.session('status')) }}</p>@endif

    @if ($coupons->isEmpty())
        <p class="mt-6 rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-10 text-center text-sm text-gray-500">{{ __('store.admin.coupons.empty') }}</p>
    @else
        <div class="mt-6 overflow-x-auto rounded-2xl border border-gray-200 bg-white">
            <table class="min-w-full divide-y divide-gray-100 text-sm">
                <thead class="text-xs uppercase"><tr>
                    @foreach (['code', 'discount', 'limits', 'uses', 'given', 'state'] as $column)
                        <th class="px-4 py-2 text-start font-semibold">{{ __('store.admin.coupons.columns.'.$column) }}</th>
                    @endforeach
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($coupons as $coupon)
                        <tr data-test="coupon-row">
                            <td class="px-4 py-3"><a href="{{ route('admin.store.coupons.edit', $coupon) }}" class="font-mono font-bold text-brand-800 underline" dir="ltr">{{ $coupon->code }}</a>@if ($coupon->description)<span class="block text-xs text-gray-500">{{ $coupon->description }}</span>@endif</td>
                            <td class="px-4 py-3">{{ match ($coupon->type) { 'percent' => __('store.admin.coupons.percent_off', ['percent' => (float) $coupon->value]), 'fixed' => __('store.admin.coupons.amount_off', ['amount' => $store->money($coupon->value)]), default => __('store.admin.coupons.types.free_shipping') } }}</td>
                            <td class="px-4 py-3 text-xs text-gray-600">
                                @if ($coupon->min_subtotal){{ __('store.admin.coupons.min_short', ['amount' => $store->money($coupon->min_subtotal)]) }}<br>@endif
                                @if ($coupon->max_uses){{ __('admin.promo_codes.max_uses', ['count' => $coupon->max_uses]) }}<br>@endif
                                @if ($coupon->ends_at){{ __('admin.promo_codes.until', ['date' => $coupon->ends_at->timezone(config('saas.business_timezone'))->translatedFormat('j M Y')]) }}<br>@endif
                                @if ($coupon->isLimited()){{ __('store.admin.coupons.limited') }}@endif
                            </td>
                            <td class="px-4 py-3 tabular-nums">{{ $uses[$coupon->id] ?? 0 }}</td>
                            <td class="px-4 py-3 tabular-nums">{{ $store->money($discounts[$coupon->id] ?? 0) }}</td>
                            <td class="px-4 py-3"><span @class(['rounded-full px-2 py-0.5 text-xs font-semibold', 'bg-brand-100 text-brand-900' => $coupon->is_active, 'bg-gray-100 text-gray-600' => ! $coupon->is_active])>{{ $coupon->is_active ? __('admin.promo_codes.active') : __('admin.promo_codes.inactive') }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $coupons->links() }}</div>
    @endif
</x-layouts.admin>
