<x-layouts.admin :title="__('admin.cancellations.title')">
    <x-admin.section-tabs section="billing" />
    <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.cancellations.intro') }}</p>

    <form method="GET" action="{{ route('admin.cancellations.index') }}" class="mt-6 flex flex-wrap items-end gap-2">
        <label for="status-filter" class="sr-only">{{ __('admin.cancellations.status') }}</label>
        <select id="status-filter" name="status" class="rounded-md border-gray-300 text-sm shadow-sm" onchange="this.form.submit()">
            @foreach ([...\App\Models\CancellationRequest::STATUSES, 'all'] as $option)
                <option value="{{ $option }}" @selected($status === $option)>{{ __('admin.cancellations.statuses.'.$option) }}@if ($option === 'open') ({{ $openCount }})@endif</option>
            @endforeach
        </select>
        <noscript><x-primary-button>{{ __('admin.common.search') }}</x-primary-button></noscript>
    </form>

    @if ($requests->isEmpty())
        <p class="mt-4 rounded-lg border border-dashed border-gray-300 bg-white p-6 text-sm text-gray-500">{{ __('admin.cancellations.empty') }}</p>
    @else
        <div class="mt-4 overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-xs font-medium uppercase text-gray-500">
                    <tr>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.payments.member') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.payments.plan') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.cancellations.reason') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.cancellations.status') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.payments.date') }}</th>
                        <th scope="col" class="px-3 py-2"><span class="sr-only">{{ __('admin.translations.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($requests as $item)
                        <tr data-test="cancellation-row">
                            <td class="px-3 py-2">{{ $item->user?->name }}<span class="block text-xs text-gray-500" dir="ltr">{{ $item->user?->email }}</span></td>
                            <td class="px-3 py-2">{{ $item->subscription?->plan?->localized('name') ?? '—' }}</td>
                            <td class="px-3 py-2">{{ __('billing.refund.reasons.'.$item->reason) }}</td>
                            <td class="px-3 py-2">{{ __('admin.cancellations.statuses.'.$item->status) }}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-gray-600">{{ $item->created_at->timezone(config('saas.business_timezone'))->format('Y-m-d H:i') }}</td>
                            <td class="px-3 py-2 text-end"><a href="{{ route('admin.cancellations.show', $item) }}" class="text-brand-700 underline">{{ __('admin.cancellations.open_request') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $requests->links() }}</div>
    @endif
</x-layouts.admin>
