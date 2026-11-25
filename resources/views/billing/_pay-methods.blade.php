{{--
    How to pay, at the checkout and when buying extra uses: each method switched on with its
    logo; a transfer then lists its banks or wallets. Needs the Alpine values method, account
    and transfers, and $methods, $accounts, $reviewHours, $cancelDays and $confirmNote (when
    what is bought starts).
--}}
<fieldset data-test="payment-methods">
    <legend class="text-sm font-semibold text-gray-900">{{ __('billing.checkout.method') }}</legend>
    <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
        @foreach ($methods as $option)
            @php($code = $option['code'])
            <label @class(['relative flex flex-col items-center justify-center gap-2 rounded-2xl border-2 p-3 text-center transition', 'cursor-pointer' => $option['available'], 'cursor-not-allowed border-dashed border-gray-200 bg-gray-50 opacity-60' => ! $option['available']])
                   @if ($option['available']) :class="method === @js($code) ? 'border-brand-700 bg-brand-50' : 'border-gray-200 hover:border-gray-300'" @endif data-test="method-{{ $code }}">
                <input type="radio" name="method" value="{{ $code }}" x-model="method" @disabled(! $option['available']) class="sr-only"
                       @change="account = @js((string) ($accounts->get(\App\Billing\Payments\PaymentMethods::accountKind($code) ?? '')?->first()?->id ?? ''))">
                <span class="flex h-9 w-[72px] items-center justify-center"><img src="{{ \App\Billing\Payments\PaymentMethods::logo($code) }}" alt="{{ __('billing.pay_methods.'.$code) }}" width="72" height="36" class="max-h-full max-w-full object-contain"></span>
                <span class="text-xs font-semibold text-gray-800">{{ __('billing.pay_methods.'.$code) }}</span>
            </label>
        @endforeach
    </div>
    <x-input-error :messages="$errors->get('method')" class="mt-1" />

    {{-- A transfer: which bank or wallet to send to. --}}
    @foreach (['bank' => 'bank_transfer', 'wallet' => 'wallet_transfer'] as $kind => $code)
        @if ($accounts->has($kind))
            <div x-show="method === @js($code)" x-cloak class="mt-4 rounded-2xl border border-gray-200 p-4" data-test="accounts-{{ $kind }}">
                <p class="text-sm font-semibold text-gray-900">{{ __('billing.checkout.choose_'.$kind) }}</p>
                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                    @foreach ($accounts->get($kind) as $item)
                        <label class="flex cursor-pointer items-center gap-3 rounded-xl border p-3 transition" :class="account === @js((string) $item->id) ? 'border-brand-700 bg-brand-50' : 'border-gray-200 hover:border-gray-300'" data-test="account-{{ $item->id }}">
                            <input type="radio" name="account" value="{{ $item->id }}" x-model="account" :disabled="method !== @js($code)" class="text-brand-700 focus:ring-brand-500">
                            @if ($logo = $item->logoUrl())
                                <img src="{{ $logo }}" alt="{{ $item->name() }}" width="36" height="36" class="h-9 w-9 shrink-0 rounded-lg object-cover ring-1 ring-gray-200">
                            @else
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white text-brand-700 ring-1 ring-gray-200">@svg($kind === 'bank' ? 'lucide-landmark' : 'lucide-wallet', 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                            @endif
                            <span class="min-w-0 text-sm font-medium text-gray-900">{{ $item->name() }}</span>
                        </label>
                    @endforeach
                </div>
                <p class="mt-3 flex items-center gap-2 text-xs text-gray-600">@svg('lucide-clock', 'h-4 w-4 shrink-0', ['aria-hidden' => 'true']) {{ __('billing.checkout.methods.transfer_hint', ['hours' => $reviewHours]) }}</p>
            </div>
        @endif
    @endforeach
    <x-input-error :messages="$errors->get('account')" class="mt-1" />

    <ul class="mt-4 space-y-1 text-xs text-gray-600" data-test="order-rules">
        <li class="flex items-center gap-2">@svg('lucide-timer', 'h-4 w-4 shrink-0', ['aria-hidden' => 'true']) <span x-text="transfers.includes(method) ? @js(__('billing.checkout.auto_cancel', ['days' => $cancelDays['transfer']])) : @js(__('billing.checkout.auto_cancel', ['days' => $cancelDays['online']]))">{{ __('billing.checkout.auto_cancel', ['days' => $cancelDays['transfer']]) }}</span></li>
        @if ($confirmNote)
            <li class="flex items-center gap-2">@svg('lucide-calendar-clock', 'h-4 w-4 shrink-0', ['aria-hidden' => 'true']) {{ $confirmNote }}</li>
        @endif
    </ul>
</fieldset>
