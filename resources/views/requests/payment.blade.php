{{-- A request that costs something (a deposit or the full price, Admin → Properties → Request forms): the amount and where the payment stands. Online payment opens once a payment gateway is connected; until then the team contacts the visitor. Opened from a signed link. --}}
@php
    $amount = \App\Billing\Money::amount((float) $item->payment_amount, (string) config('saas.currency', 'SAR'));
@endphp
<x-layouts.public :title="__('requests.payment.title')">
    <section class="mx-auto max-w-2xl px-4 py-12 sm:px-6" data-test="request-payment">
        <div class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-gray-200/70 sm:p-8">
            <p class="home-pill">{{ __('requests.kinds.'.$item->kind) }} · <span dir="ltr">{{ $item->reference() }}</span></p>
            <h1 class="mt-4 font-display text-3xl font-medium text-gray-900">{{ __('requests.payment.title') }}</h1>
            <p class="mt-2 text-gray-600">{{ __('requests.payment.intro') }}</p>

            <dl class="mt-6 divide-y divide-gray-100 rounded-2xl bg-cream px-5 text-sm">
                @if ($item->property)
                    <div class="flex justify-between gap-4 py-3"><dt class="text-gray-500">{{ __('requests.mail.property') }}</dt><dd class="text-end font-medium text-gray-900">{{ $item->property->localized('title') }}</dd></div>
                @endif
                <div class="flex justify-between gap-4 py-3"><dt class="text-gray-500">{{ __('requests.payment.what') }}</dt><dd class="font-medium text-gray-900">{{ __('requests.payment.modes.'.$item->payment_mode) }}</dd></div>
                <div class="flex justify-between gap-4 py-3"><dt class="text-gray-500">{{ __('requests.payment.amount') }}</dt><dd class="font-display text-xl font-semibold text-brand-800" data-test="payment-amount">{{ $amount }}</dd></div>
                <div class="flex justify-between gap-4 py-3"><dt class="text-gray-500">{{ __('requests.payment.status') }}</dt><dd class="font-medium text-gray-900" data-test="payment-status">{{ __('requests.payment.statuses.'.$item->payment_status) }}</dd></div>
            </dl>

            @if ($item->payment_status === 'pending')
                <div class="mt-6 rounded-2xl bg-sage p-4 text-sm text-brand-900" data-test="payment-soon">
                    <p class="font-semibold">{{ __('requests.payment.soon_title') }}</p>
                    <p class="mt-1">{{ __('requests.payment.soon_body') }}</p>
                </div>
                <button type="button" disabled class="mt-5 inline-flex w-full cursor-not-allowed items-center justify-center gap-2 rounded-full bg-brand-800/40 px-6 py-3 text-sm font-medium text-white">
                    @svg('lucide-lock', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('requests.payment.pay', ['amount' => $amount]) }}
                </button>
            @endif
            <p class="mt-6 text-sm text-gray-500">{{ __('requests.payment.reference', ['reference' => $item->reference()]) }}</p>
        </div>
    </section>
</x-layouts.public>
