{{-- Beside a paid request form, like a checkout summary: the service, its price, what is due now and what is paid later, the ways to pay, and the one button that sends the form and opens the payment page. $form: the form's settings; $formId: the form the button submits; $service: the form's name. --}}
@php
    $currency = (string) config('saas.currency', 'SAR');
    $due = (float) $form['payment_amount'];
    $total = $form['payment_mode'] === 'deposit' && ($form['payment_total'] ?? 0) > $due ? (float) $form['payment_total'] : null;
    $logos = \App\Models\PaymentAccount::query()->active()->get()->map(fn ($account) => [$account->logoUrl(), $account->name()])->filter(fn ($logo) => $logo[0])->unique(0)->take(8)
        ->concat(array_map(fn ($provider) => [asset("images/payments/{$provider}.svg"), __('requests.instalments.providers.'.$provider)], app(\App\Billing\Instalments\InstalmentPayments::class)->providers()));
@endphp
<section class="pricing-card" aria-labelledby="pricing-title" data-test="request-pricing">
    <div class="flex items-center gap-3">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-800 to-brand-600 text-accent" aria-hidden="true">@svg('lucide-receipt-text', 'h-5 w-5')</span>
        <h2 id="pricing-title" class="font-display text-lg font-black text-gray-900">{{ __('requests.pricing.title') }}</h2>
    </div>
    <dl class="mt-5 space-y-3 text-sm">
        <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('requests.pricing.service') }}</dt><dd class="text-end font-medium text-gray-900">{{ $service }}</dd></div>
        @if ($total)
            <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('requests.payment.total') }}</dt><dd class="font-medium text-gray-900">{{ \App\Billing\Money::amount($total, $currency) }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('requests.payment.remaining') }}</dt><dd class="font-medium text-gray-900">{{ \App\Billing\Money::amount($total - $due, $currency) }}</dd></div>
        @endif
        <div class="flex items-baseline justify-between gap-3 border-t border-gray-100 pt-3">
            <dt class="font-semibold text-gray-900">{{ $form['payment_mode'] === 'deposit' ? __('requests.pricing.due_deposit') : __('requests.pricing.due_full') }}</dt>
            <dd class="font-display text-2xl font-black text-brand-800" data-test="pricing-due">{{ \App\Billing\Money::amount($due, $currency) }}</dd>
        </div>
    </dl>
    @if ($logos->isNotEmpty())
        <p class="mt-5 text-xs font-medium text-gray-500">{{ __('requests.pricing.methods') }}</p>
        <ul class="mt-2 flex flex-wrap items-center gap-2" aria-label="{{ __('requests.pricing.methods') }}">
            @foreach ($logos as [$logo, $name])
                <li class="flex h-9 items-center rounded-lg border border-gray-200 bg-[#fff] px-1.5"><img src="{{ $logo }}" alt="{{ $name }}" class="h-6 w-auto max-w-[4.5rem] rounded object-contain" loading="lazy"></li>
            @endforeach
        </ul>
    @endif
    <x-instalments place="form" :amount="$due" class="mt-4" />
    <button type="submit" form="{{ $formId }}" class="home-btn mt-6 w-full justify-center" data-test="pricing-submit">
        {{ __('requests.pricing.submit') }} @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])
    </button>
    <p class="mt-3 flex items-start gap-2 text-xs leading-relaxed text-gray-500">@svg('lucide-lock', 'mt-0.5 h-3.5 w-3.5 shrink-0', ['aria-hidden' => 'true']){{ __('requests.pricing.next', ['amount' => \App\Billing\Money::amount($due, $currency)]) }}</p>
    {{-- The refund rule, before anyone pays. --}}
    <p class="mt-2 flex items-start gap-2 text-xs leading-relaxed text-gray-500" data-test="pricing-final">@svg('lucide-info', 'mt-0.5 h-3.5 w-3.5 shrink-0', ['aria-hidden' => 'true'])<span>{{ __('requests.pricing.final') }} <a href="{{ route('refunds') }}" class="underline">{{ __('legal.refunds.title') }}</a></span></p>
</section>
