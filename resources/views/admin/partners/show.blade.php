<x-layouts.admin :title="$partner->full_name">
    <x-admin.section-tabs section="marketing" />
    <a href="{{ route('admin.partners.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>
    @php
        $money = fn (array $totals) => collect($totals)->map(fn ($amount, $currency) => \App\Billing\PlanPresenter::amount($amount, $currency))->implode(' · ') ?: \App\Billing\PlanPresenter::amount(0, 'SAR');
        $date = fn ($value) => $value?->timezone(config('saas.business_timezone'))->translatedFormat('j M Y');
        $manage = auth()->user()->can(\App\Enums\Permission::BillingManage->value);
    @endphp

    @if (session('status') && Lang::has('admin.partners_admin.status.'.session('status')))
        <p role="status" @class(['mt-4 rounded-md px-3 py-2 text-sm', 'bg-amber-50 text-amber-800' => session('status') === 'nothing-to-pay', 'bg-green-50 text-green-800' => session('status') !== 'nothing-to-pay'])>{{ __('admin.partners_admin.status.'.session('status')) }}</p>
    @endif

    <x-admin.stats class="mt-4" :items="[
        ['label' => __('partners.dashboard.balances.pending'), 'value' => $money($balances['pending']), 'icon' => 'hourglass', 'tone' => 'amber'],
        ['label' => __('partners.dashboard.balances.available'), 'value' => $money($balances['available']), 'icon' => 'wallet', 'tone' => 'accent'],
        ['label' => __('partners.dashboard.balances.paid'), 'value' => $money($balances['paid']), 'icon' => 'banknote', 'tone' => 'brand'],
    ]" />

    <div class="mt-6 grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="space-y-6">
            {{-- Application --}}
            <section class="rounded-2xl border border-gray-200 bg-white p-5" data-test="partner-application">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="flex items-center gap-2 font-semibold text-gray-900">@svg('lucide-file-text', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']){{ __('admin.partners_admin.application') }}</h2>
                    <span @class(['rounded-full px-2.5 py-0.5 text-xs font-semibold', 'bg-amber-100 text-amber-800' => $partner->status === 'pending', 'bg-brand-100 text-brand-900' => $partner->status === 'approved', 'bg-gray-100 text-gray-600' => in_array($partner->status, ['rejected', 'suspended'], true)])>{{ __('partners.statuses.'.$partner->status) }}</span>
                </div>
                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs text-gray-500">{{ __('partners.apply.full_name') }}</dt><dd dir="auto">{{ $partner->full_name }}</dd></div>
                    <div><dt class="text-xs text-gray-500">{{ __('admin.partners_admin.account') }}</dt><dd>@if ($partner->user)<a href="{{ route('admin.members.show', $partner->user) }}" class="text-brand-700 underline" dir="ltr">{{ $partner->user->email }}</a>@endif</dd></div>
                    <div><dt class="text-xs text-gray-500">{{ __('partners.apply.phone') }}</dt><dd class="flex flex-wrap items-center gap-2"><span dir="ltr">{{ $partner->phone }}</span>
                        @if (preg_match('/^05\d{8}$/', $partner->phone))
                            <a href="https://wa.me/966{{ substr($partner->phone, 1) }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 rounded-lg bg-[#25D366] px-2 py-0.5 text-xs font-semibold text-white hover:brightness-95" data-test="partner-whatsapp">@svg('lucide-message-circle', 'h-3.5 w-3.5', ['aria-hidden' => 'true'])WhatsApp</a>
                        @endif
                    </dd></div>
                    <div><dt class="text-xs text-gray-500">{{ __('admin.partners_admin.applied') }}</dt><dd>{{ $date($partner->created_at) }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-xs text-gray-500">{{ __('partners.apply.channels') }}</dt><dd class="whitespace-pre-line" dir="auto">{{ $partner->channels }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-xs text-gray-500">{{ __('partners.apply.plan') }}</dt><dd class="whitespace-pre-line" dir="auto">{{ $partner->plan }}</dd></div>
                </dl>
                @if ($manage)
                    <form method="POST" action="{{ route('admin.partners.decide', $partner) }}" class="mt-5 space-y-3 border-t border-gray-100 pt-4">
                        @csrf
                        <x-input-label for="staff_note" :value="__('admin.partners_admin.note')" />
                        <textarea id="staff_note" name="staff_note" rows="2" maxlength="1000" class="block w-full rounded-md border-gray-300 text-sm">{{ old('staff_note', $partner->staff_note) }}</textarea>
                        <div class="flex flex-wrap gap-2">
                            @foreach (['approved' => ['circle-check', 'bg-brand-800 text-white'], 'rejected' => ['circle-x', 'text-red-700 ring-1 ring-red-200'], 'suspended' => ['pause', 'text-gray-700 ring-1 ring-gray-200']] as $decision => [$icon, $look])
                                @if ($partner->status !== $decision)
                                    <button type="submit" name="status" value="{{ $decision }}" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-semibold {{ $look }}" data-test="decide-{{ $decision }}">@svg('lucide-'.$icon, 'h-4 w-4', ['aria-hidden' => 'true']){{ __("admin.partners_admin.decide.{$decision}") }}</button>
                                @endif
                            @endforeach
                        </div>
                        <p class="text-xs text-gray-500">{{ __('admin.partners_admin.decide_hint') }}</p>
                    </form>
                @endif
            </section>

            {{-- Codes --}}
            <section class="rounded-2xl border border-gray-200 bg-white p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="flex items-center gap-2 font-semibold text-gray-900">@svg('lucide-ticket-percent', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']){{ __('partners.dashboard.codes') }}</h2>
                    @if ($manage)<a href="{{ route('admin.promo-codes.create', ['partner' => $partner->id]) }}" class="text-sm font-medium text-brand-700 underline">{{ __('admin.promo_codes.create') }}</a>@endif
                </div>
                <ul class="mt-3 flex flex-wrap gap-2">
                    @forelse ($partner->promoCodes as $code)
                        <li><a href="{{ $manage ? route('admin.promo-codes.edit', $code) : '#' }}" class="inline-flex items-center gap-2 rounded-lg bg-brand-50 px-3 py-1.5 text-sm text-brand-800 ring-1 ring-brand-100"><span class="font-mono font-bold">{{ $code->code }}</span><span class="text-xs">{{ $code->discount_percent }}% / {{ $code->commissionPercent() }}%</span>@unless ($code->is_active)<span class="text-xs text-gray-500">({{ __('admin.promo_codes.inactive') }})</span>@endunless</a></li>
                    @empty
                        <li class="text-sm text-gray-500">{{ __('partners.dashboard.no_codes') }}</li>
                    @endforelse
                </ul>
            </section>

            {{-- Earnings --}}
            <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white">
                <h2 class="flex items-center gap-2 p-5 pb-3 font-semibold text-gray-900">@svg('lucide-coins', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']){{ __('partners.dashboard.history') }}</h2>
                @if ($commissions->isEmpty())
                    <p class="px-5 pb-5 text-sm text-gray-500">{{ __('partners.dashboard.no_history') }}</p>
                @else
                    <table class="min-w-full divide-y divide-gray-100 text-sm">
                        <thead class="text-xs"><tr>@foreach (['date', 'payment', 'base', 'commission', 'state'] as $column)<th scope="col" class="px-4 py-2 text-start font-semibold">{{ __("admin.partners_admin.columns.{$column}") }}</th>@endforeach</tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($commissions as $commission)
                                @php
                                    $state = $commission->state();
                                @endphp
                                <tr>
                                    <td class="px-4 py-2 text-gray-600">{{ $date($commission->created_at) }}</td>
                                    <td class="px-4 py-2">@if ($commission->payment)<a href="{{ route('admin.payments.show', $commission->payment) }}" class="text-brand-700 underline">{{ $commission->payment->reference() }}</a>@else<span class="text-xs text-gray-500">{{ __('partners.dashboard.refund_adjustment') }}</span>@endif <span class="text-xs text-gray-500">{{ $commission->promoCode?->code }}</span></td>
                                    <td class="px-4 py-2 tabular-nums">{{ \App\Billing\PlanPresenter::amount((float) $commission->base_amount, $commission->currency) }}</td>
                                    <td class="px-4 py-2 font-semibold tabular-nums">{{ \App\Billing\PlanPresenter::amount((float) $commission->amount, $commission->currency) }} <span class="text-xs font-normal text-gray-500">{{ $commission->percent }}%</span></td>
                                    <td class="px-4 py-2 text-xs">{{ __("partners.dashboard.states.{$state}") }}@if ($state === 'pending') · {{ $date($commission->available_at) }}@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if ($commissions->hasPages())<div class="border-t border-gray-100 p-4">{{ $commissions->links() }}</div>@endif
                @endif
            </section>
        </div>

        <aside class="space-y-6">
            {{-- Bank details and paying out --}}
            <section class="rounded-2xl border border-gray-200 bg-white p-5" data-test="partner-payout">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">@svg('lucide-landmark', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']){{ __('partners.dashboard.bank') }}</h2>
                @if ($partner->hasBankDetails())
                    @if ($partner->payout_requested_at)
                        <p class="mt-2 rounded-lg bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800" data-test="payout-requested">{{ __('admin.partners_admin.requested', ['date' => $date($partner->payout_requested_at)]) }}</p>
                    @endif
                    <dl class="mt-3 space-y-1.5 text-sm">
                        <div class="flex justify-between gap-2"><dt class="text-gray-500">{{ __('partners.dashboard.method') }}</dt><dd>{{ __('partners.methods.'.$partner->payout_method) }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-gray-500">{{ __('partners.dashboard.account_holder') }}</dt><dd dir="auto">{{ $partner->account_holder }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-gray-500">{{ $partner->usesWallet() ? __('partners.dashboard.wallet_phone') : __('partners.dashboard.iban') }}</dt><dd class="font-mono" dir="ltr" data-test="partner-iban">{{ $iban ?? ($partner->usesWallet() ? '05•• ••• •••' : 'SA•• •••• •••• •••• •••• '.$partner->iban_last4) }}</dd></div>
                    </dl>
                    @if ($manage && ! $iban)
                        <form method="POST" action="{{ route('admin.partners.reveal-iban', $partner) }}" class="mt-2">@csrf<button type="submit" class="text-xs font-medium text-brand-700 underline">{{ __('admin.partners_admin.reveal_iban') }}</button></form>
                    @endif
                @else
                    <p class="mt-2 text-sm text-amber-700">{{ __('admin.partners_admin.no_bank') }}</p>
                @endif

                @if ($manage)
                    <form method="POST" action="{{ route('admin.partners.payout', $partner) }}" enctype="multipart/form-data" class="mt-5 space-y-3 border-t border-gray-100 pt-4" onsubmit="return confirm(@js(__('admin.partners_admin.payout_confirm')))">
                        @csrf
                        <p class="text-sm font-semibold text-gray-900">{{ __('admin.partners_admin.record_payout', ['amount' => $money($balances['available'])]) }}</p>
                        <input type="hidden" name="currency" value="{{ array_key_first($balances['available']) ?? 'SAR' }}">
                        <div><x-input-label for="reference" :value="__('admin.partners_admin.reference')" /><x-text-input id="reference" name="reference" required maxlength="120" class="mt-1 block w-full" /><x-input-error :messages="$errors->get('reference')" class="mt-1" /></div>
                        <div><x-input-label for="note" :value="__('admin.partners_admin.payout_note')" /><x-text-input id="note" name="note" maxlength="1000" class="mt-1 block w-full" /></div>
                        <div><x-input-label for="receipt" :value="__('admin.partners_admin.receipt')" /><input id="receipt" name="receipt" type="file" accept="image/png,image/jpeg,image/webp,application/pdf" class="mt-1 block w-full text-sm"><p class="mt-1 text-xs text-gray-500">{{ __('admin.partners_admin.receipt_hint') }}</p><x-input-error :messages="$errors->get('receipt')" class="mt-1" /></div>
                        <x-primary-button class="w-full justify-center" :disabled="empty($balances['available']) || ! $partner->hasBankDetails()">{{ __('admin.partners_admin.mark_paid') }}</x-primary-button>
                    </form>
                @endif
            </section>

            <section class="rounded-2xl border border-gray-200 bg-white p-5">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">@svg('lucide-banknote', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']){{ __('partners.dashboard.payouts') }}</h2>
                @forelse ($partner->payouts as $payout)
                    <div class="mt-3 flex items-center justify-between gap-2 text-sm"><span><span class="font-semibold tabular-nums">{{ \App\Billing\PlanPresenter::amount((float) $payout->amount, $payout->currency) }}</span><span class="block text-xs text-gray-500" dir="auto">{{ $payout->reference }}</span>@if ($payout->receipt_path)<a href="{{ route('admin.partners.receipt', $payout) }}" target="_blank" rel="noopener" class="text-xs text-brand-700 underline">{{ __('partners.dashboard.receipt') }}</a>@endif</span><span class="text-xs text-gray-500">{{ $date($payout->paid_at) }}</span></div>
                @empty
                    <p class="mt-2 text-sm text-gray-500">{{ __('partners.dashboard.no_payouts') }}</p>
                @endforelse
            </section>
        </aside>
    </div>
</x-layouts.admin>
