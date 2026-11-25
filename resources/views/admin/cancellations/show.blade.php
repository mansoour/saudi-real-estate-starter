<x-layouts.admin :title="__('admin.cancellations.request', ['name' => $cancellation->user?->name ?? '—'])">
    <x-admin.section-tabs section="billing" />
    @php
        $tz = config('saas.business_timezone');
        $subscription = $cancellation->subscription;
        $payment = $cancellation->refundablePayment();
    @endphp
    <a href="{{ route('admin.cancellations.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>

    @if (session('status') && Lang::has('admin.cancellations.flash.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.cancellations.flash.'.session('status')) }}</p>
    @endif

    <dl class="mt-4 grid gap-3 rounded-lg border border-gray-200 bg-white p-4 text-sm sm:grid-cols-3">
        <div><dt class="text-gray-500">{{ __('admin.payments.member') }}</dt>
            <dd>
                @if ($cancellation->user)
                    <a href="{{ route('admin.members.show', $cancellation->user) }}" class="text-brand-700 underline">{{ $cancellation->user->name }}</a>
                    <span class="block text-xs text-gray-500" dir="ltr">{{ $cancellation->user->email }}</span>
                @else
                    —
                @endif
            </dd>
        </div>
        <div><dt class="text-gray-500">{{ __('admin.payments.plan') }}</dt>
            <dd>
                {{ $subscription?->plan?->localized('name') ?? '—' }}
                @if ($subscription)
                    <span class="block text-xs text-gray-500">{{ $subscription->starts_at->timezone($tz)->format('Y-m-d') }} – {{ $subscription->ends_at?->timezone($tz)->format('Y-m-d') ?? '—' }} · {{ __('admin.cancellations.subscription_states.'.$subscription->state()) }}</span>
                @endif
            </dd>
        </div>
        <div><dt class="text-gray-500">{{ __('admin.cancellations.payment') }}</dt>
            <dd>
                @if ($paid = $cancellation->payment ?? $subscription?->payment)
                    <a href="{{ route('admin.payments.show', $paid) }}" class="text-brand-700 underline" dir="ltr">{{ $paid->reference() }}</a>
                    · {{ $paid->formattedAmount() }} · <x-payment-status :status="$paid->status" />
                    <span class="block text-xs text-gray-500">{{ __('admin.cancellations.paid_on', ['date' => ($paid->paid_at ?? $paid->created_at)->timezone($tz)->format('Y-m-d H:i')]) }}</span>
                @else
                    {{ __('admin.cancellations.no_payment') }}
                @endif
            </dd>
        </div>
        <div><dt class="text-gray-500">{{ __('admin.cancellations.reason') }}</dt><dd>{{ __('billing.refund.reasons.'.$cancellation->reason) }}</dd></div>
        <div><dt class="text-gray-500">{{ __('admin.payments.created') }}</dt><dd>{{ $cancellation->created_at->timezone($tz)->format('Y-m-d H:i') }}</dd></div>
        @if ($cancellation->uses_at_request !== null)
            <div><dt class="text-gray-500">{{ __('admin.cancellations.uses') }}</dt><dd data-test="refund-uses">{{ __('admin.cancellations.uses_value', ['used' => $cancellation->uses_at_request, 'max' => \App\Billing\Payments\RefundPolicy::MAX_USES]) }}</dd></div>
        @endif
        <div><dt class="text-gray-500">{{ __('admin.cancellations.status') }}</dt><dd>{{ __('admin.cancellations.statuses.'.$cancellation->status) }}</dd></div>
        @if ($cancellation->details)
            <div class="sm:col-span-3"><dt class="text-gray-500">{{ __('admin.cancellations.details') }}</dt><dd class="whitespace-pre-line">{{ $cancellation->details }}</dd></div>
        @endif
    </dl>

    @if ($cancellation->handled_at)
        <div class="mt-4 rounded-lg border border-brand-300 bg-brand-100/50 p-4 text-sm text-brand-900" data-test="cancellation-answer">
            <p class="font-medium">{{ __('admin.cancellations.answered_on', ['date' => $cancellation->handled_at->timezone($tz)->format('Y-m-d H:i'), 'name' => $cancellation->handledBy?->name ?? '—']) }}</p>
            <p class="mt-1 whitespace-pre-line">{{ $cancellation->staff_note }}</p>
        </div>
    @elseif ($cancellation->isOpen())
        @can(\App\Enums\Permission::BillingManage->value)
            <section class="mt-6 max-w-2xl rounded-lg border border-gray-200 bg-white p-5" data-test="cancellation-handle" x-data="{ outcome: @js(old('outcome', $payment ? 'refunded' : 'declined')) }">
                <h2 class="font-semibold text-gray-900">{{ __('admin.cancellations.answer') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('admin.cancellations.answer_hint') }}</p>
                <form method="POST" action="{{ route('admin.cancellations.handle', $cancellation) }}" class="mt-4 space-y-4 text-sm" onsubmit="return confirm(@js(__('admin.cancellations.confirm')))">
                    @csrf
                    <fieldset class="space-y-2">
                        @foreach (\App\Models\CancellationRequest::OUTCOMES as $outcome)
                            @continue($outcome === 'refunded' && ! $payment)
                            <label class="flex items-start gap-2">
                                <input type="radio" name="outcome" value="{{ $outcome }}" x-model="outcome" class="mt-0.5 text-brand-600">
                                <span><span class="font-medium text-gray-900">{{ __('admin.cancellations.outcomes.'.$outcome) }}</span> <span class="block text-xs text-gray-500">{{ __('admin.cancellations.outcome_hints.'.$outcome) }}</span></span>
                            </label>
                        @endforeach
                        <x-input-error :messages="$errors->get('outcome')" class="mt-1" />
                    </fieldset>
                    <div x-show="outcome === 'refunded'" x-cloak>
                        @if (app(\App\Billing\Payments\Refunds::class)->canSendBack($payment))
                            <label class="mb-3 flex items-start gap-2 rounded-md bg-brand-50 p-3 text-sm" data-test="refund-send-back">
                                <input type="hidden" name="send_back" value="0">
                                <input type="checkbox" name="send_back" value="1" @checked(old('send_back', true)) class="mt-0.5 rounded border-gray-300 text-brand-600">
                                <span><span class="font-medium text-gray-900">{{ __('admin.payments.send_back', ['provider' => __('billing.providers.paymob'), 'amount' => $payment->formattedAmount()]) }}</span>
                                <span class="block text-xs text-gray-600">{{ __('admin.payments.send_back_hint') }}</span></span>
                            </label>
                        @endif
                        <x-input-label for="refund_note" :value="__('admin.payments.refund_note')" />
                        <textarea id="refund_note" name="refund_note" rows="2" maxlength="1000" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">{{ old('refund_note') }}</textarea>
                        <p class="mt-1 text-xs text-gray-500">{{ __('admin.payments.refund_hint') }}</p>
                        <x-input-error :messages="$errors->get('refund_note')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="staff_note" :value="__('admin.cancellations.staff_note')" />
                        <textarea id="staff_note" name="staff_note" rows="3" maxlength="1000" :required="outcome === 'declined'" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">{{ old('staff_note') }}</textarea>
                        <p class="mt-1 text-xs text-gray-500">{{ __('admin.cancellations.staff_note_hint') }}</p>
                        <x-input-error :messages="$errors->get('staff_note')" class="mt-1" />
                    </div>
                    <x-primary-button>{{ __('admin.cancellations.send') }}</x-primary-button>
                </form>
            </section>
        @endcan
    @endif
</x-layouts.admin>
