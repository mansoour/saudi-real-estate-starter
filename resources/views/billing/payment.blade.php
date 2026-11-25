<x-app-layout>
    <x-slot name="title">{{ __('billing.payment.title') }}</x-slot>

    <x-slot name="header">
        <h1 class="text-xl font-semibold leading-tight text-gray-800">{{ __('billing.payment.title') }}</h1>
    </x-slot>

    @php($tz = config('saas.business_timezone'))
    <div class="py-8">
        <div class="mx-auto max-w-xl px-4 sm:px-6 lg:px-8">
            @if (session('billing-error'))
                <p role="alert" class="mb-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900" data-test="billing-error">{{ __('billing.errors.'.session('billing-error')) }}</p>
            @endif
            <div class="rounded-lg border border-gray-200 bg-white p-6" data-test="payment-{{ $payment->status }}"
                 @if ($payment->isPending() || $payment->inReview())
                     x-data="{ async poll() { try { const r = await fetch(@js(route('billing.status', $payment)), { headers: { Accept: 'application/json' } }); const d = await r.json(); if (d.status !== @js($payment->status)) { location.reload(); } } catch (e) {} } }"
                     x-init="setInterval(() => poll(), 5000)"
                 @endif>
                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div><dt class="text-gray-500">{{ __('billing.payment.plan') }}</dt><dd class="font-medium text-gray-900">{{ $payment->itemLabel() }}</dd></div>
                    <div><dt class="text-gray-500">{{ __('billing.payment.amount') }}</dt><dd class="font-medium text-gray-900">{{ $payment->formattedAmount() }}</dd></div>
                    <div><dt class="text-gray-500">{{ __('billing.payment.reference') }}</dt><dd class="font-mono" dir="ltr">{{ $payment->reference() }}</dd></div>
                    <div><dt class="text-gray-500">{{ __('billing.payment.status') }}</dt><dd><x-payment-status :status="$payment->status" /></dd></div>
                </dl>

                @if ($payment->isTransfer() && in_array($payment->status, ['pending', 'review'], true))
                    {{-- Bank transfer or wallet: where to send the money, then the receipt; staff confirm it within the hours set. --}}
                    @php($account = $payment->paymentAccount)
                    <div class="mt-6 space-y-5 border-t border-gray-100 pt-6" data-test="transfer-instructions">
                        @if (session('billing-status') === 'receipt-received' || $payment->inReview())
                            <div class="flex gap-3 rounded-lg bg-accent/10 p-4 text-sm text-brand-900" role="status" data-test="receipt-received">
                                @svg('lucide-clock', 'mt-0.5 h-5 w-5 shrink-0', ['aria-hidden' => 'true'])
                                <p><span class="font-semibold">{{ __('billing.transfer.received_title') }}</span> {{ __('billing.transfer.received', ['hours' => $reviewHours]) }}</p>
                            </div>
                        @endif

                        @if ($account)
                            <div>
                                <p class="flex items-center gap-2 text-sm font-medium text-gray-900">
                                    @if ($logo = $account->logoUrl())<img src="{{ $logo }}" alt="{{ $account->name() }}" width="28" height="28" class="h-7 w-7 rounded-md object-cover">@endif
                                    {{ $account->kind === 'bank' ? __('billing.transfer.to_bank') : __('billing.transfer.to_wallet', ['wallet' => $account->name()]) }}
                                </p>
                                <dl class="mt-2 divide-y divide-gray-100 rounded-lg border border-gray-200 text-sm">
                                    @foreach (array_filter([
                                        'provider' => $account->name(),
                                        'account_name' => $account->account_name,
                                        'iban' => $account->iban,
                                        'account_number' => $account->account_number,
                                        'phone' => $account->phone,
                                        'amount' => $payment->formattedAmount(),
                                        'reference' => $payment->reference(),
                                    ]) as $field => $text)
                                        <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2" x-data="{ copied: false }">
                                            <dt class="text-gray-500">{{ __('billing.transfer.fields.'.$field) }}</dt>
                                            <dd class="flex items-center gap-2 font-medium text-gray-900">
                                                <span @if (in_array($field, ['iban', 'account_number', 'phone', 'reference'], true)) dir="ltr" class="font-mono" @endif>{{ $text }}</span>
                                                @if (in_array($field, ['iban', 'account_number', 'phone', 'reference', 'amount'], true))
                                                    <button type="button" class="rounded p-1 text-gray-500 hover:bg-gray-100 hover:text-gray-800" :aria-label="copied ? @js(__('billing.transfer.copied')) : @js(__('billing.transfer.copy'))"
                                                            @click="navigator.clipboard?.writeText(@js($field === 'amount' ? number_format((float) $payment->amount, 2, '.', '') : $text)); copied = true; setTimeout(() => copied = false, 1500)">
                                                        <span x-show="! copied">@svg('lucide-copy', 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                                                        <span x-show="copied" x-cloak>@svg('lucide-check', 'h-4 w-4 text-green-600', ['aria-hidden' => 'true'])</span>
                                                    </button>
                                                @endif
                                            </dd>
                                        </div>
                                    @endforeach
                                </dl>
                                @if ($account->localized('note'))
                                    <p class="mt-2 text-xs text-gray-600">{{ $account->localized('note') }}</p>
                                @endif
                                <p class="mt-2 text-xs text-gray-600">{{ __('billing.transfer.write_reference', ['reference' => $payment->reference()]) }}</p>
                            </div>
                        @endif

                        <form method="POST" action="{{ route('billing.transfer-receipt', $payment) }}" enctype="multipart/form-data" class="space-y-2" data-test="receipt-form">
                            @csrf
                            <x-input-label for="receipt" :value="$payment->inReview() ? __('billing.transfer.replace_receipt') : __('billing.transfer.receipt')" />
                            <input id="receipt" name="receipt" type="file" accept="image/png,image/jpeg,image/webp,application/pdf" required class="block w-full text-sm">
                            <p class="text-xs text-gray-500">{{ __('billing.transfer.receipt_hint') }}</p>
                            <x-input-error :messages="$errors->get('receipt')" />
                            <x-primary-button>@svg('lucide-upload', 'h-4 w-4 me-2', ['aria-hidden' => 'true']) {{ __('billing.transfer.send_receipt') }}</x-primary-button>
                        </form>
                        @if ($payment->expires_at && ! $payment->inReview())
                            <p class="text-xs text-gray-500">{{ __('billing.transfer.expires', ['time' => $payment->expires_at->timezone($tz)->format('Y-m-d H:i')]) }}</p>
                        @endif
                        <div class="border-t border-gray-100 pt-4">@include('billing._cancel', ['payment' => $payment])</div>
                    </div>
                @elseif ($payment->isPending())
                    <div class="mt-6 border-t border-gray-100 pt-6 text-center">
                        @php($paymob = app(\App\Billing\Payments\PaymobClient::class))
                        @php($pixelSecret = $payment->provider === 'paymob' && $paymob->embedded() && $payment->created_at->gt(now()->subMinutes(55)) ? $paymob->clientSecret($payment->payment_link) : null)
                        @if ($pixelSecret)
                            {{-- Paymob's own form (Pixel), in its sealed frame: card details never reach this site. --}}
                            <div class="mx-auto max-w-md text-start" data-test="paymob-pixel">
                                <div id="paymob-pixel" class="min-h-48"></div>
                            </div>
                            <script src="{{ \App\Billing\Payments\PaymobClient::PIXEL_SCRIPT }}" type="module"></script>
                            <script type="module">
                                const start = () => {
                                    if (! window.Pixel) { return setTimeout(start, 100); }
                                    new window.Pixel({
                                        publicKey: @js($paymob->publicKey()),
                                        clientSecret: @js($pixelSecret),
                                        paymentMethods: @js(array_values(array_filter(['card', $paymob->supports('APPLE_PAY') ? 'apple-pay' : null]))),
                                        elementId: 'paymob-pixel',
                                        // Paid or not, the page checks the payment's status itself (Paymob's signed callback decides).
                                        afterPaymentComplete: async () => { window.location.reload(); },
                                        // Its wording in the page's language (Pixel has no language option of its own).
                                        customStyle: @js([
                                            'Direction' => app()->getLocale() === 'ar' ? 'rtl' : 'ltr',
                                            'Label_Text' => ['cardLabel' => __('billing.pixel.card'), 'savedCardsLabel' => __('billing.pixel.saved_cards'), 'saveCardConsentLabel' => __('billing.pixel.save_card'), 'cardEndingLabel' => __('billing.pixel.card_ending')],
                                            'Placeholder_Text' => ['holderName' => __('billing.pixel.holder_name'), 'cardNumber' => __('billing.pixel.card_number'), 'expiryDate' => __('billing.pixel.expiry'), 'securityCode' => __('billing.pixel.cvv')],
                                            'Error_Text' => [
                                                'cardNumber' => ['required' => __('billing.pixel.card_number_required'), 'invalid' => __('billing.pixel.card_number_invalid')],
                                                'expiryDate' => ['required' => __('billing.pixel.expiry_required'), 'invalid' => __('billing.pixel.expiry_invalid')],
                                                'securityCode' => __('billing.pixel.cvv_invalid'), 'holderName' => __('billing.pixel.holder_name_required'),
                                            ],
                                            'Button_Text' => ['viewSavedCardsBtn' => __('billing.pixel.view_saved'), 'addNewCardBtn' => __('billing.pixel.add_card'), 'payBtn' => __('billing.pixel.pay')],
                                        ]),
                                    });
                                };
                                start();
                            </script>
                            @if ($payment->payment_link)
                                <a href="{{ $payment->payment_link }}" target="_blank" rel="noopener" class="mt-4 inline-block text-sm text-brand-700 underline" data-test="pay-link">{{ __('billing.payment.open_page') }}</a>
                            @endif
                        @elseif ($payment->payment_link)
                            <a href="{{ $payment->payment_link }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-md bg-primary px-5 py-3 font-medium text-on-primary" data-test="pay-link">
                                @svg('lucide-credit-card', 'h-5 w-5', ['aria-hidden' => 'true']) {{ __('billing.payment.open') }}
                                @svg('lucide-external-link', 'h-4 w-4', ['aria-hidden' => 'true'])
                            </a>
                        @endif
                        <p class="mt-4 flex items-center justify-center gap-2 text-sm text-gray-600" role="status">
                            @svg('lucide-loader-circle', 'h-4 w-4 animate-spin motion-reduce:animate-none', ['aria-hidden' => 'true']) {{ __('billing.payment.waiting') }}
                        </p>
                        @if ($payment->expires_at)
                            <p class="mt-1 text-xs text-gray-500">{{ __('billing.payment.expires', ['time' => $payment->expires_at->timezone($tz)->format('Y-m-d H:i')]) }}</p>
                        @endif
                        <p class="mt-4 text-xs text-gray-500">{{ __('billing.payment.methods_note') }}</p>
                        <div class="mt-6 border-t border-gray-100 pt-4">@include('billing._cancel', ['payment' => $payment])</div>
                    </div>
                @elseif ($payment->isPaid() || $payment->status === 'refunded')
                    <div class="mt-6 border-t border-gray-100 pt-6 text-center">
                        @if ($payment->isPaid())
                            <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-green-100 text-green-700">@svg('lucide-circle-check', 'h-7 w-7', ['aria-hidden' => 'true'])</span>
                            <p class="mt-3 font-semibold text-gray-900">{{ __('billing.payment.paid') }}</p>
                            @if ($payment->isPack())
                                <p class="mt-1 text-sm text-gray-600" data-test="pack-added">{{ __('billing.packs.added', ['pack' => $payment->itemLabel()]) }}</p>
                            @elseif ($payment->subscription?->ends_at)
                                <p class="mt-1 text-sm text-gray-600">{{ __('billing.payment.active_until', ['plan' => $payment->plan->localized('name'), 'date' => $payment->subscription->ends_at->timezone($tz)->format('Y-m-d')]) }}</p>
                            @endif
                        @endif
                        <div class="mt-4 flex flex-wrap justify-center gap-3 text-sm">
                            <a href="{{ route('billing.receipt', $payment) }}" class="rounded-md border border-gray-300 px-4 py-2 font-medium text-gray-700">{{ __('billing.payment.receipt') }}</a>
                            <a href="{{ route('dashboard') }}" class="rounded-md bg-primary px-4 py-2 font-medium text-on-primary">{{ __('billing.payment.to_app') }}</a>
                        </div>
                        <div class="mt-3 flex justify-center">@include('billing._invoice', ['payment' => $payment, 'route' => 'billing.invoice'])</div>
                    </div>
                @else
                    <div class="mt-6 border-t border-gray-100 pt-6 text-center">
                        <p class="text-sm text-gray-700">{{ $payment->failure_reason === 'receipt_rejected' ? __('billing.transfer.rejected') : __('billing.payment.not_paid.'.$payment->status) }}</p>
                        @if ($payment->review_note)
                            <p class="mt-2 whitespace-pre-line rounded-md bg-red-50 p-3 text-sm text-red-800" data-test="review-note">{{ $payment->review_note }}</p>
                        @endif
                        @if ($payment->isPack())
                            <a href="{{ route('packs.index') }}" class="mt-4 inline-block rounded-md bg-primary px-4 py-2 text-sm font-medium text-on-primary">{{ __('billing.payment.try_again') }}</a>
                        @else
                            <a href="{{ route('billing.checkout', [$payment->plan, 'period' => $payment->period]) }}" class="mt-4 inline-block rounded-md bg-primary px-4 py-2 text-sm font-medium text-on-primary">{{ __('billing.payment.try_again') }}</a>
                        @endif
                    </div>
                @endif
            </div>

            <a href="{{ route('billing.index') }}" class="mt-4 inline-block text-sm text-gray-600 underline">{{ __('billing.payment.to_billing') }}</a>
        </div>
    </div>
</x-app-layout>
