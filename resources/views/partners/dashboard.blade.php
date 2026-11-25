<x-app-layout>
    <x-slot name="title">{{ __('partners.dashboard.title') }}</x-slot>
    <x-slot name="header">
        <h1 class="flex items-center gap-2 text-xl font-semibold leading-tight text-gray-800">@svg('lucide-handshake', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']){{ __('partners.dashboard.title') }}</h1>
    </x-slot>

    @php
        $money = fn (array $totals) => collect($totals)->map(fn ($amount, $currency) => \App\Billing\PlanPresenter::amount($amount, $currency))->implode(' · ') ?: \App\Billing\PlanPresenter::amount(0, 'SAR');
        $date = fn ($value) => $value?->timezone(config('saas.business_timezone'))->translatedFormat('j M Y');
    @endphp

    <div class="py-8">
        <div class="mx-auto max-w-5xl space-y-6 px-4 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-gray-600">{{ __('partners.dashboard.intro') }}</p>
                @if (app(\App\Support\SitePages::class)->url('partners'))
                <a href="{{ route('partners.show') }}#terms" class="text-sm text-brand-700 underline">{{ __('partners.dashboard.terms_link') }}</a>
                @endif
            </div>
            @if (session('status') && Lang::has('partners.dashboard.flash.'.session('status')))
                <p role="status" @class(['rounded-lg p-3 text-sm', 'bg-amber-50 text-amber-800' => session('status') === 'request-refused', 'bg-green-50 text-green-800' => session('status') !== 'request-refused'])>{{ __('partners.dashboard.flash.'.session('status'), ['amount' => $minPayout, 'days' => $payoutDays]) }}</p>
            @endif

            @unless ($partner->isApproved())
                <p class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" data-test="partner-not-approved">{{ __('partners.dashboard.not_approved', ['status' => __('partners.statuses.'.$partner->status)]) }}</p>
            @endunless

            <x-admin.stats data-test="partner-balances" :items="[
                ['label' => __('partners.dashboard.balances.pending'), 'value' => $money($balances['pending']), 'icon' => 'hourglass', 'tone' => 'amber'],
                ['label' => __('partners.dashboard.balances.available'), 'value' => $money($balances['available']), 'icon' => 'wallet', 'tone' => 'accent'],
                ['label' => __('partners.dashboard.balances.paid'), 'value' => $money($balances['paid']), 'icon' => 'banknote', 'tone' => 'brand'],
            ]" />
            {{-- Asking for the ready amount: sent within the promised days. --}}
            <div class="-mt-2 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-gray-200 bg-white p-4" data-test="partner-request">
                <p class="text-sm text-gray-600">{{ $partner->payout_requested_at ? __('partners.dashboard.requested_on', ['date' => $date($partner->payout_requested_at), 'days' => $payoutDays]) : __('partners.dashboard.minimum', ['amount' => $minPayout, 'days' => $payoutDays]) }}</p>
                @if ($partner->isApproved() && ! $partner->payout_requested_at)
                    <form method="POST" action="{{ route('partners.request-payout') }}">@csrf
                        <button type="submit" @disabled(($balances['available']['SAR'] ?? 0) < $minPayout || ! $partner->hasBankDetails()) class="inline-flex items-center gap-2 rounded-xl bg-brand-800 px-4 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">@svg('lucide-send', 'h-4 w-4 text-accent', ['aria-hidden' => 'true']){{ __('partners.dashboard.request') }}</button>
                    </form>
                @endif
            </div>

            {{-- Codes and their share links --}}
            <section class="rounded-2xl border border-gray-200 bg-white p-5" data-test="partner-codes">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">@svg('lucide-ticket-percent', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']){{ __('partners.dashboard.codes') }}</h2>
                @forelse ($codes as ['code' => $code, 'stats' => $stats])
                    <div class="mt-4 rounded-xl border border-gray-100 bg-cream p-4" x-data="{ copied: false }">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <p class="font-mono text-xl font-bold tracking-wider text-brand-800" dir="ltr">{{ $code->code }}</p>
                            <div class="flex flex-wrap gap-2 text-xs">
                                <span class="rounded-full bg-brand-50 px-2.5 py-1 font-semibold text-brand-800">{{ __('partners.dashboard.discount', ['percent' => $code->discount_percent]) }}</span>
                                <span class="rounded-full bg-brand-100 px-2.5 py-1 font-semibold text-brand-900">{{ __('partners.dashboard.commission', ['percent' => $code->commissionPercent()]) }}</span>
                                @unless ($code->is_active)<span class="rounded-full bg-gray-200 px-2.5 py-1 text-gray-700">{{ __('partners.dashboard.inactive') }}</span>@endunless
                            </div>
                        </div>
                        <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                            <span class="text-gray-500">{{ __('partners.dashboard.share') }}</span>
                            <code class="rounded-lg bg-white px-2 py-1 text-xs ring-1 ring-gray-200" dir="ltr">{{ route('partners.link', $code->code) }}</code>
                            <button type="button" class="rounded-lg bg-brand-800 px-2.5 py-1 text-xs font-semibold text-white" @click="navigator.clipboard?.writeText(@js(route('partners.link', $code->code))); copied = true; setTimeout(() => copied = false, 1500)" x-text="copied ? @js(__('partners.dashboard.copied')) : @js(__('partners.dashboard.copy'))">{{ __('partners.dashboard.copy') }}</button>
                            <span x-data="{ copied: false }"><button type="button" class="inline-flex items-center gap-1 rounded-lg bg-white px-2 py-1 text-xs font-semibold text-brand-800 ring-1 ring-gray-200 hover:bg-gray-50" data-test="copy-code"
                                        @click="navigator.clipboard?.writeText(@js($code->code)); copied = true; setTimeout(() => copied = false, 1500)">@svg('lucide-copy', 'h-3.5 w-3.5', ['aria-hidden' => 'true'])<span x-text="copied ? @js(__('partners.dashboard.copied')) : @js(__('partners.dashboard.copy_code'))">{{ __('partners.dashboard.copy_code') }}</span></button></span>
                        </div>
                        <p class="mt-2 text-xs text-gray-600">{{ trans_choice('partners.dashboard.uses', $stats['uses'], ['count' => $stats['uses']]) }} · {{ __('partners.dashboard.earned') }}: {{ $money($stats['commission']) }}</p>
                    </div>
                @empty
                    <p class="mt-3 text-sm text-gray-500">{{ __('partners.dashboard.no_codes') }}</p>
                @endforelse
            </section>

            <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
                {{-- Earnings --}}
                <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white" data-test="partner-earnings">
                    <h2 class="flex items-center gap-2 p-5 pb-3 font-semibold text-gray-900">@svg('lucide-coins', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']){{ __('partners.dashboard.history') }}</h2>
                    @if ($commissions->isEmpty())
                        <p class="px-5 pb-5 text-sm text-gray-500">{{ __('partners.dashboard.no_history') }}</p>
                    @else
                        <ul class="divide-y divide-gray-100 text-sm">
                            @foreach ($commissions as $commission)
                                @php
                                    $state = $commission->state();
                                @endphp
                                <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-3">
                                    <span>
                                        <span class="font-semibold tabular-nums text-gray-900">{{ \App\Billing\PlanPresenter::amount((float) $commission->amount, $commission->currency) }}</span>
                                        <span class="ms-2 text-xs text-gray-500">{{ $commission->amount < 0 ? __('partners.dashboard.refund_adjustment') : ($commission->promoCode?->code.' · '.$commission->percent.'%') }} · {{ $date($commission->created_at) }}</span>
                                        {{-- What was bought (never who bought it). --}}
                                        @if ($commission->payment)
                                            <span class="mt-0.5 block text-xs text-gray-600" data-test="earning-purchase">{{ __('partners.dashboard.purchase', ['plan' => $commission->payment->plan?->localized('name'), 'period' => __('billing.periods.'.$commission->payment->period), 'amount' => \App\Billing\PlanPresenter::amount((float) $commission->payment->amount, $commission->payment->currency)]) }}</span>
                                        @endif
                                    </span>
                                    <span @class(['rounded-full px-2.5 py-0.5 text-xs font-semibold', 'bg-amber-100 text-amber-800' => $state === 'pending', 'bg-brand-100 text-brand-900' => $state === 'available', 'bg-brand-50 text-brand-800' => $state === 'paid', 'bg-gray-100 text-gray-600' => $state === 'reversed'])>
                                        {{ __("partners.dashboard.states.{$state}") }}@if ($state === 'pending') · {{ __('partners.dashboard.available_on', ['date' => $date($commission->available_at)]) }}@endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($commissions->hasPages())<div class="border-t border-gray-100 p-4">{{ $commissions->links() }}</div>@endif
                    @endif
                </section>

                <div class="space-y-6">
                    {{-- Where to send the money: a wallet (mobile number) or a bank (IBAN). --}}
                    <section class="rounded-2xl border border-gray-200 bg-white p-5" data-test="partner-bank" x-data="{ method: @js(old('payout_method', $partner->payout_method ?? '')), wallets: @js(\App\Models\Partner::WALLETS) }">
                        <h2 class="flex items-center gap-2 font-semibold text-gray-900">@svg('lucide-landmark', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']){{ __('partners.dashboard.bank') }}</h2>
                        <p class="mt-1 text-xs text-gray-500">{{ __('partners.dashboard.bank_hint') }}</p>
                        @if ($partner->hasBankDetails())
                            <p class="mt-2 rounded-lg bg-brand-50 px-3 py-1.5 text-xs text-brand-800">{{ __('partners.methods.'.$partner->payout_method) }} · {{ $partner->usesWallet() ? __('partners.dashboard.phone_saved') : __('partners.dashboard.iban_saved', ['last4' => $partner->iban_last4]) }}</p>
                        @endif
                        <form method="POST" action="{{ route('partners.bank') }}" class="mt-3 space-y-3">
                            @csrf
                            @method('PUT')
                            <div>
                                <x-input-label for="payout_method" :value="__('partners.dashboard.method')" />
                                <select id="payout_method" name="payout_method" x-model="method" required class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                                    <option value="">{{ __('partners.dashboard.choose_method') }}</option>
                                    <optgroup label="{{ __('partners.dashboard.wallets') }}">
                                        @foreach (\App\Models\Partner::WALLETS as $method)<option value="{{ $method }}">{{ __("partners.methods.{$method}") }}</option>@endforeach
                                    </optgroup>
                                    <optgroup label="{{ __('partners.dashboard.banks') }}">
                                        @foreach (\App\Models\Partner::BANKS as $method)<option value="{{ $method }}">{{ __("partners.methods.{$method}") }}</option>@endforeach
                                    </optgroup>
                                </select>
                                <x-input-error :messages="$errors->get('payout_method')" class="mt-1" />
                            </div>
                            <div>
                                <x-input-label for="account_holder" :value="__('partners.dashboard.account_holder')" />
                                <x-text-input id="account_holder" name="account_holder" :value="old('account_holder', $partner->account_holder)" required maxlength="120" class="mt-1 block w-full" />
                                <p class="mt-1 text-xs text-gray-500">{{ __('partners.dashboard.holder_hint') }}</p>
                                <x-input-error :messages="$errors->get('account_holder')" class="mt-1" />
                            </div>
                            <div x-show="method && wallets.includes(method)" x-cloak>
                                <x-input-label for="payout_phone" :value="__('partners.dashboard.wallet_phone')" />
                                <x-text-input id="payout_phone" name="payout_phone" type="tel" inputmode="numeric" maxlength="10" pattern="05[0-9]{8}" dir="ltr" placeholder="05XXXXXXXX" class="mt-1 block w-full" />
                                <p class="mt-1 text-xs text-gray-500">{{ __('partners.dashboard.phone_hint') }}</p>
                                <x-input-error :messages="$errors->get('payout_phone')" class="mt-1" />
                            </div>
                            <div x-show="method && ! wallets.includes(method)" x-cloak>
                                <x-input-label for="iban" :value="__('partners.dashboard.iban')" />
                                <x-text-input id="iban" name="iban" dir="ltr" placeholder="SA00 0000 0000 0000 0000 0000" class="mt-1 block w-full font-mono" />
                                <x-input-error :messages="$errors->get('iban')" class="mt-1" />
                            </div>
                            <x-primary-button class="w-full justify-center">{{ __('partners.dashboard.save_bank') }}</x-primary-button>
                        </form>
                    </section>

                    {{-- Payouts --}}
                    <section class="rounded-2xl border border-gray-200 bg-white p-5" data-test="partner-payouts">
                        <h2 class="flex items-center gap-2 font-semibold text-gray-900">@svg('lucide-banknote', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']){{ __('partners.dashboard.payouts') }}</h2>
                        @forelse ($payouts as $payout)
                            <div class="mt-3 flex items-center justify-between gap-2 text-sm">
                                <span><span class="font-semibold tabular-nums">{{ \App\Billing\PlanPresenter::amount((float) $payout->amount, $payout->currency) }}</span><span class="block text-xs text-gray-500" dir="auto">{{ __('partners.dashboard.reference', ['reference' => $payout->reference]) }}</span>@if ($payout->receipt_path)<a href="{{ route('partners.receipt', $payout) }}" target="_blank" rel="noopener" class="text-xs text-brand-700 underline">{{ __('partners.dashboard.receipt') }}</a>@endif</span>
                                <span class="text-xs text-gray-500">{{ $date($payout->paid_at) }}</span>
                            </div>
                        @empty
                            <p class="mt-2 text-sm text-gray-500">{{ __('partners.dashboard.no_payouts') }}</p>
                        @endforelse
                    </section>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
