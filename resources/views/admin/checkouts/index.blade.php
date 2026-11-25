<x-layouts.admin :title="__('admin.checkouts.title')">
    <x-admin.section-tabs section="billing" />
    @php
        $tz = config('saas.business_timezone');
        $rate = fn (int $part, int $whole) => $whole > 0 ? round($part / $whole * 100).'%' : '—';
        // A recorded value in words: a period, a payment method, a bank or wallet, a phone or terms state.
        $label = fn (string $type, ?string $value) => match (true) {
            $value === null || $value === '' => '—',
            $type === 'period' => __('billing.periods.'.$value),
            $type === 'method' => __('billing.pay_methods.'.$value),
            $type === 'account' => $accounts->get((int) $value)?->name() ?? '#'.$value,
            in_array($type, ['mobile', 'accept', 'submit'], true) => __('admin.checkouts.values.'.$type.'.'.$value),
            default => $value,
        };
    @endphp

    <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.checkouts.intro') }}</p>

    @if (session('status') === 'settings-saved' || session('status') === 'settings-unchanged')
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.settings.saved') }}</p>
    @endif

    {{-- From opening checkout to paying, in the period chosen. --}}
    <x-admin.stats class="mt-4" data-test="checkouts-funnel" :items="[
        ['label' => __('admin.checkouts.funnel.opened'), 'value' => $funnel['opened'], 'icon' => 'shopping-cart', 'tone' => 'brand'],
        ['label' => __('admin.checkouts.funnel.went_on', ['rate' => $rate($funnel['went_on'], $funnel['opened'])]), 'value' => $funnel['went_on'], 'icon' => 'user-check', 'tone' => 'accent'],
        ['label' => __('admin.checkouts.funnel.payment', ['rate' => $rate($funnel['payment'], $funnel['opened'])]), 'value' => $funnel['payment'], 'icon' => 'credit-card', 'tone' => 'brand'],
        ['label' => __('admin.checkouts.funnel.paid', ['rate' => $rate($funnel['paid'], $funnel['opened'])]), 'value' => $funnel['paid'], 'icon' => 'circle-check', 'tone' => 'accent'],
    ]" />
    <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-500">
        <span>{{ __('admin.checkouts.funnel.visitors', ['count' => $funnel['visitors']]) }}</span>
        <span>{{ __('admin.checkouts.funnel.pricing_only', ['count' => $funnel['pricing_only']]) }}</span>
        <span>{{ __('admin.checkouts.funnel.recovered', ['recovered' => $funnel['recovered'], 'reminded' => $funnel['reminded']]) }}</span>
    </p>

    <div class="mt-6 grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <section class="min-w-0">
            <form method="GET" action="{{ route('admin.checkouts.index') }}" class="flex flex-wrap items-end gap-2 text-sm" data-test="checkouts-filters">
                <select name="days" class="rounded-md border-gray-300 text-sm" aria-label="{{ __('admin.checkouts.filters.days') }}">
                    @foreach (\App\Http\Controllers\Admin\CheckoutAttemptController::DAYS as $days)
                        <option value="{{ $days }}" @selected($filters['days'] === $days)>{{ __('admin.checkouts.filters.last_days', ['days' => $days]) }}</option>
                    @endforeach
                </select>
                <select name="who" class="rounded-md border-gray-300 text-sm" aria-label="{{ __('admin.checkouts.filters.who') }}">
                    <option value="">{{ __('admin.checkouts.filters.everyone') }}</option>
                    @foreach (['members', 'visitors'] as $who)
                        <option value="{{ $who }}" @selected($filters['who'] === $who)>{{ __('admin.checkouts.filters.'.$who) }}</option>
                    @endforeach
                </select>
                <select name="outcome" class="rounded-md border-gray-300 text-sm" aria-label="{{ __('admin.checkouts.filters.outcome') }}">
                    <option value="">{{ __('admin.checkouts.filters.any_step') }}</option>
                    @foreach (\App\Http\Controllers\Admin\CheckoutAttemptController::OUTCOMES as $outcome)
                        <option value="{{ $outcome }}" @selected($filters['outcome'] === $outcome)>{{ __('admin.checkouts.outcomes.'.$outcome) }}</option>
                    @endforeach
                </select>
                <input type="search" name="search" value="{{ $filters['search'] }}" placeholder="{{ __('admin.checkouts.filters.search') }}" class="min-w-[12rem] grow rounded-md border-gray-300 text-sm">
                <x-primary-button>{{ __('admin.checkouts.filters.apply') }}</x-primary-button>
            </form>

            @if ($attempts->isEmpty())
                <p class="mt-4 rounded-lg border border-dashed border-gray-300 bg-white p-6 text-sm text-gray-500">{{ __('admin.checkouts.empty') }}</p>
            @else
                <ul class="mt-4 space-y-3">
                    @foreach ($attempts as $attempt)
                        @php
                            $outcome = $attempt->outcome();
                            $mobile = $attempt->mobile ?? $attempt->payment?->customer_mobile;
                        @endphp
                        <li class="rounded-xl border border-gray-200 bg-white p-4 text-sm" data-test="checkout-attempt">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    @if ($attempt->user)
                                        <a href="{{ route('admin.members.show', $attempt->user) }}" class="font-semibold text-gray-900 hover:underline">{{ $attempt->user->name }}</a>
                                        <span class="block text-xs text-gray-500" dir="ltr">{{ $attempt->user->email }}@if ($mobile) · {{ $mobile }}@endif</span>
                                    @else
                                        <span class="font-semibold text-gray-900">{{ __('admin.checkouts.visitor') }}</span>
                                        <span class="block text-xs text-gray-500">
                                            {{ collect([$attempt->visit?->country, $attempt->visit ? __('admin.visits.devices.'.$attempt->visit->device) : null, $attempt->visit ? __('admin.visits.sources.'.$attempt->visit->source) : null])->filter()->implode(' · ') ?: '—' }}
                                            @if ($mobile)<span dir="ltr"> · {{ $mobile }}</span>@endif
                                        </span>
                                    @endif
                                </div>
                                <span @class(['rounded-full px-2.5 py-0.5 text-xs font-semibold', 'bg-red-50 text-red-700' => str_starts_with($outcome, 'payment_'), 'bg-amber-50 text-amber-800' => $outcome === 'payment', 'bg-accent/10 text-brand-800' => $outcome === 'signup', 'bg-gray-100 text-gray-700' => $outcome === 'checkout'])>{{ __('admin.checkouts.outcomes.'.$outcome) }}</span>
                            </div>

                            <dl class="mt-3 grid gap-x-4 gap-y-2 text-xs sm:grid-cols-4">
                                <div><dt class="text-gray-500">{{ __('admin.checkouts.plan') }}</dt><dd class="font-medium text-gray-900">{{ $attempt->plan?->localized('name') ?? '—' }}@if ($attempt->period) · {{ __('billing.periods.'.$attempt->period) }}@endif @if ($amounts[$attempt->id] ?? null)<span class="block text-gray-600">{{ \App\Billing\PlanPresenter::amount($amounts[$attempt->id], $attempt->plan->currency) }}</span>@endif</dd></div>
                                <div><dt class="text-gray-500">{{ __('admin.checkouts.method') }}</dt><dd class="text-gray-900">{{ $label('method', $attempt->method) }}@if ($attempt->paymentAccount)<span class="block text-gray-600">{{ $attempt->paymentAccount->name() }}</span>@endif</dd></div>
                                <div><dt class="text-gray-500">{{ __('admin.checkouts.came_from') }}</dt><dd class="text-gray-900">{{ __('admin.checkouts.entries.'.$attempt->entry) }}@if ($attempt->promo)<span class="block font-mono text-gray-600" dir="ltr">{{ $attempt->promo }}</span>@endif</dd></div>
                                <div><dt class="text-gray-500">{{ __('admin.checkouts.when') }}</dt><dd class="text-gray-900">{{ $attempt->started_at->timezone($tz)->format('Y-m-d H:i') }}<span class="block text-gray-600">{{ __('admin.checkouts.last_seen', ['ago' => $attempt->last_seen_at->diffForHumans()]) }}</span></dd></div>
                            </dl>

                            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-gray-100 pt-3 text-xs">
                                @if ($attempt->payment)
                                    <a href="{{ route('admin.payments.show', $attempt->payment) }}" class="font-medium text-brand-700 hover:underline" dir="ltr">{{ $attempt->payment->reference() }}</a>
                                @endif
                                @if ($attempt->reminders_sent > 0)
                                    <span class="text-gray-600">{{ trans_choice('admin.checkouts.reminded', $attempt->reminders_sent, ['count' => $attempt->reminders_sent, 'ago' => $attempt->last_reminded_at?->diffForHumans()]) }}</span>
                                @endif
                                @if ($attempt->user)
                                    <a href="mailto:{{ $attempt->user->email }}" class="inline-flex items-center gap-1 font-medium text-gray-700 hover:text-brand-700" data-test="checkout-email">@svg('lucide-mail', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('admin.checkouts.email') }}</a>
                                @endif
                                @if ($mobile)
                                    <a href="https://wa.me/{{ ltrim(preg_replace('/\D/', '', $mobile), '0') }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-medium text-gray-700 hover:text-brand-700" data-test="checkout-whatsapp">@svg('lucide-message-circle', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('admin.checkouts.whatsapp') }}</a>
                                @endif

                                {{-- Every change made on the page, in order (the plan and period it opened with are where it started). --}}
                                <details class="w-full" data-test="checkout-events">
                                    <summary class="cursor-pointer font-medium text-gray-700">{{ trans_choice('admin.checkouts.events', count($attempt->events ?? []), ['count' => count($attempt->events ?? [])]) }}</summary>
                                    <ol class="mt-2 space-y-1 border-s-2 border-brand-100 ps-3">
                                        <li class="text-gray-600"><span class="tabular-nums text-gray-400">{{ $attempt->started_at->timezone($tz)->format('H:i') }}</span> · {{ __('admin.checkouts.opened_with', ['plan' => $attempt->plan?->localized('name') ?? '—']) }}</li>
                                        @foreach ($attempt->events ?? [] as $event)
                                            <li class="text-gray-700">
                                                <span class="tabular-nums text-gray-400">{{ \Illuminate\Support\Carbon::parse($event['at'])->timezone($tz)->format('H:i:s') }}</span> ·
                                                {{ __('admin.checkouts.event_types.'.$event['type']) }}:
                                                @if (in_array($event['type'], ['period', 'method', 'account', 'promo'], true) && filled($event['from'] ?? null))
                                                    <span class="text-gray-500">{{ $label($event['type'], $event['from']) }}</span> –
                                                @endif
                                                <span class="font-medium">{{ $label($event['type'], $event['to'] ?? null) }}</span>
                                            </li>
                                        @endforeach
                                    </ol>
                                </details>
                            </div>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-4">{{ $attempts->links() }}</div>
            @endif
        </section>

        @can(\App\Enums\Permission::SettingsManage->value)
            <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-5 rounded-2xl border border-gray-200 bg-white p-5" data-test="checkouts-settings">
                @csrf
                @method('PUT')
                <input type="hidden" name="back" value="checkouts">
                @include('admin.settings._group', ['group' => 'checkouts'])
                <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
            </form>
        @endcan
    </div>
</x-layouts.admin>
