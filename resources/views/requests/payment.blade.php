{{-- A request that costs something (a deposit or the full price, Admin → Properties → Request forms): the amount and where the payment stands, the bank and wallet accounts to transfer it to (Admin → Billing → Payment accounts), Tabby and Tamara when they are on (Admin → Integrations), and the receipt the visitor uploads for staff to confirm. Opened from a signed link. --}}
@php
    $currency = (string) config('saas.currency', 'SAR');
    $amount = \App\Billing\Money::amount((float) $item->payment_amount, $currency);
    $canPay = in_array($item->payment_status, ['pending', 'review'], true);
    $offered = $instalments['offered'];
    $groups = ['bank' => $accounts->where('kind', 'bank'), 'wallet' => $accounts->where('kind', 'wallet')];
@endphp
<x-layouts.public :title="__('requests.payment.title')">
    <section class="mx-auto max-w-3xl px-4 py-12 sm:px-6" data-test="request-payment">
        <div class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-gray-200/70 sm:p-8">
            <p class="home-pill">{{ $item->kindLabel() }} · <span dir="ltr">{{ $item->reference() }}</span></p>
            <h1 class="mt-4 font-display text-3xl font-black text-gray-900">{{ __('requests.payment.title') }}</h1>
            <p class="mt-2 text-gray-600">{{ __($offered !== [] ? 'requests.instalments.intro' : 'requests.payment.intro') }}</p>

            @if (session('status') === 'receipt-sent')
                <p role="status" class="mt-5 rounded-2xl bg-green-50 px-4 py-3 text-sm font-medium text-green-800" data-test="receipt-sent">{{ __('requests.payment.receipt_sent') }}</p>
            @endif

            @foreach (array_filter([session('instalment-message'), ...$instalments['declined']]) as $notice)
                <p role="status" class="mt-5 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-900" data-test="instalment-message">{{ $notice }}</p>
            @endforeach

            <dl class="mt-6 divide-y divide-gray-100 rounded-2xl bg-cream px-5 text-sm">
                @if ($item->property)
                    <div class="flex justify-between gap-4 py-3"><dt class="text-gray-500">{{ __('requests.mail.property') }}</dt><dd class="text-end font-medium text-gray-900">{{ $item->property->localized('title') }}</dd></div>
                @endif
                @if ($item->payment_total !== null)
                    <div class="flex justify-between gap-4 py-3"><dt class="text-gray-500">{{ __('requests.payment.total') }}</dt><dd class="font-medium text-gray-900" data-test="payment-total">{{ \App\Billing\Money::amount((float) $item->payment_total, $currency) }}</dd></div>
                @endif
                <div class="flex justify-between gap-4 py-3"><dt class="text-gray-500">{{ __('requests.payment.modes.'.$item->payment_mode) }}</dt><dd class="font-display text-xl font-black text-brand-800" data-test="payment-amount">{{ $amount }}</dd></div>
                @if ($item->payment_total !== null && (float) $item->payment_total > (float) $item->payment_amount)
                    <div class="flex justify-between gap-4 py-3"><dt class="text-gray-500">{{ __('requests.payment.remaining') }}</dt><dd class="font-medium text-gray-900">{{ \App\Billing\Money::amount((float) $item->payment_total - (float) $item->payment_amount, $currency) }}</dd></div>
                @endif
                <div class="flex justify-between gap-4 py-3"><dt class="text-gray-500">{{ __('requests.payment.status') }}</dt><dd class="font-medium text-gray-900" data-test="payment-status">{{ __('requests.payment.statuses.'.$item->payment_status) }}</dd></div>
            </dl>

            @if ($offered !== [])
                <section class="mt-8" aria-labelledby="instalments-title" data-test="instalments">
                    <h2 id="instalments-title" class="font-display text-xl font-black text-gray-900">{{ __('requests.instalments.title') }}</h2>
                    <form method="POST" action="{{ $item->instalmentsUrl() }}" class="mt-3 space-y-3">
                        @csrf
                        @unless ($item->email)
                            <div>
                                <x-input-label for="instalments-email" :value="__('requests.instalments.email')" :required="true" />
                                <x-text-input id="instalments-email" name="email" type="email" dir="ltr" autocomplete="email" maxlength="255" required :value="old('email')" class="mt-1 block w-full" />
                            </div>
                        @endunless
                        <x-input-error :messages="[...$errors->get('email'), ...$errors->get('provider')]" />
                        @foreach ($offered as $provider)
                            <div class="rounded-2xl border border-gray-200 p-4" data-test="pay-{{ $provider }}">
                                <div class="flex items-center gap-3">
                                    <span class="flex h-9 w-20 shrink-0 items-center justify-center rounded-lg border border-gray-200 bg-[#fff] px-2"><img src="{{ asset("images/payments/{$provider}.svg") }}" alt="" class="max-h-5 w-full object-contain"></span>
                                    <h3 class="font-semibold text-gray-900">{{ __('requests.instalments.names.'.$provider) }}</h3>
                                </div>
                                <p class="mt-2 text-sm text-gray-600">{{ __('requests.instalments.hints.'.$provider) }}</p>
                                <x-instalments place="payment" :only="$provider" :amount="$item->payment_amount" class="mt-3" />
                                <button type="submit" name="provider" value="{{ $provider }}" class="home-btn mt-4 w-full justify-center">{{ __('requests.instalments.pay', ['provider' => __('requests.instalments.providers.'.$provider)]) }}</button>
                            </div>
                        @endforeach
                    </form>
                </section>
            @endif

            @if ($item->payment_status === 'paid')
                <p class="mt-6 rounded-2xl bg-sage p-4 text-sm text-brand-900">{{ __('requests.payment.paid_note') }}</p>
            @elseif ($canPay && $accounts->isEmpty() && $offered === [])
                <p class="mt-6 rounded-2xl bg-sage p-4 text-sm text-brand-900" data-test="payment-soon">{{ __('requests.payment.no_accounts') }}</p>
            @elseif ($canPay && $accounts->isNotEmpty())
                @if ($item->payment_status === 'review')
                    <p class="mt-6 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-900" data-test="receipt-in-review">{{ __('requests.payment.in_review') }}</p>
                @elseif ($item->receipt_path)
                    <p class="mt-6 rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-800" data-test="receipt-rejected">{{ $item->receipt_note ? __('requests.payment.rejected', ['note' => $item->receipt_note]) : __('requests.payment.rejected_plain') }}</p>
                @endif

                <form method="POST" action="{{ $item->receiptUrl() }}" enctype="multipart/form-data" class="mt-8 space-y-6" data-test="receipt-form"
                      x-data="{ account: @js((string) old('payment_account_id', $item->payment_account_id ?? '')), copied: null, copy(text, key) { navigator.clipboard?.writeText(text); this.copied = key; setTimeout(() => this.copied = null, 1500) } }">
                    @csrf
                    <h2 class="font-display text-xl font-black text-gray-900">{{ __($offered !== [] ? 'requests.instalments.or_transfer' : 'requests.payment.how_title') }}</h2>
                    @foreach ($groups as $kind => $group)
                        @if ($group->isNotEmpty())
                            <fieldset>
                                <legend class="text-sm font-semibold text-gray-700">{{ __('requests.payment.'.($kind === 'bank' ? 'banks' : 'wallets')) }}</legend>
                                <div @class(['mt-3 grid gap-3', 'sm:grid-cols-2' => $kind === 'wallet'])>
                                    @foreach ($group as $account)
                                        <label class="block cursor-pointer rounded-2xl border border-gray-200 p-4 transition has-[:checked]:border-brand-700 has-[:checked]:bg-brand-50/40" data-test="payment-account-{{ $account->provider }}">
                                            <span class="flex items-center gap-3">
                                                <input type="radio" name="payment_account_id" value="{{ $account->id }}" x-model="account" class="h-4 w-4 border-gray-300 text-brand-700" required>
                                                @if ($logo = $account->logoUrl())
                                                    <img src="{{ $logo }}" alt="" @class(['shrink-0 object-contain', 'h-8 w-auto max-w-[7rem]' => $kind === 'bank', 'h-9 w-9 rounded-xl' => $kind === 'wallet']) loading="lazy">
                                                @else
                                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-800 to-brand-600 text-accent" aria-hidden="true">@svg($kind === 'bank' ? 'lucide-landmark' : 'lucide-smartphone', 'h-5 w-5')</span>
                                                @endif
                                                <span class="font-semibold text-gray-900">{{ $account->name() }}</span>
                                            </span>
                                            <dl class="mt-3 space-y-2 text-sm">
                                                @foreach (array_filter(['account_name' => $account->account_name, 'iban' => $account->iban, 'account_number' => $account->account_number, 'wallet_phone' => $account->phone]) as $field => $value)
                                                    <div class="flex items-center justify-between gap-3">
                                                        <dt class="text-gray-500">{{ __('requests.payment.'.$field) }}</dt>
                                                        <dd class="flex min-w-0 items-center gap-2">
                                                            <span @class(['truncate text-gray-900', 'font-mono' => $field !== 'account_name']) @if ($field !== 'account_name') dir="ltr" @endif>{{ $value }}</span>
                                                            @if ($field !== 'account_name')
                                                                <button type="button" @click.prevent="copy(@js($value), @js($account->id.$field))" class="shrink-0 rounded-md px-2 py-0.5 text-xs font-semibold text-brand-700 ring-1 ring-brand-200 hover:bg-brand-50">
                                                                    <span x-show="copied !== @js($account->id.$field)">{{ __('requests.payment.copy') }}</span>
                                                                    <span x-show="copied === @js($account->id.$field)" x-cloak>{{ __('requests.payment.copied') }}</span>
                                                                </button>
                                                            @endif
                                                        </dd>
                                                    </div>
                                                @endforeach
                                            </dl>
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endif
                    @endforeach
                    <x-input-error :messages="$errors->get('payment_account_id')" />

                    <div>
                        <label for="receipt" class="block text-sm font-medium text-gray-900">{{ __('requests.payment.receipt') }}</label>
                        <input id="receipt" name="receipt" type="file" accept="image/*,application/pdf" required class="mt-2 block w-full text-sm">
                        <x-input-error :messages="$errors->get('receipt')" class="mt-1" />
                    </div>
                    <button type="submit" class="home-btn w-full justify-center" data-test="send-receipt">
                        @svg('lucide-upload', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('requests.payment.send_receipt') }}
                    </button>
                </form>
            @endif
            <p class="mt-6 text-sm text-gray-500">{{ __('requests.payment.reference', ['reference' => $item->reference()]) }}</p>
        </div>
    </section>
</x-layouts.public>
