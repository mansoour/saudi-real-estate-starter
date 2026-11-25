<x-layouts.admin :title="__('admin.subscriptions.title')">
    <x-admin.section-tabs section="billing" />
    @php($tz = config('saas.business_timezone'))
    <p class="text-sm text-gray-600">{{ __('admin.subscriptions.intro') }}</p>

    <x-admin.stats class="mt-4" data-test="subscriptions-summary" :items="collect(['current' => ['repeat', 'brand'], 'ending' => ['calendar-clock', 'amber'], 'auto_renew' => ['refresh-cw', 'sky']])->map(fn ($look, $key) => ['label' => __('admin.subscriptions.counts.'.$key), 'value' => $counts[$key], 'icon' => $look[0], 'tone' => $look[1]])->values()->all()" />

    <form method="GET" action="{{ route('admin.subscriptions.index') }}" role="search" class="mt-6 flex flex-wrap items-end gap-2">
        <div class="grow">
            <label for="search" class="sr-only">{{ __('admin.members.search') }}</label>
            <x-text-input id="search" name="search" type="search" :value="$filters['search']" :placeholder="__('admin.members.search')" class="block w-full" />
        </div>
        <label for="state-filter" class="sr-only">{{ __('admin.subscriptions.state') }}</label>
        <select id="state-filter" name="state" class="rounded-md border-gray-300 text-sm shadow-sm">
            @foreach (\App\Http\Controllers\Admin\SubscriptionController::STATES as $state)
                <option value="{{ $state }}" @selected($filters['state'] === $state)>{{ __('admin.subscriptions.filters.'.$state) }}</option>
            @endforeach
            <option value="all" @selected($filters['state'] === 'all')>{{ __('admin.subscriptions.filters.all') }}</option>
        </select>
        <label for="plan-filter" class="sr-only">{{ __('admin.payments.plan') }}</label>
        <select id="plan-filter" name="plan" class="rounded-md border-gray-300 text-sm shadow-sm">
            <option value="">{{ __('admin.members.any_plan') }}</option>
            @foreach ($plans as $plan)
                <option value="{{ $plan->code }}" @selected($filters['plan'] === $plan->code)>{{ $plan->localized('name') }}</option>
            @endforeach
        </select>
        <label for="source-filter" class="sr-only">{{ __('admin.subscriptions.source') }}</label>
        <select id="source-filter" name="source" class="rounded-md border-gray-300 text-sm shadow-sm">
            <option value="">{{ __('admin.subscriptions.any_source') }}</option>
            @foreach (['paymob', 'tuwaiqpay', 'transfer', 'manual'] as $source)
                <option value="{{ $source }}" @selected($filters['source'] === $source)>{{ __('admin.subscriptions.sources.'.$source) }}</option>
            @endforeach
        </select>
        <x-primary-button>{{ __('admin.common.search') }}</x-primary-button>
        <a href="{{ route('admin.payments.index') }}" class="ms-auto text-sm text-brand-700 underline">{{ __('admin.subscriptions.to_payments') }}</a>
    </form>

    @if ($subscriptions->isEmpty())
        <p class="mt-6 rounded-lg border border-dashed border-gray-300 bg-white p-6 text-sm text-gray-500">{{ __('admin.subscriptions.empty') }}</p>
    @else
        <div class="mt-4 overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-xs font-medium uppercase text-gray-500">
                    <tr>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.payments.member') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.payments.plan') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.subscriptions.period') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.subscriptions.source') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.subscriptions.state') }}</th>
                        <th scope="col" class="px-3 py-2"><span class="sr-only">{{ __('admin.translations.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($subscriptions as $subscription)
                        <tr data-test="subscription-row">
                            <td class="px-3 py-2">
                                <span class="block font-medium text-gray-900">{{ $subscription->user?->name ?? '—' }}</span>
                                <span class="block text-xs text-gray-500" dir="ltr">{{ $subscription->user?->email }}</span>
                            </td>
                            <td class="px-3 py-2">
                                {{ $subscription->plan->localized('name') }}
                                @if ($subscription->billing_period)
                                    <span class="block text-xs text-gray-500">{{ __('billing.periods.'.$subscription->billing_period) }}@if ($subscription->auto_renew) · {{ __('admin.subscriptions.auto_renew') }}@endif</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-3 py-2 text-gray-600">{{ $subscription->starts_at->timezone($tz)->format('Y-m-d') }} – {{ $subscription->ends_at?->timezone($tz)->format('Y-m-d') ?? __('admin.members.open_ended') }}</td>
                            <td class="px-3 py-2">
                                {{ __('admin.subscriptions.sources.'.(in_array($subscription->source, ['paymob', 'tuwaiqpay', 'transfer'], true) ? $subscription->source : 'manual')) }}
                                @if ($subscription->payment)
                                    <a href="{{ route('admin.payments.show', $subscription->payment) }}" class="block text-xs text-brand-700 underline" dir="ltr">{{ $subscription->payment->reference() }} · {{ $subscription->payment->formattedAmount() }}</a>
                                @endif
                            </td>
                            <td class="px-3 py-2">{{ __('admin.subscriptions.states.'.$subscription->state()) }}</td>
                            <td class="px-3 py-2 text-end">
                                @if ($subscription->user)
                                    <a href="{{ route('admin.members.show', $subscription->user) }}" class="text-brand-700 underline">{{ __('admin.members.open') }}</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $subscriptions->links() }}</div>
    @endif
</x-layouts.admin>
