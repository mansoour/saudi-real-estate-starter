@php
    $store = app(\App\Store\Store::class);
    $field = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
    $address = old('address', $defaults['address'] ?? []);
@endphp
<x-layouts.public :title="__('store.checkout.title')">
    <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8" data-test="checkout"
         x-data="checkoutPage(@js(['quote' => $quote, 'url' => route('store.checkout.quote'), 'country' => $address['country'] ?? '', 'city' => $address['city'] ?? '', 'method' => (int) old('shipping_method_id', $quote['shipping_method_id']), 'payment' => old('payment_method', $quote['payment_methods'][0] ?? '')]))">
        <h1 class="font-display text-3xl font-bold text-gray-900">{{ __('store.checkout.title') }}</h1>
        @guest
            <p class="mt-2 text-sm text-gray-600">{{ __('store.checkout.have_account') }} <a href="{{ route('login') }}" class="font-semibold text-brand-700 underline">{{ __('ui.nav.log_in') }}</a></p>
        @endguest
        @error('checkout')<p role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800" data-test="checkout-error">{{ $message }}</p>@enderror

        <form method="POST" action="{{ route('store.checkout.place') }}" class="mt-6 grid gap-8 lg:grid-cols-[1fr_22rem]" data-test="checkout-form">
            @csrf
            <input type="hidden" name="ships" value="{{ $ships ? 1 : 0 }}">
            <div class="space-y-6">
                <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5" aria-labelledby="contact-title">
                    <h2 id="contact-title" class="font-semibold">{{ __('store.checkout.contact') }}</h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <x-input-label for="name" :value="__('store.checkout.fields.name')" />
                            <input id="name" name="name" value="{{ old('name', $defaults['name']) }}" required maxlength="120" autocomplete="name" class="{{ $field }}">
                            <x-input-error :messages="$errors->get('name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="email" :value="__('store.checkout.fields.email')" />
                            <input id="email" name="email" type="email" value="{{ old('email', $defaults['email']) }}" required maxlength="255" autocomplete="email" dir="ltr" class="{{ $field }}">
                            <x-input-error :messages="$errors->get('email')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="phone" :value="__('store.checkout.fields.phone')" />
                            <input id="phone" name="phone" type="tel" value="{{ old('phone', $defaults['phone']) }}" @required(app(\App\Settings\SettingsService::class)->get('store.phone_required')) maxlength="20" autocomplete="tel" dir="ltr" class="{{ $field }}" placeholder="05XXXXXXXX">
                            <x-input-error :messages="$errors->get('phone')" class="mt-1" />
                        </div>
                    </div>
                </section>

                @if ($ships)
                    <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5" aria-labelledby="address-title">
                        <h2 id="address-title" class="font-semibold">{{ __('store.checkout.address') }}</h2>
                        @if ($countries === [])
                            <p class="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('store.errors.no_shipping') }}</p>
                        @endif
                        @if ($savedAddresses->isNotEmpty())
                            {{-- The member's saved addresses: one picked fills in the fields below. --}}
                            <fieldset class="space-y-2" data-test="saved-addresses">
                                <legend class="text-sm font-medium text-gray-700">{{ __('store.addresses.choose') }}</legend>
                                @foreach ($savedAddresses as $saved)
                                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-3 text-sm has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50">
                                        <input type="radio" name="saved_address" value="{{ $saved->id }}" @checked($loop->first && ! old('address')) @change="useAddress(@js($saved->toShipping()))" class="mt-0.5">
                                        <span>
                                            <span class="font-medium">{{ $saved->label ?: $saved->name }}</span>@if ($saved->is_default) <span class="text-xs text-gray-500">({{ __('store.addresses.default') }})</span>@endif
                                            <span class="block text-gray-600">{{ $saved->summary() }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </fieldset>
                        @endif
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <x-input-label for="country" :value="__('store.checkout.fields.country')" />
                                <select id="country" name="address[country]" x-model="country" @change="refresh()" required class="{{ $field }}">
                                    @foreach ($countries as $code => $countryName)
                                        <option value="{{ $code }}" @selected(($address['country'] ?? '') === $code)>{{ $countryName }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <x-input-label for="city" :value="__('store.checkout.fields.city')" />
                                <input id="city" name="address[city]" x-model="city" @change="refresh()" value="{{ $address['city'] ?? '' }}" required maxlength="80" autocomplete="address-level2" class="{{ $field }}">
                                <x-input-error :messages="$errors->get('address.city')" class="mt-1" />
                            </div>
                            <div>
                                <x-input-label for="district" :value="__('store.checkout.fields.district')" />
                                <input id="district" name="address[district]" value="{{ $address['district'] ?? '' }}" maxlength="80" class="{{ $field }}">
                            </div>
                            <div>
                                <x-input-label for="street" :value="__('store.checkout.fields.street')" />
                                <input id="street" name="address[street]" value="{{ $address['street'] ?? '' }}" required maxlength="160" autocomplete="address-line1" class="{{ $field }}">
                                <x-input-error :messages="$errors->get('address.street')" class="mt-1" />
                            </div>
                            <div>
                                <x-input-label for="building" :value="__('store.checkout.fields.building')" />
                                <input id="building" name="address[building]" value="{{ $address['building'] ?? '' }}" maxlength="40" class="{{ $field }}">
                            </div>
                            <div>
                                <x-input-label for="postal_code" :value="__('store.checkout.fields.postal_code')" />
                                <input id="postal_code" name="address[postal_code]" value="{{ $address['postal_code'] ?? '' }}" maxlength="12" autocomplete="postal-code" dir="ltr" class="{{ $field }}">
                            </div>
                            <div class="sm:col-span-2">
                                <x-input-label for="address_notes" :value="__('store.checkout.fields.notes')" />
                                <input id="address_notes" name="address[notes]" value="{{ $address['notes'] ?? '' }}" maxlength="300" class="{{ $field }}" placeholder="{{ __('store.checkout.notes_placeholder') }}">
                            </div>
                        </div>
                        @auth
                            {{-- Kept in Account → Addresses for next time (an address saved already is not added twice). --}}
                            <label class="flex items-center gap-2 text-sm" data-test="save-address">
                                <input type="hidden" name="save_address" value="0">
                                <input type="checkbox" name="save_address" value="1" class="rounded border-gray-300" @checked(old('save_address', '1') === '1')>
                                {{ __('store.addresses.save_at_checkout') }}
                            </label>
                        @endauth
                    </section>

                    <section class="space-y-3 rounded-2xl border border-gray-200 bg-white p-5" aria-labelledby="shipping-title">
                        <h2 id="shipping-title" class="font-semibold">{{ __('store.checkout.shipping') }}</h2>
                        <p x-show="quote.no_shipping" x-cloak class="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('store.errors.no_shipping') }}</p>
                        <template x-for="option in quote.shipping" :key="option.id">
                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-3" :class="method === option.id ? 'border-brand-600 bg-brand-50' : 'border-gray-200'">
                                <input type="radio" name="shipping_method_id" :value="option.id" x-model.number="method" @change="refresh()" class="mt-1">
                                <span class="flex-1">
                                    <span class="block font-medium" x-text="option.name"></span>
                                    <span class="block text-sm text-gray-600" x-show="option.description || option.days" x-text="[option.days, option.description].filter(Boolean).join(' · ')"></span>
                                </span>
                                <span class="font-semibold tabular-nums" x-text="option.cost_label"></span>
                            </label>
                        </template>
                        <x-input-error :messages="$errors->get('shipping_method_id')" />
                    </section>
                @endif

                <section class="space-y-3 rounded-2xl border border-gray-200 bg-white p-5" aria-labelledby="payment-title">
                    <h2 id="payment-title" class="font-semibold">{{ __('store.checkout.payment') }}</h2>
                    <p x-show="quote.payment_methods.length === 0" x-cloak class="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('store.errors.payment_method') }}</p>
                    @foreach (\App\Models\Order::PAYMENT_METHODS as $method)
                        <label x-show="quote.payment_methods.includes(@js($method))" x-cloak class="flex cursor-pointer items-start gap-3 rounded-xl border p-3" :class="payment === @js($method) ? 'border-brand-600 bg-brand-50' : 'border-gray-200'">
                            <input type="radio" name="payment_method" value="{{ $method }}" x-model="payment" @change="refresh()" class="mt-1">
                            <span>
                                <span class="block font-medium">{{ __('store.payment_methods.'.$method) }}</span>
                                <span class="block text-sm text-gray-600">{{ __('store.checkout.payment_hints.'.$method) }}</span>
                            </span>
                        </label>
                        @if ($method === 'transfer' && $accounts->count() > 1)
                            <div x-show="payment === 'transfer'" x-cloak class="ms-8 space-y-2">
                                @foreach ($accounts as $account)
                                    <label class="flex items-center gap-2 text-sm"><input type="radio" name="payment_account_id" value="{{ $account->id }}" @checked($loop->first)> {{ $account->label ?: $account->account_name }}</label>
                                @endforeach
                            </div>
                        @endif
                    @endforeach
                    <x-input-error :messages="$errors->get('payment_method')" />
                </section>

                <section class="space-y-3 rounded-2xl border border-gray-200 bg-white p-5">
                    <div>
                        <x-input-label for="note" :value="__('store.checkout.fields.note')" />
                        <textarea id="note" name="note" rows="2" maxlength="1000" class="{{ $field }}">{{ old('note') }}</textarea>
                    </div>
                    @if (filled($note[app()->getLocale()] ?? null))
                        <p class="text-sm text-gray-600">{{ $note[app()->getLocale()] }}</p>
                    @endif
                    @if ($whatsapp)
                        {{-- WhatsApp sends business messages only to people who agreed to them. --}}
                        <label class="flex items-start gap-2 text-sm" data-test="whatsapp-updates">
                            <input type="hidden" name="whatsapp_updates" value="0">
                            <input type="checkbox" name="whatsapp_updates" value="1" class="mt-0.5 rounded border-gray-300" @checked(old('whatsapp_updates', '1') === '1')>
                            <span>{{ __('store.checkout.whatsapp_updates') }}<span class="block text-xs text-gray-500">{{ __('store.checkout.whatsapp_updates_hint') }}</span></span>
                        </label>
                    @endif
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="terms" value="1" required class="mt-0.5 rounded border-gray-300" @checked(old('terms'))>
                        <span>{!! __('store.checkout.terms', ['terms' => '<a href="'.e(route('terms')).'" class="text-brand-700 underline" target="_blank">'.e(__('ui.nav.terms')).'</a>', 'refunds' => '<a href="'.e(route('refunds')).'" class="text-brand-700 underline" target="_blank">'.e(__('ui.nav.refunds')).'</a>']) !!}</span>
                    </label>
                    <x-input-error :messages="$errors->get('terms')" />
                </section>
            </div>

            <aside class="h-fit space-y-4 rounded-2xl border border-gray-200 bg-white p-5 lg:sticky lg:top-24" aria-label="{{ __('store.cart.summary') }}">
                <h2 class="font-semibold">{{ __('store.checkout.summary') }}</h2>
                <ul class="space-y-2 text-sm">
                    @foreach ($lines as $line)
                        <li class="flex justify-between gap-3"><span class="min-w-0">{{ $line->name() }}@if ($line->variantName()) <span class="text-gray-500">· {{ $line->variantName() }}</span>@endif <span class="text-gray-500">× {{ $line->quantity }}</span></span><span class="shrink-0 tabular-nums">{{ $store->money($line->total()) }}</span></li>
                    @endforeach
                </ul>
                <dl class="space-y-1 border-t border-gray-100 pt-3 text-sm" aria-live="polite">
                    <div class="flex justify-between"><dt>{{ __('store.totals.subtotal') }}</dt><dd class="tabular-nums" x-text="quote.totals.subtotal"></dd></div>
                    <div class="flex justify-between text-green-700" x-show="quote.totals.discount" x-cloak><dt>{{ __('store.totals.discount') }} <span class="font-mono" dir="ltr" x-text="quote.coupon"></span></dt><dd class="tabular-nums" x-text="quote.totals.discount"></dd></div>
                    <div class="flex justify-between" x-show="quote.totals.shipping !== null"><dt>{{ __('store.totals.shipping') }}</dt><dd class="tabular-nums" x-text="quote.totals.shipping"></dd></div>
                    <div class="flex justify-between" x-show="quote.totals.cod_fee" x-cloak><dt>{{ __('store.totals.cod_fee') }}</dt><dd class="tabular-nums" x-text="quote.totals.cod_fee"></dd></div>
                    <div class="flex justify-between border-t border-gray-100 pt-2 text-base font-semibold"><dt>{{ __('store.totals.total') }}</dt><dd class="tabular-nums" x-text="quote.totals.total"></dd></div>
                    <p class="text-xs text-gray-500" x-show="quote.totals.tax" x-cloak><span x-text="quote.totals.tax_label"></span>: <span x-text="quote.totals.tax"></span></p>
                </dl>
                <button type="submit" :disabled="busy || quote.payment_methods.length === 0 || quote.no_shipping" class="flex w-full items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 py-3 text-sm font-semibold text-on-primary hover:bg-brand-700 disabled:opacity-50" data-test="place-order">
                    @svg('lucide-lock', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('store.checkout.place') }}
                </button>
                <a href="{{ route('cart.show') }}" class="block text-center text-sm text-gray-600 underline">{{ __('store.checkout.back_to_cart') }}</a>
            </aside>
        </form>
    </div>

    <script>
        function checkoutPage(config) {
            return {
                quote: config.quote, country: config.country, city: config.city, method: config.method, payment: config.payment, busy: false,
                async refresh() {
                    this.busy = true;
                    try {
                        const response = await fetch(config.url, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' },
                            body: JSON.stringify({ country: this.country, city: this.city, shipping_method_id: this.method, payment_method: this.payment, email: document.getElementById('email')?.value ?? '' }),
                        });
                        if (response.ok) {
                            this.quote = (await response.json()).data;
                            this.method = this.quote.shipping_method_id;
                            if (! this.quote.payment_methods.includes(this.payment)) { this.payment = this.quote.payment_methods[0] ?? ''; }
                        }
                    } finally {
                        this.busy = false;
                    }
                },
                // A saved address picked: its fields filled in, and shipping worked out again for it.
                useAddress(address) {
                    for (const [name, value] of Object.entries(address)) {
                        const input = document.querySelector('[name="address[' + name + ']"]');
                        if (input && name !== 'country' && name !== 'city') { input.value = value ?? ''; }
                    }
                    this.country = address.country ?? this.country;
                    this.city = address.city ?? '';
                    this.refresh();
                },
            };
        }
    </script>
</x-layouts.public>
