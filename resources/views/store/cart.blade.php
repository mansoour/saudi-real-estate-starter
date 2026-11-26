@php($store = app(\App\Store\Store::class))
<x-layouts.public :title="__('store.cart.title')">
    <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8" data-test="cart">
        <h1 class="font-display text-3xl font-bold text-gray-900">{{ __('store.cart.title') }}</h1>

        @if (session('cart-status') === 'coupon-applied')
            <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('store.cart.coupon_applied') }}</p>
        @endif

        @if ($lines->isEmpty())
            <div class="mt-8 rounded-2xl border border-dashed border-gray-300 px-6 py-12 text-center" data-test="cart-empty">
                <p class="text-gray-600">{{ __('store.cart.empty') }}</p>
                <a href="{{ route('shop.index') }}" class="mt-4 inline-flex rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-on-primary hover:bg-brand-700">{{ __('store.cart.continue') }}</a>
            </div>
        @else
            <div class="mt-6 grid gap-8 lg:grid-cols-[1fr_22rem]">
                <ul class="divide-y divide-gray-100 rounded-2xl border border-gray-200 bg-white">
                    @foreach ($lines as $line)
                        @php($cover = $line->variant?->image ?? $line->product->images->first())
                        <li class="flex gap-4 p-4" data-test="cart-line">
                            <a href="{{ $line->product->url() }}" class="h-20 w-20 shrink-0 overflow-hidden rounded-lg bg-gray-50">
                                @if ($cover)<img src="{{ $cover->url(480) }}" alt="" class="h-full w-full object-cover">@endif
                            </a>
                            <div class="min-w-0 flex-1">
                                <a href="{{ $line->product->url() }}" class="font-semibold text-gray-900 hover:underline">{{ $line->name() }}</a>
                                @if ($line->variantName())<p class="text-sm text-gray-600">{{ $line->variantName() }}</p>@endif
                                <p class="text-sm text-gray-600">{{ $store->money($line->unitPrice) }}</p>
                                @if ($line->problem)
                                    <p class="mt-1 text-sm font-medium text-red-700" role="alert">{{ __('store.cart.problems.'.$line->problem, ['count' => (int) $line->available]) }}</p>
                                @endif
                                <div class="mt-2 flex flex-wrap items-center gap-3">
                                    <form method="POST" action="{{ route('cart.update', $line->item) }}" class="flex items-center gap-2">
                                        @csrf @method('PATCH')
                                        <label for="qty-{{ $line->item->id }}" class="sr-only">{{ __('store.cart.quantity') }}</label>
                                        <input id="qty-{{ $line->item->id }}" type="number" name="quantity" min="0" max="99" value="{{ $line->quantity }}" class="w-20 rounded-md border-gray-300 text-sm shadow-sm" onchange="this.form.submit()">
                                        <noscript><button type="submit" class="text-sm text-brand-700 underline">{{ __('store.cart.update') }}</button></noscript>
                                    </form>
                                    <form method="POST" action="{{ route('cart.remove', $line->item) }}">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="text-sm text-gray-600 underline hover:text-red-700">{{ __('store.cart.remove') }}</button>
                                    </form>
                                </div>
                            </div>
                            <p class="shrink-0 font-semibold tabular-nums">{{ $store->money($line->total()) }}</p>
                        </li>
                    @endforeach
                </ul>

                <aside class="h-fit space-y-4 rounded-2xl border border-gray-200 bg-white p-5" aria-label="{{ __('store.cart.summary') }}">
                    <form method="POST" action="{{ route('cart.coupon') }}" class="space-y-2" data-test="coupon-form">
                        @csrf
                        <label for="coupon" class="text-sm font-medium text-gray-700">{{ __('store.cart.coupon') }}</label>
                        @if ($coupon)
                            <p class="flex items-center justify-between rounded-md bg-brand-50 px-3 py-2 text-sm"><span class="font-mono font-semibold" dir="ltr">{{ $coupon->code }}</span></p>
                        @else
                            <div class="flex gap-2">
                                <input id="coupon" name="code" value="{{ old('code') }}" maxlength="40" dir="ltr" class="block w-full rounded-md border-gray-300 font-mono text-sm uppercase shadow-sm">
                                <x-secondary-button type="submit">{{ __('store.cart.apply') }}</x-secondary-button>
                            </div>
                        @endif
                        <x-input-error :messages="$errors->get('code')" />
                        @if ($couponProblem)
                            <p class="text-sm text-red-700">{{ __('store.errors.coupon_'.$couponProblem) }}</p>
                        @endif
                    </form>
                    @if ($coupon)
                        <form method="POST" action="{{ route('cart.coupon.remove') }}">@csrf @method('DELETE')<button type="submit" class="text-sm text-gray-600 underline">{{ __('store.cart.remove_coupon') }}</button></form>
                    @endif

                    <dl class="space-y-1 border-t border-gray-100 pt-4 text-sm">
                        <div class="flex justify-between"><dt>{{ __('store.totals.subtotal') }}</dt><dd class="tabular-nums">{{ $store->money($totals['subtotal']) }}</dd></div>
                        @if ($totals['discount'] > 0)
                            <div class="flex justify-between text-green-700"><dt>{{ __('store.totals.discount') }}</dt><dd class="tabular-nums">−{{ $store->money($totals['discount']) }}</dd></div>
                        @endif
                        @if ($totals['requires_shipping'])
                            <div class="flex justify-between text-gray-600"><dt>{{ __('store.totals.shipping') }}</dt><dd>{{ $totals['free_shipping'] ? __('store.checkout.free') : __('store.cart.shipping_at_checkout') }}</dd></div>
                        @endif
                        <div class="flex justify-between border-t border-gray-100 pt-2 text-base font-semibold"><dt>{{ __('store.totals.total') }}</dt><dd class="tabular-nums">{{ $store->money($totals['total']) }}</dd></div>
                        @if ($totals['tax'] > 0)
                            <p class="text-xs text-gray-500">{{ $totals['prices_include_tax'] ? __('store.totals.tax_included', ['percent' => $totals['tax_percent']]) : __('store.totals.tax', ['percent' => $totals['tax_percent']]) }}: {{ $store->money($totals['tax']) }}</p>
                        @endif
                    </dl>

                    @if ($minimum > 0 && $totals['subtotal'] < $minimum)
                        <p class="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('store.errors.minimum', ['amount' => $store->money($minimum)]) }}</p>
                    @elseif ($lines->contains(fn ($line) => $line->problem !== null))
                        <p class="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('store.cart.fix_problems') }}</p>
                    @else
                        <a href="{{ route('store.checkout') }}" class="flex w-full items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 py-3 text-sm font-semibold text-on-primary hover:bg-brand-700" data-test="go-to-checkout">{{ __('store.cart.checkout') }}</a>
                    @endif
                    <a href="{{ route('shop.index') }}" class="block text-center text-sm text-gray-600 underline">{{ __('store.cart.continue') }}</a>
                </aside>
            </div>
        @endif
    </div>
</x-layouts.public>
