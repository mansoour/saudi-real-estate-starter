<x-layouts.admin :title="__('admin.dashboard.title')">
    @php
        $number = fn (int $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale());
        $maxRequests = max(1, ...array_column($chart ?: [['total' => 0]], 'total'));
        $currency = (string) config('saas.currency', 'SAR');
        $tz = config('saas.business_timezone');
        $statusTone = ['new' => 'bg-amber-100 text-amber-900', 'in_progress' => 'bg-sky-100 text-sky-900', 'completed' => 'bg-emerald-100 text-emerald-900', 'closed' => 'bg-gray-100 text-gray-700', 'cancelled' => 'bg-gray-100 text-gray-600'];
        $paymentTone = ['review' => 'bg-amber-100 text-amber-900', 'paid' => 'bg-emerald-100 text-emerald-900', 'refunded' => 'bg-gray-100 text-gray-700', 'partly_refunded' => 'bg-gray-100 text-gray-700'];
    @endphp

    {{-- Welcome: the office's day at a glance, with shortcuts to what this staff member may do. --}}
    <section class="admin-hero relative overflow-hidden rounded-3xl p-6 text-white sm:p-8" data-test="dashboard-hero">
        <div class="relative flex flex-wrap items-start justify-between gap-6">
            <div class="min-w-0">
                <p class="text-sm text-white/70">{{ now()->timezone($tz)->translatedFormat('l j F Y') }}</p>
                <h1 class="mt-1 font-display text-2xl font-bold sm:text-3xl">{{ __('admin.dashboard.greeting', ['name' => strtok(auth()->user()->name, ' ')]) }}</h1>
                <p class="mt-2 max-w-xl text-sm leading-relaxed text-white/75">{{ __('admin.dashboard.intro') }}</p>
            </div>
            @if ($actions !== [])
                <nav class="flex flex-wrap gap-2" aria-label="{{ __('admin.dashboard.shortcuts') }}">
                    @foreach ($actions as $action)
                        <a href="{{ $action['route'] }}" @class([
                            'inline-flex items-center gap-2 rounded-full px-4 py-2 text-sm font-semibold transition',
                            'bg-accent text-brand-900 hover:bg-accent/90' => $loop->first,
                            'bg-white/10 text-white ring-1 ring-white/20 hover:bg-white/20' => ! $loop->first,
                        ])>@svg('lucide-'.$action['icon'], 'h-4 w-4', ['aria-hidden' => 'true']){{ __('admin.dashboard.actions.'.$action['label']) }}</a>
                    @endforeach
                </nav>
            @endif
        </div>

        @if ($officeFigures !== [])
            <dl class="relative mt-8 grid grid-cols-2 gap-3 lg:grid-cols-4" data-test="dashboard-office">
                @foreach ($officeFigures as $figure => $data)
                    <div class="rounded-2xl bg-white/[.07] p-4 ring-1 ring-white/15">
                        <dt class="flex items-center gap-2 text-xs font-medium text-white/75">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-accent text-brand-900" aria-hidden="true">@svg('lucide-'.$data['icon'], 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                            {{ __('admin.dashboard.figures.'.$figure) }}
                        </dt>
                        <dd class="mt-3 text-2xl font-bold tabular-nums">{{ is_int($data['value']) ? $number($data['value']) : $data['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif
    </section>

    {{-- Key figures: white cards, the change this week in a small pill. --}}
    @if ($figures !== [])
        <dl class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-3 xl:grid-cols-6" data-test="dashboard-figures">
            @foreach ($figures as $figure => $data)
                <div class="admin-figure rounded-2xl border border-gray-200 bg-white p-4">
                    <dt class="flex items-center justify-between gap-2">
                        <span class="text-xs font-medium text-gray-500">{{ __('admin.dashboard.figures.'.$figure) }}</span>
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-800 to-brand-600 text-accent" aria-hidden="true">@svg('lucide-'.$data['icon'], 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                    </dt>
                    <dd class="mt-2 text-2xl font-bold tabular-nums text-gray-900">{{ $number($data['value']) }}</dd>
                    @isset($data['delta'])
                        <dd class="mt-1">
                            <span @class(['inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold', 'bg-emerald-50 text-emerald-700' => $data['delta'] > 0, 'bg-gray-100 text-gray-500' => $data['delta'] <= 0])>
                                @if ($data['delta'] > 0)@svg('lucide-trending-up', 'h-3 w-3', ['aria-hidden' => 'true'])@endif
                                {{ __('admin.dashboard.this_week', ['count' => ($data['delta'] > 0 ? '+' : '').$number($data['delta'])]) }}
                            </span>
                        </dd>
                    @endisset
                </div>
            @endforeach
        </dl>
    @endif

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        {{-- Requests over two weeks --}}
        @if ($chart !== [])
            <section class="admin-panel xl:col-span-2" aria-labelledby="requests-chart-title">
                <header class="admin-panel__head">
                    <h2 id="requests-chart-title" class="admin-panel__title"><span class="admin-panel__icon" aria-hidden="true">@svg('lucide-chart-column', 'h-4 w-4')</span>{{ __('admin.dashboard.requests_chart') }}</h2>
                    <span class="text-sm text-gray-500">{{ __('admin.dashboard.requests_chart_total', ['count' => $number(array_sum(array_column($chart, 'total')))]) }}</span>
                </header>
                <ol class="mt-6 flex h-44 items-end gap-1.5 border-b border-gray-100" data-test="requests-chart">
                    @foreach ($chart as $bar)
                        <li class="group relative flex h-full flex-1 flex-col justify-end" title="{{ $bar['day']->translatedFormat('j M') }}: {{ $bar['total'] }}">
                            <span class="sr-only">{{ $bar['day']->translatedFormat('j M') }}: {{ $number($bar['total']) }}</span>
                            @if ($bar['total'] > 0)<span class="mb-1 text-center text-[10px] font-semibold tabular-nums text-gray-500 opacity-0 transition group-hover:opacity-100" aria-hidden="true">{{ $number($bar['total']) }}</span>@endif
                            <span @class(['block w-full rounded-t-md transition', 'bg-gradient-to-t from-brand-700 to-brand-500 group-hover:from-brand-800' => $bar['total'] > 0, 'bg-gray-100' => $bar['total'] === 0])
                                  style="height: {{ $bar['total'] > 0 ? max(6, round($bar['total'] / $maxRequests * 100)) : 3 }}%" aria-hidden="true"></span>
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
        <section @class(['admin-panel', 'xl:col-span-3' => $chart === []]) aria-labelledby="attention-title" data-test="dashboard-attention">
            <header class="admin-panel__head">
                <h2 id="attention-title" class="admin-panel__title"><span class="admin-panel__icon" aria-hidden="true">@svg('lucide-bell-ring', 'h-4 w-4')</span>{{ __('admin.dashboard.attention') }}</h2>
            </header>
            @if (collect($attention)->sum('count') === 0)
                <p class="mt-4 flex items-center gap-2 rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">@svg('lucide-circle-check', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('admin.dashboard.all_clear') }}</p>
            @endif
            <ul class="mt-3 space-y-1.5">
                @foreach ($attention as $item => $data)
                    <li>
                        <a href="{{ $data['route'] }}" @class([
                            'flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm transition',
                            'bg-amber-50 text-amber-950 hover:bg-amber-100' => $data['count'] > 0,
                            'text-gray-600 hover:bg-gray-50' => $data['count'] === 0,
                        ])>
                            <span @class(['flex h-8 w-8 shrink-0 items-center justify-center rounded-lg', 'bg-amber-500 text-white' => $data['count'] > 0, 'bg-gray-100 text-gray-400' => $data['count'] === 0])>@svg('lucide-'.$data['icon'], 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                            <span class="flex-1">{{ __("admin.dashboard.attention_items.{$item}") }}</span>
                            <span @class(['rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums', 'bg-white text-amber-800 ring-1 ring-amber-200' => $data['count'] > 0, 'text-gray-400' => $data['count'] === 0])>{{ $number($data['count']) }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        @if ($latestRequests->isNotEmpty())
            <section class="admin-panel" aria-labelledby="latest-requests-title" data-test="dashboard-requests">
                <header class="admin-panel__head">
                    <h2 id="latest-requests-title" class="admin-panel__title"><span class="admin-panel__icon" aria-hidden="true">@svg('lucide-inbox', 'h-4 w-4')</span>{{ __('admin.dashboard.latest_requests') }}</h2>
                    <a href="{{ route('admin.requests.index') }}" class="admin-panel__link">{{ __('admin.dashboard.see_all') }}</a>
                </header>
                <ul class="mt-3 divide-y divide-gray-100">
                    @foreach ($latestRequests as $item)
                        <li>
                            <a href="{{ route('admin.requests.show', $item) }}" class="flex items-center justify-between gap-3 py-2.5 text-sm hover:text-brand-700">
                                <span class="min-w-0">
                                    <span class="block truncate font-medium text-gray-900">{{ $item->name }}</span>
                                    <span class="block truncate text-xs text-gray-500"><span dir="ltr">{{ $item->reference() }}</span> · {{ $item->kindLabel() }} · {{ $item->created_at->locale(app()->getLocale())->diffForHumans() }}</span>
                                </span>
                                <span class="shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold {{ $statusTone[$item->status] ?? 'bg-gray-100 text-gray-700' }}">{{ __('requests.admin.statuses.'.$item->status) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($latestPayments->isNotEmpty())
            <section class="admin-panel" aria-labelledby="latest-payments-title">
                <header class="admin-panel__head">
                    <h2 id="latest-payments-title" class="admin-panel__title"><span class="admin-panel__icon" aria-hidden="true">@svg('lucide-receipt', 'h-4 w-4')</span>{{ __('admin.dashboard.latest_payments') }}</h2>
                    <a href="{{ route('admin.payments.index') }}" class="admin-panel__link">{{ __('admin.dashboard.see_all') }}</a>
                </header>
                <ul class="mt-3 divide-y divide-gray-100">
                    @foreach ($latestPayments as $item)
                        <li>
                            <a href="{{ route('admin.requests.show', $item) }}" class="flex items-center justify-between gap-3 py-2.5 text-sm hover:text-brand-700">
                                <span class="min-w-0">
                                    <span class="block truncate font-medium text-gray-900">{{ $item->name }}</span>
                                    <span class="block truncate text-xs text-gray-500"><span dir="ltr">{{ $item->reference() }}</span> · {{ $item->kindLabel() }}</span>
                                </span>
                                <span class="shrink-0 text-end">
                                    <span class="block font-semibold tabular-nums text-gray-900">{{ \App\Billing\Money::amount((float) ($item->paid_amount ?? $item->payment_amount), $currency) }}</span>
                                    <span class="mt-0.5 inline-block rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $paymentTone[$item->payment_status] ?? 'bg-gray-100 text-gray-700' }}">{{ __('requests.payment.statuses.'.$item->payment_status) }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($latestMembers->isNotEmpty())
            <section class="admin-panel" aria-labelledby="latest-members-title">
                <header class="admin-panel__head">
                    <h2 id="latest-members-title" class="admin-panel__title"><span class="admin-panel__icon" aria-hidden="true">@svg('lucide-users', 'h-4 w-4')</span>{{ __('admin.dashboard.latest_members') }}</h2>
                    <a href="{{ route('admin.members.index') }}" class="admin-panel__link">{{ __('admin.dashboard.see_all') }}</a>
                </header>
                <ul class="mt-3 divide-y divide-gray-100">
                    @foreach ($latestMembers as $member)
                        <li>
                            <a href="{{ route('admin.members.show', $member) }}" class="flex items-center justify-between gap-3 py-2.5 text-sm hover:text-brand-700">
                                <span class="flex min-w-0 items-center gap-3">
                                    <x-avatar :user="$member" size="h-8 w-8" text="text-xs" />
                                    <span class="min-w-0"><span class="block truncate font-medium text-gray-900">{{ $member->name }}</span><span class="block truncate text-xs text-gray-500" dir="ltr">{{ $member->email }}</span></span>
                                </span>
                                <span class="shrink-0 text-xs text-gray-500">{{ $member->created_at->locale(app()->getLocale())->diffForHumans() }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($audit->isNotEmpty())
            <section class="admin-panel" aria-labelledby="audit-title">
                <header class="admin-panel__head">
                    <h2 id="audit-title" class="admin-panel__title"><span class="admin-panel__icon" aria-hidden="true">@svg('lucide-history', 'h-4 w-4')</span>{{ __('admin.dashboard.recent_audit') }}</h2>
                    <a href="{{ route('admin.audit.index') }}" class="admin-panel__link">{{ __('admin.dashboard.see_all') }}</a>
                </header>
                <ul class="mt-3 divide-y divide-gray-100 text-sm">
                    @foreach ($audit as $entry)
                        <li class="flex items-start justify-between gap-3 py-2.5">
                            <span class="min-w-0">
                                @if (Lang::has('admin.audit.actions.'.$entry->action))
                                    <span class="block truncate font-medium text-gray-900">{{ __('admin.audit.actions.'.$entry->action) }}</span>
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

        {{-- Your own sign-in security: a reminder until two-step sign-in is on. --}}
        <section class="admin-panel" aria-labelledby="security-title">
            <header class="admin-panel__head">
                <h2 id="security-title" class="admin-panel__title"><span class="admin-panel__icon" aria-hidden="true">@svg('lucide-shield-check', 'h-4 w-4')</span>{{ __('admin.mfa.security_title') }}</h2>
            </header>
            @if (auth()->user()->hasTwoFactorEnabled())
                <p class="mt-3 flex items-center gap-2 text-sm text-emerald-800">@svg('lucide-circle-check', 'h-4 w-4 shrink-0', ['aria-hidden' => 'true']) {{ __('admin.mfa.security_enabled') }}</p>
                @if (app(\App\Services\Security\TwoFactorService::class)->recoveryCodesEnabled())
                    <form method="POST" action="{{ route('admin.mfa.recovery-codes.regenerate') }}" class="mt-4"
                          x-data @submit="if (! confirm(@js(__('admin.mfa.regenerate_confirm')))) $event.preventDefault()">
                        @csrf
                        <x-secondary-button type="submit">{{ __('admin.mfa.regenerate') }}</x-secondary-button>
                    </form>
                @endif
            @else
                <p class="mt-3 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('admin.mfa.security_off') }}</p>
                <a href="{{ route('two-factor.setup') }}" class="mt-4 inline-flex items-center gap-2 rounded-full bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">@svg('lucide-shield-check', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('auth.two_factor.turn_on') }}</a>
            @endif
        </section>
    </div>
</x-layouts.admin>
