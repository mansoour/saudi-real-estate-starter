<x-layouts.admin :title="__('admin.sections.promo_codes')">
    <x-admin.section-tabs section="marketing" />
    @php
        $money = fn (array $totals) => collect($totals)->map(fn ($amount, $currency) => \App\Billing\PlanPresenter::amount($amount, $currency))->implode(' · ') ?: '—';
    @endphp

    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.promo_codes.intro') }}</p>
        @can(\App\Enums\Permission::BillingManage->value)
            <a href="{{ route('admin.promo-codes.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-900" data-test="promo-create">@svg('lucide-plus', 'h-4 w-4 text-accent', ['aria-hidden' => 'true']){{ __('admin.promo_codes.create') }}</a>
        @endcan
    </div>

    @if (str_starts_with((string) session('status'), 'telegram-'))
        <div class="mt-4">@include('admin.telegram._status')</div>
    @elseif (session('status'))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.promo_codes.status.'.session('status')) }}</p>
    @endif

    <x-admin.stats class="mt-4" :items="[
        ['label' => __('admin.promo_codes.totals.codes'), 'value' => $totals['codes'], 'icon' => 'ticket-percent', 'tone' => 'brand'],
        ['label' => __('admin.promo_codes.totals.uses'), 'value' => $totals['uses'], 'icon' => 'shopping-cart', 'tone' => 'accent'],
        ['label' => __('admin.promo_codes.totals.revenue'), 'value' => \App\Billing\PlanPresenter::amount($totals['revenue'], 'SAR'), 'icon' => 'trending-up', 'tone' => 'accent'],
        ['label' => __('admin.promo_codes.totals.discount'), 'value' => \App\Billing\PlanPresenter::amount($totals['discount'], 'SAR'), 'icon' => 'percent', 'tone' => 'accent'],
    ]" />

    @if ($codes->isEmpty())
        <p class="mt-6 rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-10 text-center text-sm text-gray-500">{{ __('admin.promo_codes.empty') }}</p>
    @else
        <div class="mt-6 overflow-x-auto rounded-2xl border border-gray-200 bg-white">
            <table class="min-w-full divide-y divide-gray-100 text-sm">
                <thead class="text-xs uppercase">
                    <tr>
                        @foreach (['code', 'discount', 'partner', 'limits', 'uses', 'revenue', 'commission', 'state'] as $column)
                            <th scope="col" class="px-4 py-2 text-start font-semibold">{{ __("admin.promo_codes.columns.{$column}") }}</th>
                        @endforeach
                        <th></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($codes as $code)
                        @php
                            $stat = $stats[$code->id];
                        @endphp
                        <tr data-test="promo-row">
                            <td class="px-4 py-3"><span class="font-mono font-bold text-brand-800" dir="ltr">{{ $code->code }}</span>@if ($code->description)<span class="block text-xs text-gray-500" dir="auto">{{ $code->description }}</span>@endif</td>
                            <td class="px-4 py-3 font-semibold tabular-nums">{{ $code->discount_percent }}%</td>
                            <td class="px-4 py-3">@if ($code->partner)<a href="{{ route('admin.partners.show', $code->partner) }}" class="text-brand-700 underline">{{ $code->partner->full_name }}</a><span class="block text-xs text-gray-500">{{ __('admin.promo_codes.commission_rate', ['percent' => $code->commissionPercent()]) }}</span>@else<span class="text-gray-400">—</span>@endif</td>
                            <td class="px-4 py-3 text-xs text-gray-600">
                                @if ($code->max_uses){{ __('admin.promo_codes.max_uses', ['count' => $code->max_uses]) }}<br>@endif
                                @if ($code->ends_at){{ __('admin.promo_codes.until', ['date' => $code->ends_at->timezone(config('saas.business_timezone'))->translatedFormat('j M Y')]) }}<br>@endif
                                @if ($code->first_payment_only){{ __('admin.promo_codes.fields.first_payment_only') }}@endif
                            </td>
                            <td class="px-4 py-3 tabular-nums">{{ $stat['uses'] }}</td>
                            <td class="px-4 py-3 tabular-nums">{{ $money($stat['revenue']) }}<span class="block text-xs text-gray-500">−{{ $money($stat['discount']) }}</span></td>
                            <td class="px-4 py-3 tabular-nums">{{ $money($stat['commission']) }}</td>
                            <td class="px-4 py-3"><span @class(['rounded-full px-2 py-0.5 text-xs font-semibold', 'bg-brand-100 text-brand-900' => $code->is_active, 'bg-gray-100 text-gray-600' => ! $code->is_active])>{{ $code->is_active ? __('admin.promo_codes.active') : __('admin.promo_codes.inactive') }}</span></td>
                            <td class="px-4 py-3 text-end">
                                <div class="flex flex-wrap justify-end gap-2">
                                    {{-- Announce it in the Telegram channels that receive promotions. --}}
                                    @if ($code->is_active)
                                        @can(\App\Enums\Permission::TelegramManage->value)
                                            <form method="POST" action="{{ route('admin.telegram.promotions', $code) }}" onsubmit="return confirm(@js(__('telegram.admin.promotion.confirm', ['code' => $code->code])))">
                                                @csrf
                                                <button type="submit" class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50" data-test="promo-telegram">@svg('lucide-send', 'h-3.5 w-3.5 rtl:-scale-x-100', ['aria-hidden' => 'true']){{ __('telegram.admin.promotion.button') }}</button>
                                            </form>
                                        @endcan
                                    @endif
                                    @can(\App\Enums\Permission::BillingManage->value)<a href="{{ route('admin.promo-codes.edit', $code) }}" class="rounded-md px-2 py-1 text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('admin.promo_codes.edit') }}</a>@endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $codes->links() }}</div>
    @endif
</x-layouts.admin>
