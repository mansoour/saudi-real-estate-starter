<x-layouts.admin :title="__('requests.payments_admin.title')">
    {{-- Admin > Payments: what visitors paid for requests and owner listings, receipts to check first; each row opens its request. --}}
    @php
        $tz = config('saas.business_timezone');
        $currency = (string) config('saas.currency', 'SAR');
        $money = fn (float $amount) => \App\Billing\Money::amount($amount, $currency);
        $tone = ['pending' => 'bg-amber-100 text-amber-900', 'review' => 'bg-sky-100 text-sky-900', 'paid' => 'bg-green-100 text-green-900', 'waived' => 'bg-gray-100 text-gray-700', 'refunded' => 'bg-red-50 text-red-800', 'partly_refunded' => 'bg-red-50 text-red-800'];
        $pill = fn (bool $on) => $on ? 'rounded-full px-3 py-1 ring-1 bg-brand-700 text-white ring-brand-700' : 'rounded-full px-3 py-1 ring-1 bg-white text-gray-700 ring-gray-200 hover:bg-gray-50';
        $query = fn (?string $status) => route('admin.payments.index', array_filter(['status' => $status, 'search' => $filters['search'] ?: null]));
    @endphp
    <div class="flex flex-wrap items-start justify-between gap-4">
        <p class="max-w-3xl text-sm text-gray-600">{{ __('requests.payments_admin.intro') }}</p>
        @can(\App\Enums\Permission::BillingManage->value)
            <a href="{{ route('admin.payment-accounts.index') }}" class="inline-flex items-center gap-2 rounded-md border border-gray-200 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50" data-test="payments-accounts-link">@svg('lucide-landmark', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('requests.payments_admin.accounts') }}</a>
        @endcan
    </div>

    <x-admin.stats class="mt-5" data-test="payments-totals" :items="[
        ['label' => __('requests.payments_admin.totals.review'), 'value' => $totals['review'], 'icon' => 'file-search', 'tone' => 'accent'],
        ['label' => __('requests.payments_admin.totals.paid_month'), 'value' => $money($totals['paid_month']), 'icon' => 'calendar-range', 'tone' => 'brand'],
        ['label' => __('requests.payments_admin.totals.paid_all'), 'value' => $money($totals['paid_all']), 'icon' => 'banknote', 'tone' => 'brand'],
        ['label' => __('requests.payments_admin.totals.refunded_all'), 'value' => $money($totals['refunded_all']), 'icon' => 'undo-2', 'tone' => 'brand'],
    ]" />

    <nav class="mt-5 flex flex-wrap gap-2 text-sm" aria-label="{{ __('requests.payment.status') }}">
        <a href="{{ $query(null) }}" class="{{ $pill($filters['status'] === null) }}">{{ __('requests.payments_admin.all') }}</a>
        @foreach (config('real_estate.payment_statuses') as $option)
            <a href="{{ $query($option) }}" class="{{ $pill($filters['status'] === $option) }}" data-test="payments-status-{{ $option }}">{{ __('requests.payment.statuses.'.$option) }}</a>
        @endforeach
    </nav>
    <form method="GET" class="mt-4 flex flex-wrap items-end gap-3">
        @if ($filters['status'])<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
        <div><x-input-label for="search" :value="__('requests.admin.search_label')" /><x-text-input id="search" name="search" :value="$filters['search']" :placeholder="__('requests.payments_admin.search')" class="mt-1 w-72" /></div>
        <x-primary-button>{{ __('requests.admin.filter') }}</x-primary-button>
    </form>

    <div class="mt-5 overflow-x-auto rounded-xl border border-gray-200 bg-white">
        <table class="min-w-full divide-y divide-gray-200 text-sm" data-test="payments-table">
            <thead class="bg-gray-50 text-start text-xs font-semibold uppercase text-gray-500">
                <tr>
                    <th class="px-4 py-3 text-start">{{ __('requests.payments_admin.columns.request') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('requests.payments_admin.columns.visitor') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('requests.payments_admin.columns.due') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('requests.payments_admin.columns.paid') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('requests.payments_admin.columns.account') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('requests.payment.status') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($payments as $item)
                    <tr class="hover:bg-gray-50" data-test="payment-row-{{ $item->id }}">
                        <td class="px-4 py-3"><a href="{{ route('admin.requests.show', $item) }}" class="font-medium text-brand-700 hover:underline" dir="ltr">{{ $item->reference() }}</a><span class="block text-xs text-gray-500">{{ $item->kindLabel() }} · {{ $item->created_at->timezone($tz)->translatedFormat('j M Y') }}</span></td>
                        <td class="px-4 py-3"><span class="block font-medium text-gray-900">{{ $item->name }}</span><span class="block text-xs text-gray-500" dir="ltr">{{ \App\Support\MobileNumber::local($item->phone) }}</span></td>
                        <td class="px-4 py-3 tabular-nums">{{ $money((float) $item->payment_amount) }}<span class="block text-xs text-gray-500">{{ __('requests.payment.modes.'.$item->payment_mode) }}@if ($item->payment_total !== null) · {{ __('requests.payment.total') }} {{ $money((float) $item->payment_total) }}@endif</span></td>
                        <td class="px-4 py-3 tabular-nums">{{ $item->paid_amount !== null ? $money((float) $item->paid_amount) : '–' }}@if ((float) $item->refunded_amount > 0)<span class="block text-xs text-red-700">{{ __('requests.manage.refunded') }} {{ $money((float) $item->refunded_amount) }}</span>@endif</td>
                        <td class="px-4 py-3">{{ $item->paymentAccount?->name() ?? '–' }}@if ($item->receipt_path)<a href="{{ route('admin.requests.receipt', $item) }}" target="_blank" rel="noopener" class="block text-xs text-brand-700 underline">{{ __('requests.manage.receipt_open') }}</a>@endif</td>
                        <td class="px-4 py-3"><span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $tone[$item->payment_status] ?? 'bg-gray-100 text-gray-700' }}">{{ __('requests.payment.statuses.'.$item->payment_status) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">{{ __('requests.payments_admin.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $payments->links() }}</div>
</x-layouts.admin>
