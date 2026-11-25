<x-app-layout>
    <x-slot name="title">{{ __('billing.usage.title') }}</x-slot>

    <x-slot name="header">
        <x-account.header icon="gauge" :title="__('billing.usage.title')" :intro="__('billing.usage.intro')" />
    </x-slot>

    @php($number = fn (int $value) => number_format($value))
    <x-account.page>
            <x-account.plan-card :plan="$plan" :subscription="$subscription" data-test="usage-plan">
                <x-slot name="actions">
                    <a href="{{ route('pricing') }}" class="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2 text-sm font-semibold text-brand-900 shadow-sm transition hover:bg-brand-100/50">
                        @svg('lucide-sparkles', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('billing.usage.upgrade') }}
                    </a>
                </x-slot>
            </x-account.plan-card>

            @include('billing._trial', ['trial' => $trial])

            <ul class="grid gap-4 md:grid-cols-2" data-test="usage-rows">
                @foreach ($rows as $row)
                    @php($full = $row['limit'] !== null && $row['used'] >= $row['limit'])
                    <li class="rounded-3xl border border-gray-200/80 bg-white p-5 shadow-sm" data-test="usage-{{ $row['code'] }}">
                        @php($icon = ['tasks' => 'list-checks', 'ai_writing' => 'pen-line', 'ai_review' => 'file-check', 'chat_assistant' => 'messages-square'][$row['code']] ?? 'sparkles')
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="flex min-w-0 items-start gap-3">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700 ring-1 ring-brand-100">@svg('lucide-'.$icon, 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                                <div class="min-w-0">
                                <p class="font-semibold text-gray-900">{{ $row['name'] }}</p>
                                <p class="mt-0.5 text-xs text-gray-500">{{ Lang::has('billing.usage.feature_meters.'.$row['code']) ? __('billing.usage.feature_meters.'.$row['code']) : __('billing.usage.meters.'.$row['meter'], ['start' => $cycle['start']->translatedFormat('j F'), 'date' => $cycle['end']->translatedFormat('j F')]) }}</p>
                                </div>
                            </div>
                            @if (! $row['included'])
                                <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-600">{{ __('billing.usage.not_included') }}</span>
                            @elseif ($row['limit'] === null)
                                <span class="rounded-full bg-brand-100 px-2.5 py-1 text-xs font-semibold text-brand-800">{{ __('billing.usage.unlimited', ['used' => $number($row['used'])]) }}</span>
                            @else
                                <span @class(['rounded-full px-2.5 py-1 text-xs font-semibold tabular-nums', 'bg-red-100 text-red-800' => $full, 'bg-brand-50 text-brand-800' => ! $full])>
                                    {{ __('billing.usage.of', ['used' => $number($row['used']), 'limit' => $number($row['limit'])]) }}
                                </span>
                            @endif
                        </div>
                        @if ($row['percent'] !== null)
                            <div class="mt-3 h-2.5 overflow-hidden rounded-full bg-gray-100" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $row['percent'] }}" aria-label="{{ $row['name'] }}">
                                <div @class(['h-full rounded-full', 'bg-red-500' => $full, 'bg-amber-500' => ! $full && $row['percent'] >= 80, 'bg-brand-600' => $row['percent'] < 80]) style="width: {{ $row['percent'] }}%"></div>
                            </div>
                            @if ($full)
                                <p class="mt-2 text-xs text-red-700">{{ __('billing.usage.full') }}</p>
                            @endif
                        @endif
                        @if ($row['extra'] > 0 || ($row['resets_on'] && $row['meter'] !== 'monthly'))
                            <p class="mt-2 text-xs text-gray-500" data-test="usage-period-{{ $row['code'] }}">
                                @if ($row['resets_on'] && $row['meter'] !== 'monthly'){{ __('billing.usage.resets_on', ['date' => $row['resets_on']]) }}@endif
                                @if ($row['extra'] > 0) {{ trans_choice($row['meter'] === 'count' ? 'billing.usage.extra_places' : 'billing.usage.extra', $row['extra'], ['count' => $number($row['extra']), 'date' => $row['extra_until'] ?? '—']) }}@endif
                            </p>
                        @endif
                        {{-- More uses of this feature, on the Extra uses page. --}}
                        @if ($buysExtra && $row['included'] && $row['limit'] !== null)
                            <a href="{{ route('packs.index') }}#{{ $row['code'] }}" class="mt-3 inline-flex items-center gap-1.5 rounded-xl bg-brand-50 px-3 py-1.5 text-xs font-semibold text-brand-800 ring-1 ring-brand-100 hover:bg-brand-100" data-test="usage-buy-{{ $row['code'] }}">
                                @svg('lucide-package-plus', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('billing.usage.buy_more') }}
                            </a>
                        @endif
                    </li>
                @endforeach
            </ul>

            {{-- Run out? Extra uses for this period, or a new period now with a full allowance. --}}
            {{-- Not on a plan where everything is unlimited: nothing runs out there. --}}
            @unless ($unlimited)
            <x-account.card icon="zap" id="packs" :title="__('billing.more.title')" data-test="usage-more">
                <p class="text-sm text-gray-600">{{ __('billing.more.intro') }}</p>
                <div class="mt-4 grid gap-3 sm:grid-cols-3">
                    @if ($buysExtra)
                        <a href="{{ route('packs.index') }}" class="rounded-2xl border border-gray-200 p-4 transition hover:border-brand-300 hover:bg-brand-50" data-test="usage-more-packs">
                            <span class="flex items-center gap-2 font-semibold text-gray-900">@svg('lucide-package-plus', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']){{ __('billing.more.packs') }}</span>
                            <span class="mt-1 block text-xs text-gray-600">{{ __('billing.more.packs_hint') }}</span>
                        </a>
                    @endif
                    @if ($subscription && $subscription->billing_period && $subscription->plan->is_public && ! $subscription->plan->is_free)
                        <a href="{{ route('billing.checkout', [$subscription->plan, 'period' => $subscription->billing_period]) }}" class="rounded-2xl border border-gray-200 p-4 transition hover:border-brand-300 hover:bg-brand-50" data-test="usage-renew">
                            <span class="flex items-center gap-2 font-semibold text-gray-900">@svg('lucide-refresh-ccw', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']){{ __('billing.more.renew') }}</span>
                            <span class="mt-1 block text-xs text-gray-600">{{ __('billing.more.renew_hint') }}</span>
                        </a>
                    @endif
                    <a href="{{ route('pricing') }}" class="rounded-2xl border border-gray-200 p-4 transition hover:border-brand-300 hover:bg-brand-50" data-test="usage-upgrade">
                        <span class="flex items-center gap-2 font-semibold text-gray-900">@svg('lucide-circle-arrow-up', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']){{ __('billing.more.upgrade') }}</span>
                        <span class="mt-1 block text-xs text-gray-600">{{ __('billing.more.upgrade_hint') }}</span>
                    </a>
                </div>
            </x-account.card>
            @endunless
    </x-account.page>
</x-app-layout>
