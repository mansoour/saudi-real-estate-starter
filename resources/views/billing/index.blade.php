<x-app-layout>
    <x-slot name="title">{{ __('billing.index.title') }}</x-slot>

    <x-slot name="header">
        <x-account.header icon="credit-card" :title="__('billing.index.title')" :intro="__('billing.index.intro')" />
    </x-slot>

    @php($tz = config('saas.business_timezone'))
    <x-account.page>
            @if (session('status') === 'auto-renew-saved')
                <p role="status" class="rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('billing.index.auto_renew_saved') }}</p>
            @elseif (session('billing-status') === 'trial-started')
                <p role="status" class="rounded-md bg-green-50 px-3 py-2 text-sm text-green-800" data-test="trial-started">{{ __('billing.trial.started') }}</p>
            @elseif (session('billing-status') === 'cancelled')
                <p role="status" class="rounded-md bg-green-50 px-3 py-2 text-sm text-green-800" data-test="payment-cancelled">{{ __('billing.cancel.done') }}</p>
            @elseif (in_array(session('billing-status'), ['refund-requested', 'refund-withdrawn'], true))
                <p role="status" class="rounded-md bg-green-50 px-3 py-2 text-sm text-green-800" data-test="refund-status">{{ __('billing.refund.flash.'.session('billing-status')) }}</p>
            @elseif (session('billing-error'))
                <p role="alert" class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ __('billing.errors.'.session('billing-error')) }}</p>
            @endif

            <x-account.plan-card :plan="$plan" :subscription="$subscription" data-test="billing-plan">
                <x-slot name="details">
                    @foreach ($upcoming as $next)
                        <p class="mt-2 text-sm">{{ __('billing.index.next', ['plan' => $next->plan->localized('name'), 'date' => $next->starts_at->timezone($tz)->format('Y-m-d')]) }}</p>
                    @endforeach
                </x-slot>
                <x-slot name="actions">
                    @if ($subscription && $subscription->billing_period && $subscription->plan->is_public && ! $subscription->plan->is_free)
                        <a href="{{ route('billing.checkout', [$subscription->plan, 'period' => $subscription->billing_period]) }}" class="inline-flex items-center rounded-xl bg-brand-900/40 px-4 py-2 text-sm font-semibold text-white ring-1 ring-white/40 transition hover:bg-brand-900/60" data-test="renew">{{ __('billing.index.renew_now') }}</a>
                    @endif
                    <a href="{{ route('pricing') }}" class="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2 text-sm font-semibold text-brand-900 shadow-sm transition hover:bg-brand-100/50">@svg('lucide-sparkles', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('billing.index.'.($subscription ? 'change' : 'upgrade')) }}</a>
                </x-slot>
            </x-account.plan-card>

                @include('billing._trial', ['trial' => $trial])

                @if ($subscription && in_array($subscription->source, \App\Models\Payment::ONLINE, true))
                    <x-account.card icon="repeat" :title="__('billing.index.auto_renew')" data-test="auto-renew">
                        <form method="POST" action="{{ route('billing.auto-renew') }}" class="flex flex-wrap items-center justify-between gap-3">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="auto_renew" value="{{ $subscription->auto_renew ? 0 : 1 }}">
                            <div>
                                <p class="flex items-center gap-2 font-medium text-gray-900">
                                    @svg('lucide-repeat', 'h-4 w-4 text-brand-600', ['aria-hidden' => 'true']) {{ __('billing.index.auto_renew') }}
                                    @unless ($recurring)
                                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-normal text-gray-600">{{ __('billing.index.coming_soon') }}</span>
                                    @endunless
                                </p>
                                <p class="mt-1 text-sm text-gray-600">{{ __('billing.index.'.($recurring ? 'auto_renew_hint' : 'auto_renew_soon')) }}</p>
                            </div>
                            @if ($recurring)
                                <x-secondary-button type="submit">{{ __('billing.index.'.($subscription->auto_renew ? 'auto_renew_off' : 'auto_renew_on')) }}</x-secondary-button>
                            @endif
                        </form>
                    </x-account.card>
                @endif

            <x-account.card icon="receipt" :title="__('billing.index.payments')">
                @if ($payments->isEmpty())
                    <p class="rounded-2xl border border-dashed border-gray-300 px-6 py-8 text-center text-sm text-gray-500">{{ __('billing.index.no_payments') }}</p>
                @else
                    <ul class="-mx-2 divide-y divide-gray-100" data-test="payments">
                        @foreach ($payments as $payment)
                            <li class="flex flex-wrap items-center justify-between gap-3 px-2 py-4 text-sm">
                                <div>
                                    <p class="font-medium text-gray-900">{{ $payment->itemLabel() }}</p>
                                    <p class="text-xs text-gray-500"><span dir="ltr">{{ $payment->reference() }}</span> · {{ ($payment->paid_at ?? $payment->created_at)->timezone($tz)->format('Y-m-d') }}</p>
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="font-medium">{{ $payment->formattedAmount() }}</span>
                                    <x-payment-status :status="$payment->status" />
                                    @if (in_array($payment->status, ['paid', 'refunded'], true))
                                        <a href="{{ route('billing.receipt', $payment) }}" class="text-brand-700 underline">{{ __('billing.index.receipt') }}</a>
                                        @include('billing._invoice', ['payment' => $payment, 'route' => 'billing.invoice'])
                                    @elseif (($payment->isPending() && $payment->expires_at?->isFuture()) || $payment->inReview())
                                        <a href="{{ route('billing.payment', $payment) }}" class="text-brand-700 underline">{{ $payment->inReview() ? __('billing.index.view_order') : __('billing.index.pay_now') }}</a>
                                        @include('billing._cancel', ['payment' => $payment, 'compact' => true])
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <div class="pt-3">{{ $payments->links() }}</div>
                @endif
            </x-account.card>

            {{-- A refund, while the refund policy allows it; otherwise the plan simply ends on its date. --}}
            @php($answered = $refundRequest && $refundRequest->handled_at && $refundRequest->handled_at->gt(now()->subDays(30)) ? $refundRequest : null)
            @if ($refundRequest?->isOpen())
                <x-account.card icon="hand-coins" :title="__('billing.refund.title')" data-test="refund-open">
                    <p class="text-sm text-gray-700">{{ __('billing.refund.open', ['date' => $refundRequest->created_at->timezone($tz)->format('Y-m-d')]) }}</p>
                    <p class="mt-1 text-sm text-gray-600">{{ __('billing.refund.reason_was', ['reason' => __('billing.refund.reasons.'.$refundRequest->reason)]) }}</p>
                    <form method="POST" action="{{ route('billing.refund.destroy', $refundRequest) }}" class="mt-4">
                        @csrf
                        @method('DELETE')
                        <x-secondary-button type="submit" data-test="refund-withdraw">{{ __('billing.refund.withdraw') }}</x-secondary-button>
                    </form>
                </x-account.card>
            @elseif ($refund || $answered || ($subscription && ! $subscription->plan->is_free))
                <x-account.card icon="hand-coins" id="refund" class="scroll-mt-24" :title="__('billing.refund.title')" data-test="refund">
                    @if ($answered)
                        <div class="mb-4 rounded-xl bg-gray-50 p-3 text-sm text-gray-700" data-test="refund-answer">
                            <p class="font-medium text-gray-900">{{ __('billing.refund.answered.'.$answered->status) }}</p>
                            @if ($answered->staff_note)<p class="mt-1 whitespace-pre-line">{{ $answered->staff_note }}</p>@endif
                        </div>
                    @endif
                    @if ($refund)
                        <div x-data="{ open: {{ $errors->has('reason') || $errors->has('details') ? 'true' : 'false' }} }">
                            <p class="text-sm text-gray-600">
                                {{ __('billing.refund.eligible', ['reference' => $refund['payment']->reference(), 'date' => $refund['deadline']->timezone($tz)->format('Y-m-d H:i'), 'used' => $refund['used'], 'max' => $refund['max']]) }}
                                <a href="{{ route('refunds') }}" class="underline">{{ __('billing.checkout.refunds') }}</a>
                            </p>
                            <button type="button" class="mt-3 text-sm font-semibold text-red-700 underline" x-show="! open" @click="open = true" data-test="refund-start">{{ __('billing.refund.start') }}</button>
                            <form method="POST" action="{{ route('billing.refund.store') }}" class="mt-4 space-y-4" x-show="open" x-cloak data-test="refund-form">
                                @csrf
                                <fieldset>
                                    <legend class="text-sm font-medium text-gray-900">{{ __('billing.refund.reason') }}</legend>
                                    <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                        @foreach (\App\Models\CancellationRequest::REASONS as $reason)
                                            <label class="flex items-center gap-2 rounded-xl border border-gray-200 px-3 py-2 text-sm has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50">
                                                <input type="radio" name="reason" value="{{ $reason }}" @checked(old('reason') === $reason) required class="text-brand-700">
                                                {{ __('billing.refund.reasons.'.$reason) }}
                                            </label>
                                        @endforeach
                                    </div>
                                    <x-input-error :messages="$errors->get('reason')" class="mt-1" />
                                </fieldset>
                                <div>
                                    <x-input-label for="refund-details" :value="__('billing.refund.details')" />
                                    <textarea id="refund-details" name="details" rows="3" maxlength="1000" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">{{ old('details') }}</textarea>
                                    <x-input-error :messages="$errors->get('details')" class="mt-1" />
                                </div>
                                <p class="text-xs text-gray-500">{{ __('billing.refund.what_next') }}</p>
                                <x-danger-button data-test="refund-submit">{{ __('billing.refund.submit') }}</x-danger-button>
                            </form>
                        </div>
                    @elseif ($subscription && ! $subscription->plan->is_free)
                        <p class="text-sm text-gray-600" data-test="refund-closed">
                            {{ $subscription->ends_at ? __('billing.refund.ends_on', ['date' => $subscription->ends_at->timezone($tz)->format('Y-m-d')]) : __('billing.refund.no_end') }}
                            <a href="{{ route('contact', ['topic' => 'refund']) }}" class="underline">{{ __('billing.refund.contact') }}</a>
                        </p>
                    @endif
                </x-account.card>
            @endif

            <p class="text-xs text-gray-500">
                {{ __('billing.index.help') }}
                <a href="{{ route('refunds') }}" class="underline">{{ __('billing.checkout.refunds') }}</a> ·
                <a href="{{ route('contact') }}" class="underline">{{ __('billing.checkout.contact') }}</a>
            </p>
    </x-account.page>
</x-app-layout>
