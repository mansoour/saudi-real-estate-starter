<x-layouts.admin :title="__('admin.payments.title')">
    <x-admin.section-tabs section="billing" />
    <p class="text-sm text-gray-600">{{ __('admin.payments.intro') }}</p>

    @php($money = fn (array $totals) => collect($totals)->map(fn ($total, $currency) => \App\Billing\PlanPresenter::amount($total, $currency))->implode(' · ') ?: \App\Billing\PlanPresenter::amount(0, 'SAR'))
    {{-- Bank and wallet transfers whose receipts wait for staff (members are told they activate within hours). --}}
    @if ($summary['review_count'] > 0)
        <a href="{{ route('admin.payments.index', ['status' => \App\Models\Payment::REVIEW]) }}" class="mt-4 flex items-center gap-2 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 hover:bg-amber-100" data-test="receipts-waiting">
            @svg('lucide-file-search', 'h-5 w-5', ['aria-hidden' => 'true']) {{ trans_choice('admin.payments.receipts_waiting', $summary['review_count'], ['count' => $summary['review_count']]) }}
        </a>
    @endif
    <x-admin.stats class="mt-4" data-test="payments-summary" :items="[
        ['label' => __('admin.payments.summary.month'), 'value' => $money($summary['month']), 'icon' => 'calendar', 'tone' => 'brand'],
        ['label' => __('admin.payments.summary.year'), 'value' => $money($summary['year']), 'icon' => 'trending-up', 'tone' => 'accent'],
        ['label' => __('admin.payments.summary.paid'), 'value' => $summary['paid_count'], 'icon' => 'circle-check', 'tone' => 'accent'],
        ['label' => __('admin.payments.summary.pending'), 'value' => $summary['pending_count'], 'icon' => 'hourglass', 'tone' => 'amber'],
    ]" />

    <form method="GET" action="{{ route('admin.payments.index') }}" role="search" class="mt-6 flex flex-wrap items-end gap-2">
        <div class="grow">
            <label for="search" class="sr-only">{{ __('admin.payments.search') }}</label>
            <x-text-input id="search" name="search" type="search" :value="$filters['search']" :placeholder="__('admin.payments.search')" class="block w-full" />
        </div>
        <label for="status-filter" class="sr-only">{{ __('admin.payments.status') }}</label>
        <select id="status-filter" name="status" class="rounded-md border-gray-300 text-sm shadow-sm">
            <option value="">{{ __('admin.payments.any_status') }}</option>
            @foreach (\App\Models\Payment::STATUSES as $status)
                <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ __('billing.statuses.'.$status) }}</option>
            @endforeach
        </select>
        <label for="plan-filter" class="sr-only">{{ __('admin.payments.plan') }}</label>
        <select id="plan-filter" name="plan" class="rounded-md border-gray-300 text-sm shadow-sm">
            <option value="">{{ __('admin.members.any_plan') }}</option>
            @foreach ($plans as $plan)
                <option value="{{ $plan->code }}" @selected($filters['plan'] === $plan->code)>{{ $plan->localized('name') }}</option>
            @endforeach
        </select>
        <x-primary-button>{{ __('admin.common.search') }}</x-primary-button>
    </form>

    @if ($payments->isEmpty())
        <p class="mt-6 rounded-lg border border-dashed border-gray-300 bg-white p-6 text-sm text-gray-500">{{ __('admin.payments.empty') }}</p>
    @else
        <div class="mt-4 overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-xs font-medium uppercase text-gray-500">
                    <tr>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.payments.reference') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.payments.member') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.payments.plan') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.payments.amount') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.payments.status') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.payments.date') }}</th>
                        <th scope="col" class="px-3 py-2"><span class="sr-only">{{ __('admin.translations.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($payments as $payment)
                        <tr data-test="payment-row">
                            <td class="whitespace-nowrap px-3 py-2 font-mono text-xs" dir="ltr">{{ $payment->reference() }}</td>
                            <td class="px-3 py-2">
                                <span class="block font-medium text-gray-900">{{ $payment->customer_name }}</span>
                                <span class="block text-xs text-gray-500" dir="ltr">{{ $payment->customer_email }}</span>
                                @unless ($payment->user)
                                    <span class="text-xs text-gray-400">{{ __('admin.payments.account_deleted') }}</span>
                                @endunless
                            </td>
                            <td class="px-3 py-2">
                                @if ($payment->isPack())
                                    {{ $payment->itemLabel() }}
                                    <span class="block text-xs text-gray-500">{{ __('admin.payments.pack') }}</span>
                                @else
                                    {{ $payment->plan->localized('name') }}
                                    <span class="block text-xs text-gray-500">{{ __('billing.periods.'.$payment->period) }}@if ($payment->is_renewal) · {{ __('admin.payments.renewal') }}@endif</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-3 py-2">{{ $payment->formattedAmount() }}</td>
                            <td class="px-3 py-2"><x-payment-status :status="$payment->status" /></td>
                            <td class="whitespace-nowrap px-3 py-2 text-gray-600">{{ ($payment->paid_at ?? $payment->created_at)->timezone(config('saas.business_timezone'))->format('Y-m-d H:i') }}</td>
                            <td class="px-3 py-2 text-end">
                                <a href="{{ route('admin.payments.show', $payment) }}" class="text-brand-700 underline">{{ __('admin.members.open') }}</a>
                                @if ($payment->hasInvoice())
                                    <a href="{{ route('admin.payments.invoice', $payment) }}" target="_blank" rel="noopener" class="ms-2 inline-flex items-center text-gray-500 hover:text-brand-700" title="{{ __('billing.invoice.view') }} · {{ $payment->invoice_number }}" aria-label="{{ __('billing.invoice.view') }} · {{ $payment->invoice_number }}" data-test="invoice-view">@svg('lucide-file-text', 'h-4 w-4', ['aria-hidden' => 'true'])</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $payments->links() }}</div>
    @endif
</x-layouts.admin>
