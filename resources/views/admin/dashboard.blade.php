<x-layouts.admin :title="__('admin.dashboard.title')">
    @php
        $number = fn (int $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale());
        $maxSignups = max(1, ...array_column($chart ?: [['total' => 0]], 'total'));
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-lg font-semibold text-gray-900">{{ __('admin.dashboard.greeting', ['name' => strtok(auth()->user()->name, ' ')]) }}</p>
            <p class="text-sm text-gray-600">{{ __('admin.dashboard.intro') }}</p>
        </div>
        <p class="text-xs text-gray-500">{{ now()->timezone(config('saas.business_timezone'))->translatedFormat('l j F Y, H:i') }}</p>
    </div>

    {{-- The store's day --}}
    @if ($storeFigures !== [])
        <x-admin.stats class="mt-6" data-test="dashboard-store" :items="collect($storeFigures)->map(fn ($data, $figure) => [
            'label' => __('admin.dashboard.figures.'.$figure), 'value' => $data['value'], 'icon' => $data['icon'], 'tone' => $figure === 'to_prepare' ? 'accent' : 'brand',
        ])->values()->all()" />
    @endif

    {{-- Key figures --}}
    @if ($figures !== [])
        <x-admin.stats class="mt-6" data-test="dashboard-figures" :items="collect($figures)->map(fn ($data, $figure) => [
            'label' => __('admin.dashboard.figures.'.$figure), 'value' => $data['value'], 'icon' => $data['icon'],
            'hint' => isset($data['delta']) ? __('admin.dashboard.this_week', ['count' => ($data['delta'] > 0 ? '+' : '').$number($data['delta'])]) : null,
        ])->values()->all()" />
    @endif

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        {{-- Sign-ups chart --}}
        @if ($chart !== [])
            <section class="rounded-xl border border-gray-200 bg-white p-5 xl:col-span-2" aria-labelledby="signups-title">
                <div class="flex items-center justify-between">
                    <h2 id="signups-title" class="font-semibold">{{ __('admin.dashboard.signups') }}</h2>
                    <span class="text-sm text-gray-500">{{ __('admin.dashboard.signups_total', ['count' => $number(array_sum(array_column($chart, 'total')))]) }}</span>
                </div>
                <ol class="mt-6 flex h-40 items-end gap-1.5" data-test="signups-chart">
                    @foreach ($chart as $bar)
                        <li class="group relative flex h-full flex-1 flex-col justify-end" title="{{ $bar['day']->translatedFormat('j M') }}: {{ $bar['total'] }}">
                            <span class="sr-only">{{ $bar['day']->translatedFormat('j M') }}: {{ $number($bar['total']) }}</span>
                            <span class="block w-full rounded-t bg-brand-500 transition group-hover:bg-brand-600" style="height: {{ max(2, round($bar['total'] / $maxSignups * 100)) }}%" aria-hidden="true"></span>
                        </li>
                    @endforeach
                </ol>
                <div class="mt-2 flex justify-between text-[11px] text-gray-400" aria-hidden="true">
                    <span>{{ $chart[0]['day']->translatedFormat('j M') }}</span>
                    <span>{{ end($chart)['day']->translatedFormat('j M') }}</span>
                </div>
            </section>
        @endif

        {{-- Needs attention --}}
        <section class="rounded-xl border border-gray-200 bg-white p-5" aria-labelledby="attention-title" data-test="dashboard-attention">
            <h2 id="attention-title" class="font-semibold">{{ __('admin.dashboard.attention') }}</h2>
            <ul class="mt-3 divide-y divide-gray-100">
                @foreach ($attention as $item => $data)
                    <li>
                        <a href="{{ $data['route'] }}" class="flex items-center gap-3 py-2.5 text-sm hover:text-brand-700">
                            <span @class(['flex h-8 w-8 items-center justify-center rounded-lg', 'bg-amber-50 text-amber-700' => $data['count'] > 0, 'bg-gray-50 text-gray-400' => $data['count'] === 0])>@svg('lucide-'.$data['icon'], 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                            <span class="flex-1">{{ __("admin.dashboard.attention_items.{$item}") }}</span>
                            <span @class(['rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums', 'bg-amber-100 text-amber-800' => $data['count'] > 0, 'bg-gray-100 text-gray-500' => $data['count'] === 0])>{{ $number($data['count']) }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @if (collect($attention)->sum('count') === 0)
                <p class="mt-2 flex items-center gap-2 text-sm text-green-700">@svg('lucide-circle-check', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('admin.dashboard.all_clear') }}</p>
            @endif
        </section>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        @if ($latestOrders->isNotEmpty())
            <section class="rounded-xl border border-gray-200 bg-white p-5" aria-labelledby="latest-orders-title" data-test="dashboard-orders">
                <div class="flex items-center justify-between">
                    <h2 id="latest-orders-title" class="font-semibold">{{ __('admin.dashboard.latest_orders') }}</h2>
                    <a href="{{ route('admin.store.orders.index') }}" class="text-sm text-brand-700 hover:underline">{{ __('admin.dashboard.see_all') }}</a>
                </div>
                <ul class="mt-3 divide-y divide-gray-100">
                    @foreach ($latestOrders as $order)
                        <li class="flex items-center justify-between gap-3 py-2 text-sm">
                            <a href="{{ route('admin.store.orders.show', $order) }}" class="min-w-0 hover:underline">
                                <span class="block truncate font-medium">{{ $order->label() }} · {{ $order->customer_name }}</span>
                                <span class="block truncate text-xs text-gray-500">{{ trans_choice('store.orders.items_count', $order->items->sum('quantity'), ['count' => $order->items->sum('quantity')]) }} · {{ __('store.payment_methods.'.$order->payment_method) }}</span>
                            </a>
                            <span class="shrink-0 text-end">
                                <span class="block font-medium tabular-nums">{{ $order->money($order->total) }}</span>
                                @include('store.orders._status', ['order' => $order])
                            </span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($latestMembers->isNotEmpty())
            <section class="rounded-xl border border-gray-200 bg-white p-5" aria-labelledby="latest-members-title">
                <div class="flex items-center justify-between">
                    <h2 id="latest-members-title" class="font-semibold">{{ __('admin.dashboard.latest_members') }}</h2>
                    <a href="{{ route('admin.members.index') }}" class="text-sm text-brand-700 hover:underline">{{ __('admin.dashboard.see_all') }}</a>
                </div>
                <ul class="mt-3 divide-y divide-gray-100">
                    @foreach ($latestMembers as $member)
                        <li class="flex items-center justify-between gap-3 py-2 text-sm">
                            <a href="{{ route('admin.members.show', $member) }}" class="flex min-w-0 items-center gap-2 hover:underline">
                                <x-avatar :user="$member" size="h-8 w-8" text="text-xs" />
                                <span class="min-w-0"><span class="block truncate font-medium">{{ $member->name }}</span><span class="block truncate text-xs text-gray-500" dir="ltr">{{ $member->email }}</span></span>
                            </a>
                            <span class="shrink-0 text-xs text-gray-500">{{ $member->created_at->locale(app()->getLocale())->diffForHumans() }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($latestPayments->isNotEmpty())
            <section class="rounded-xl border border-gray-200 bg-white p-5" aria-labelledby="latest-payments-title">
                <div class="flex items-center justify-between">
                    <h2 id="latest-payments-title" class="font-semibold">{{ __('admin.dashboard.latest_payments') }}</h2>
                    <a href="{{ route('admin.payments.index') }}" class="text-sm text-brand-700 hover:underline">{{ __('admin.dashboard.see_all') }}</a>
                </div>
                <ul class="mt-3 divide-y divide-gray-100">
                    @foreach ($latestPayments as $payment)
                        <li class="flex items-center justify-between gap-3 py-2 text-sm">
                            <a href="{{ route('admin.payments.show', $payment) }}" class="min-w-0 hover:underline">
                                <span class="block truncate font-medium">{{ $payment->user?->name ?? '—' }}</span>
                                <span class="block truncate text-xs text-gray-500">{{ $payment->plan?->localized('name') }}</span>
                            </a>
                            <span class="shrink-0 text-end">
                                <span class="block font-medium tabular-nums" dir="ltr">{{ number_format((float) $payment->amount, 2) }} {{ $payment->currency }}</span>
                                <x-payment-status :status="$payment->status" />
                            </span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($audit->isNotEmpty())
            <section class="rounded-xl border border-gray-200 bg-white p-5" aria-labelledby="audit-title">
                <div class="flex items-center justify-between">
                    <h2 id="audit-title" class="font-semibold">{{ __('admin.dashboard.recent_audit') }}</h2>
                    <a href="{{ route('admin.audit.index') }}" class="text-sm text-brand-700 hover:underline">{{ __('admin.dashboard.see_all') }}</a>
                </div>
                <ul class="mt-3 space-y-2 text-sm">
                    @foreach ($audit as $entry)
                        <li class="flex items-start justify-between gap-3">
                            <span class="min-w-0">
                                @if (Lang::has('admin.audit.actions.'.$entry->action))
                                    <span class="block truncate font-medium">{{ __('admin.audit.actions.'.$entry->action) }}</span>
                                @else
                                    <span class="block truncate font-mono text-xs" dir="ltr">{{ $entry->action }}</span>
                                @endif
                                <span class="block text-xs text-gray-500">{{ $entry->actor?->name ?? __('admin.audit.system') }}</span>
                            </span>
                            <span class="shrink-0 text-xs text-gray-500">{{ $entry->created_at->locale(app()->getLocale())->diffForHumans() }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="rounded-xl border border-gray-200 bg-white p-5" aria-labelledby="security-title">
            <h2 id="security-title" class="flex items-center gap-2 font-semibold">@svg('lucide-shield-check', 'h-5 w-5 text-brand-600', ['aria-hidden' => 'true']) {{ __('admin.mfa.security_title') }}</h2>
            @if (auth()->user()->hasTwoFactorEnabled())
                <p class="mt-1 text-sm text-gray-600">{{ __('admin.mfa.security_enabled') }}</p>
                @if (app(\App\Services\Security\TwoFactorService::class)->recoveryCodesEnabled())
                    <form method="POST" action="{{ route('admin.mfa.recovery-codes.regenerate') }}" class="mt-3"
                          x-data @submit="if (! confirm(@js(__('admin.mfa.regenerate_confirm')))) $event.preventDefault()">
                        @csrf
                        <x-secondary-button type="submit">{{ __('admin.mfa.regenerate') }}</x-secondary-button>
                    </form>
                @endif
            @else
                <p class="mt-1 text-sm text-amber-700">{{ __('admin.mfa.security_off') }}</p>
                <a href="{{ route('two-factor.setup') }}" class="mt-3 inline-block text-sm font-medium text-brand-700 underline">{{ __('auth.two_factor.turn_on') }}</a>
            @endif
            <p class="mt-4 text-xs text-gray-500">{{ __('admin.dashboard.locales_active', ['count' => $number($localeCount)]) }}</p>
        </section>
    </div>
</x-layouts.admin>
