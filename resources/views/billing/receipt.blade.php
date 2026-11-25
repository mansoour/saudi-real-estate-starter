<x-app-layout>
    <x-slot name="title">{{ __('billing.receipt.title', ['reference' => $payment->reference()]) }}</x-slot>

    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
            <h1 class="text-xl font-semibold leading-tight text-gray-800">{{ __('billing.receipt.title', ['reference' => $payment->reference()]) }}</h1>
            <div class="flex flex-wrap items-center gap-4">
                @include('billing._invoice', ['payment' => $payment, 'route' => 'billing.invoice'])
                <button type="button" onclick="window.print()" class="inline-flex items-center gap-1 text-sm font-medium text-brand-700 hover:underline">
                    @svg('lucide-printer', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('billing.receipt.print') }}
                </button>
            </div>
        </div>
    </x-slot>

    @php($tz = config('saas.business_timezone'))
    <div class="py-8">
        <article class="mx-auto max-w-2xl rounded-lg border border-gray-200 bg-white p-8 print:border-0" data-test="receipt">
            <div class="flex items-start justify-between gap-4">
                <x-brand-mark size="h-10" />
                <div class="text-end text-sm">
                    <p class="font-semibold text-gray-900">{{ __('billing.receipt.heading') }}</p>
                    <p class="font-mono text-gray-600" dir="ltr">{{ $payment->reference() }}</p>
                    @if ($payment->status === 'refunded')
                        <x-payment-status :status="$payment->status" class="mt-1" />
                    @endif
                </div>
            </div>

            <dl class="mt-8 grid gap-4 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-500">{{ __('billing.receipt.billed_to') }}</dt><dd class="text-gray-900">{{ $payment->customer_name }}<span class="block text-gray-600" dir="ltr">{{ $payment->customer_email }}</span></dd></div>
                <div><dt class="text-gray-500">{{ __('billing.receipt.paid_on') }}</dt><dd class="text-gray-900">{{ $payment->paid_at?->timezone($tz)->format('Y-m-d H:i') ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">{{ __('billing.receipt.method') }}</dt><dd class="text-gray-900">{{ $payment->payment_method ? __('billing.methods.'.strtolower($payment->payment_method)) : '—' }}</dd></div>
                <div><dt class="text-gray-500">{{ __('billing.receipt.transaction') }}</dt><dd class="break-all font-mono text-gray-900" dir="ltr">{{ $payment->transaction_id }}</dd></div>
            </dl>

            <table class="mt-8 w-full text-sm">
                <thead class="border-b border-gray-200 text-gray-500">
                    <tr>
                        <th scope="col" class="py-2 text-start font-medium">{{ __('billing.receipt.item') }}</th>
                        <th scope="col" class="py-2 text-end font-medium">{{ __('billing.receipt.amount') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="border-b border-gray-100">
                        <td class="py-3">
                            {{ $payment->itemLabel() }}
                            @if ($payment->subscription)
                                <span class="block text-xs text-gray-500">{{ $payment->subscription->starts_at->timezone($tz)->format('Y-m-d') }} – {{ $payment->subscription->ends_at?->timezone($tz)->format('Y-m-d') }}</span>
                            @endif
                            @if ($payment->discount_percent)
                                <span class="block text-xs text-gray-500">{{ __('public.pricing.discount', ['percent' => $payment->discount_percent]) }}</span>
                            @endif
                        </td>
                        <td class="py-3 text-end">{{ $payment->formattedAmount() }}</td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row" class="pt-3 text-start font-semibold">{{ __('billing.receipt.total') }}</th>
                        <td class="pt-3 text-end font-semibold">{{ $payment->formattedAmount() }}</td>
                    </tr>
                </tfoot>
            </table>

            <p class="mt-8 text-xs text-gray-500">{{ __('billing.receipt.note') }}</p>
        </article>
        <p class="mx-auto mt-4 flex max-w-2xl flex-wrap justify-between gap-3 px-4 text-sm print:hidden">
            <a href="{{ route('billing.index') }}" class="text-gray-600 underline">{{ __('billing.payment.to_billing') }}</a>
            @if ($payment->isPaid())
                @php($policy = app(\App\Billing\Payments\RefundPolicy::class))
                <a href="{{ $payment->plan_id && $policy->problem($payment) === null ? route('billing.index').'#refund' : route('contact', ['topic' => 'refund', 'reference' => $payment->reference()]) }}" class="text-brand-700 underline" data-test="request-refund">{{ __('billing.receipt.request_refund') }}</a>
            @endif
        </p>
    </div>
</x-app-layout>
