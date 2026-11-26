<x-layouts.admin :title="__('admin.payments.payment', ['reference' => $payment->reference()])">
    <x-admin.section-tabs section="billing" />
    @php($tz = config('saas.business_timezone'))
    <a href="{{ route('admin.payments.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>

    @if (session('status') && Lang::has('admin.payments.flash.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.payments.flash.'.session('status')) }}</p>
    @endif

    <div class="mt-4 flex flex-wrap items-center gap-3">
        <x-payment-status :status="$payment->status" class="text-sm" />
        <span class="text-2xl font-semibold text-gray-900">{{ $payment->formattedAmount() }}</span>
        @if ($payment->discount_percent)
            <span class="text-xs text-gray-500">{{ __('admin.payments.discount', ['percent' => $payment->discount_percent]) }}</span>
        @endif
        @if ($payment->hasInvoice())
            <span class="ms-auto inline-flex items-center gap-2 rounded-full bg-brand-50 px-3 py-1 font-mono text-xs text-brand-800" dir="ltr">{{ $payment->invoice_number }}</span>
            @include('billing._invoice', ['payment' => $payment, 'route' => 'admin.payments.invoice'])
        @endif
    </div>

    <dl class="mt-4 grid gap-3 rounded-lg border border-gray-200 bg-white p-4 text-sm sm:grid-cols-3">
        <div><dt class="text-gray-500">{{ __('admin.payments.member') }}</dt>
            <dd>
                @if ($payment->user)
                    <a href="{{ route('admin.members.show', $payment->user) }}" class="text-brand-700 underline">{{ $payment->customer_name }}</a>
                @else
                    {{ $payment->customer_name }} <span class="text-xs text-gray-400">({{ __('admin.payments.account_deleted') }})</span>
                @endif
                <span class="block text-xs text-gray-500" dir="ltr">{{ $payment->customer_email }} · {{ $payment->customer_mobile }}</span>
            </dd>
        </div>
        <div><dt class="text-gray-500">{{ __('admin.payments.plan') }}</dt><dd>{{ $payment->itemLabel() }}@if ($payment->is_renewal) · {{ __('admin.payments.renewal') }}@endif</dd></div>
        <div><dt class="text-gray-500">{{ __('admin.payments.created') }}</dt><dd>{{ $payment->created_at->timezone($tz)->format('Y-m-d H:i') }}</dd></div>
        <div><dt class="text-gray-500">{{ __('admin.payments.paid_at') }}</dt><dd>{{ $payment->paid_at?->timezone($tz)->format('Y-m-d H:i') ?? '—' }}</dd></div>
        <div><dt class="text-gray-500">{{ __('admin.payments.expires') }}</dt><dd>{{ $payment->expires_at?->timezone($tz)->format('Y-m-d H:i') ?? '—' }}</dd></div>
        <div><dt class="text-gray-500">{{ __('admin.payments.method') }}</dt><dd>{{ $payment->payment_method ? __('billing.methods.'.strtolower($payment->payment_method)) : '—' }}</dd></div>
        <div><dt class="text-gray-500">{{ __('admin.payments.transaction') }}</dt><dd class="break-all font-mono text-xs" dir="ltr">{{ $payment->transaction_id ?? '—' }}</dd></div>
        <div><dt class="text-gray-500">{{ __('admin.payments.merchant_reference') }}</dt><dd class="break-all font-mono text-xs" dir="ltr">{{ $payment->merchant_transaction_id ?? '—' }}</dd></div>
        <div><dt class="text-gray-500">{{ __('admin.payments.provider_status') }}</dt><dd class="font-mono text-xs" dir="ltr">{{ $payment->provider_status ?? '—' }}</dd></div>
        <div><dt class="text-gray-500">{{ __('admin.payments.last_checked') }}</dt><dd>{{ $payment->last_checked_at?->timezone($tz)->format('Y-m-d H:i:s') ?? '—' }}</dd></div>
        <div><dt class="text-gray-500">{{ __('admin.payments.subscription') }}</dt>
            <dd>
                @if ($payment->subscription)
                    {{ $payment->subscription->starts_at->timezone($tz)->format('Y-m-d') }} – {{ $payment->subscription->ends_at?->timezone($tz)->format('Y-m-d') ?? '—' }}
                    · {{ __('admin.subscriptions.states.'.$payment->subscription->state()) }}
                @else
                    —
                @endif
            </dd>
        </div>
        @if ($payment->failure_reason)
            <div><dt class="text-gray-500">{{ __('admin.payments.failure') }}</dt><dd class="font-mono text-xs" dir="ltr">{{ $payment->failure_reason }}</dd></div>
        @endif
    </dl>

    {{-- A bank transfer or wallet payment: the account it went to, the member's receipt and the staff decision. --}}
    @if ($payment->isTransfer())
        <section class="mt-4 rounded-lg border border-gray-200 bg-white p-4 text-sm" data-test="transfer-review">
            <h2 class="font-semibold text-gray-900">{{ __('admin.payments.transfer.title') }}</h2>
            <p class="mt-1 text-gray-700">
                {{ $payment->paymentAccount ? $payment->paymentAccount->name().' · '.$payment->paymentAccount->account_name : __('admin.payments.transfer.account_removed') }}
            </p>
            @if ($payment->receipt_path)
                <p class="mt-3 text-gray-600">{{ __('admin.payments.transfer.uploaded', ['date' => $payment->receipt_uploaded_at?->timezone($tz)->format('Y-m-d H:i')]) }}</p>
                @if (str_starts_with((string) $payment->receipt_type, 'image/'))
                    <a href="{{ route('admin.payments.transfer-receipt', $payment) }}" target="_blank" rel="noopener" class="mt-2 inline-block">
                        <img src="{{ route('admin.payments.transfer-receipt', $payment) }}" alt="{{ __('admin.payments.transfer.receipt') }}" class="max-h-96 rounded-md border border-gray-200" data-test="receipt-image">
                    </a>
                @else
                    <a href="{{ route('admin.payments.transfer-receipt', $payment) }}" target="_blank" rel="noopener" class="mt-2 inline-flex items-center gap-2 rounded-md border border-gray-300 px-3 py-2 font-medium text-gray-700">@svg('lucide-file-text', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('admin.payments.transfer.receipt') }}</a>
                @endif
            @else
                <p class="mt-3 text-gray-500">{{ __('admin.payments.transfer.no_receipt') }}</p>
            @endif
            @if ($payment->reviewed_at)
                <p class="mt-3 text-gray-600">{{ __('admin.payments.transfer.reviewed', ['name' => $payment->reviewedBy?->name ?? '—', 'date' => $payment->reviewed_at->timezone($tz)->format('Y-m-d H:i')]) }}</p>
                @if ($payment->review_note)<p class="mt-1 whitespace-pre-line text-gray-700">{{ $payment->review_note }}</p>@endif
            @endif

            @can(\App\Enums\Permission::BillingManage->value)
                @if (in_array($payment->status, [\App\Models\Payment::PENDING, \App\Models\Payment::REVIEW], true))
                    <div class="mt-4 grid gap-4 border-t border-gray-100 pt-4 md:grid-cols-2">
                        <form method="POST" action="{{ route('admin.payments.approve', $payment) }}" onsubmit="return confirm(@js(__('admin.payments.transfer.approve_confirm', ['amount' => $payment->formattedAmount()])))">
                            @csrf
                            <p class="text-gray-600">{{ __('admin.payments.transfer.approve_hint', ['amount' => $payment->formattedAmount()]) }}</p>
                            <x-primary-button class="mt-2" data-test="approve-transfer">{{ __('admin.payments.transfer.approve') }}</x-primary-button>
                        </form>
                        <form method="POST" action="{{ route('admin.payments.reject', $payment) }}" class="space-y-2">
                            @csrf
                            <x-input-label for="review_note" :value="__('admin.payments.transfer.reject_note')" />
                            <textarea id="review_note" name="review_note" rows="2" maxlength="500" required class="block w-full rounded-md border-gray-300 text-sm shadow-sm">{{ old('review_note') }}</textarea>
                            <x-input-error :messages="$errors->get('review_note')" />
                            <x-danger-button data-test="reject-transfer">{{ __('admin.payments.transfer.reject') }}</x-danger-button>
                        </form>
                    </div>
                @endif
            @endcan
        </section>
    @endif

    @if ($payment->refunded_at)
        <div class="mt-4 rounded-lg border border-brand-300 bg-brand-100/50 p-4 text-sm text-brand-900" data-test="refund-record">
            <p class="font-medium">{{ __('admin.payments.refunded_on', ['date' => $payment->refunded_at->timezone($tz)->format('Y-m-d H:i'), 'name' => $payment->refundedBy?->name ?? '—']) }}</p>
            <p class="mt-1 whitespace-pre-line">{{ $payment->refund_note }}</p>
        </div>
    @endif

    @can(\App\Enums\Permission::BillingManage->value)
        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            @if ($payment->isPending() && $payment->transaction_id)
                <section class="self-start rounded-lg border border-gray-200 bg-white p-4">
                    <h2 class="font-semibold text-gray-900">{{ __('admin.payments.check') }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ __('admin.payments.check_hint') }}</p>
                    <form method="POST" action="{{ route('admin.payments.check', $payment) }}" class="mt-3">
                        @csrf
                        <x-secondary-button type="submit">{{ __('admin.payments.check') }}</x-secondary-button>
                    </form>
                </section>
            @endif
            @if ($payment->isOrder() && $payment->order)
                <section class="self-start rounded-lg border border-gray-200 bg-white p-4" data-test="payment-order">
                    <h2 class="font-semibold text-gray-900">{{ __('store.payments.item', ['number' => $payment->order->number]) }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ __('store.admin.orders.payment_hint') }}</p>
                    <a href="{{ route('admin.store.orders.show', $payment->order) }}" class="mt-3 inline-flex text-sm font-medium text-brand-700 underline">{{ __('store.admin.orders.open_order') }}</a>
                </section>
            @elseif ($payment->isPaid())
                <section class="self-start rounded-lg border border-gray-200 bg-white p-4" data-test="refund-form">
                    <h2 class="font-semibold text-gray-900">{{ __('admin.payments.refund') }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ __('admin.payments.refund_hint') }}</p>
                    <form method="POST" action="{{ route('admin.payments.refund', $payment) }}" class="mt-3 space-y-3 text-sm" onsubmit="return confirm(@js(__('admin.payments.refund_confirm')))">
                        @csrf
                        @php($canSendBack = app(\App\Billing\Payments\Refunds::class)->canSendBack($payment))
                        @if ($canSendBack)
                            <label class="flex items-start gap-2 rounded-md bg-brand-50 p-3" data-test="refund-send-back">
                                <input type="hidden" name="send_back" value="0">
                                <input type="checkbox" name="send_back" value="1" @checked(old('send_back', true)) class="mt-0.5 rounded border-gray-300 text-brand-600">
                                <span><span class="font-medium text-gray-900">{{ __('admin.payments.send_back', ['provider' => __('billing.providers.paymob'), 'amount' => $payment->formattedAmount()]) }}</span>
                                <span class="block text-xs text-gray-600">{{ __('admin.payments.send_back_hint') }}</span></span>
                            </label>
                        @endif
                        <div>
                            <x-input-label for="refund_note" :value="__('admin.payments.refund_note')" />
                            <textarea id="refund_note" name="refund_note" rows="3" maxlength="1000" @unless ($canSendBack) required @endunless class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">{{ old('refund_note') }}</textarea>
                            <x-input-error :messages="$errors->get('refund_note')" class="mt-1" />
                        </div>
                        <label class="flex items-center gap-2">
                            <input type="hidden" name="end_plan" value="0">
                            <input type="checkbox" name="end_plan" value="1" checked class="rounded border-gray-300">
                            {{ __('admin.payments.end_plan') }}
                        </label>
                        <x-danger-button>{{ __('admin.payments.refund') }}</x-danger-button>
                    </form>
                </section>
            @endif
        </div>
    @endcan
</x-layouts.admin>
