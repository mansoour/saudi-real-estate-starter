<x-layouts.admin :title="__('requests.admin.title')">
    @php
        $tz = config('saas.business_timezone');
        $kind = $filters['kind'] ?? null;
        $tone = ['new' => 'bg-amber-100 text-amber-900', 'in_progress' => 'bg-sky-100 text-sky-900', 'completed' => 'bg-green-100 text-green-900', 'closed' => 'bg-gray-200 text-gray-800', 'cancelled' => 'bg-gray-100 text-gray-700'];
        $pill = fn (bool $on) => $on ? 'rounded-full px-3 py-1 ring-1 bg-brand-700 text-white ring-brand-700' : 'rounded-full px-3 py-1 ring-1 bg-white text-gray-700 ring-gray-200 hover:bg-gray-50';
        $query = fn (array $change) => route('admin.requests.index', array_filter([...request()->only(['kind', 'status', 'q', 'payment', 'mine']), ...$change], fn ($v) => $v !== null && $v !== ''));
    @endphp
    <p class="max-w-3xl text-sm text-gray-600">{{ __('requests.admin.intro') }}</p>
    @if (session('status') && Lang::has('requests.admin.flash.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('requests.admin.flash.'.session('status')) }}</p>
    @endif

    {{-- Kinds, with how many are new in each. --}}
    <nav class="mt-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('requests.admin.kind') }}">
        <a href="{{ $query(['kind' => null]) }}" class="{{ $pill($kind === null) }}" @if ($kind === null) aria-current="page" @endif>{{ __('requests.admin.all_kinds') }}@if (array_sum($counts)) · {{ array_sum($counts) }}@endif</a>
        @foreach ([...config('real_estate.request_kinds'), ...array_keys(\App\Models\RequestForm::custom())] as $option)
            <a href="{{ $query(['kind' => $option]) }}" class="{{ $pill($kind === $option) }}" @if ($kind === $option) aria-current="page" @endif data-test="request-kind-{{ $option }}">{{ \App\Models\RequestForm::nameOf($option) ?? __('requests.kinds.'.$option) }}@if ($counts[$option] ?? 0) · {{ $counts[$option] }}@endif</a>
        @endforeach
    </nav>

    <form method="GET" class="mt-4 flex flex-wrap items-end gap-3">
        @if ($kind)<input type="hidden" name="kind" value="{{ $kind }}">@endif
        <input type="hidden" name="status" value="{{ $status }}">
        <div class="grow sm:grow-0"><x-input-label for="q" :value="__('requests.admin.search_label')" /><x-text-input id="q" name="q" :value="$filters['q'] ?? ''" :placeholder="__('requests.admin.search')" class="mt-1 w-full sm:w-72" /></div>
        <div>
            <x-input-label for="payment" :value="__('requests.payment.status')" />
            <select id="payment" name="payment" class="mt-1 rounded-md border-gray-300 text-sm shadow-sm">
                <option value="">{{ __('requests.manage.any_payment') }}</option>
                @foreach (config('real_estate.payment_statuses') as $option)
                    <option value="{{ $option }}" @selected(($filters['payment'] ?? '') === $option)>{{ __('requests.payment.statuses.'.$option) }}</option>
                @endforeach
            </select>
        </div>
        <label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="mine" value="1" @checked($filters['mine'] ?? false) class="rounded border-gray-300 text-brand-600"> {{ __('requests.manage.mine') }}</label>
        <x-secondary-button type="submit">{{ __('requests.admin.filter') }}</x-secondary-button>
    </form>

    {{-- Status tabs above the list, each with how many requests it holds. --}}
    <nav class="no-scrollbar mt-6 flex gap-1 overflow-x-auto border-b border-gray-200 text-sm" aria-label="{{ __('requests.admin.status') }}" data-test="request-status-tabs">
        @foreach (['open', ...config('real_estate.request_statuses'), 'all'] as $option)
            @php($on = $status === $option)
            <a href="{{ $query(['status' => $option === 'open' ? null : $option]) }}" @class([
                '-mb-px inline-flex shrink-0 items-center gap-2 border-b-2 px-3 py-2.5 font-medium transition',
                'border-brand-600 text-brand-800' => $on,
                'border-transparent text-gray-600 hover:border-gray-300 hover:text-gray-900' => ! $on,
            ]) @if ($on) aria-current="page" @endif data-test="request-status-{{ $option }}">
                {{ __('requests.admin.statuses.'.$option) }}
                <span @class(['rounded-full px-2 py-0.5 text-xs tabular-nums', 'bg-brand-700 text-white' => $on, 'bg-gray-100 text-gray-600' => ! $on])>{{ $statusCounts[$option] ?? 0 }}</span>
            </a>
        @endforeach
    </nav>

    @if ($requests->isEmpty())
        <p class="mt-6 rounded-lg border border-dashed border-gray-300 bg-white px-6 py-10 text-center text-sm text-gray-500" data-test="requests-empty">{{ __('requests.admin.empty') }}</p>
    @else
        <div class="mt-4 overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-xs font-medium uppercase text-gray-500">
                    <tr>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('requests.admin.columns.request') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('requests.admin.columns.from') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('requests.admin.columns.about') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('requests.admin.columns.status') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('requests.admin.columns.received') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($requests as $item)
                        <tr @class(['bg-amber-50/40' => $item->status === 'new']) data-test="request-row">
                            <td class="px-3 py-2">
                                <a href="{{ route('admin.requests.show', $item) }}" class="font-medium text-brand-700 hover:underline">{{ $item->kindLabel() }}</a>
                                <span class="block font-mono text-xs text-gray-500" dir="ltr">{{ $item->reference() }}</span>
                            </td>
                            <td class="px-3 py-2">
                                <span class="block font-medium text-gray-900">{{ $item->name }}</span>
                                <span class="block text-xs text-gray-500" dir="ltr">{{ $item->phone }}</span>
                            </td>
                            <td class="px-3 py-2 text-gray-700">
                                @if ($item->property)
                                    {{ $item->property->localized('title') }} <span class="font-mono text-xs text-gray-500" dir="ltr">{{ $item->property->reference() }}</span>
                                @else
                                    {{ collect([$item->detail('type') ? $realEstate->typeName($item->detail('type')) : null, $item->detail('city') ? $realEstate->cityName($item->detail('city')) : null])->filter()->implode(__('properties.location_separator')) }}
                                @endif
                            </td>
                            <td class="px-3 py-2">
                                <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $tone[$item->status] ?? '' }}">{{ __('requests.admin.statuses.'.$item->status) }}</span>
                                @if ($item->assignee)<span class="mt-0.5 block text-xs text-gray-500">{{ $item->assignee->name }}</span>@endif
                            </td>
                            <td class="px-3 py-2 text-gray-600">{{ $item->created_at->timezone($tz)->translatedFormat('j M Y, H:i') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $requests->links() }}</div>
    @endif
</x-layouts.admin>
