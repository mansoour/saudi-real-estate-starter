{{--
    The checkout, open to visitors (BillingController::checkout): steps and a secure badge on
    top; on the start side the payment details (period, how to pay, mobile, terms); on the end
    side the order summary (the plan and what it includes, a promo code, the totals) with the
    button. Visitors fill everything, then create an account or sign in; their choices are kept
    and they come back here to pay.
--}}
@php
    $currency = $plan->currency;
    $money = fn (?float $amount) => $amount === null ? '' : \App\Billing\PlanPresenter::amount($amount, $currency);
    $prices = collect($periods)->map($money)->all();
    $subtotals = collect($before)->map($money)->all();
    $savings = collect($periods)->mapWithKeys(function ($amount, $option) use ($before, $monthly) {
        $full = $monthly ? $monthly * \App\Models\Plan::PERIODS[$option] : null;
        $sale = $before[$option] ?? null;

        return [$option => $full && $sale && $option !== 'month' ? (int) round((1 - $sale / $full) * 100) : 0];
    })->all();
    $promoOff = collect($periods)->mapWithKeys(fn ($amount, $option) => [$option => $promo ? $money(max(0, ($before[$option] ?? 0) - $amount)) : null])->all();
    $perMonth = collect($periods)->mapWithKeys(fn ($amount, $option) => [$option => $option === 'month' ? null : $money(round($amount / \App\Models\Plan::PERIODS[$option], 2))])->all();
    $guest = auth()->guest();
    $openMethods = collect($methods)->where('available', true)->pluck('code');
    $defaultMethod = $method && $openMethods->contains($method) ? $method : $openMethods->first();
    $defaultAccount = $account ?? ($defaultMethod ? $accounts->get(\App\Billing\Payments\PaymentMethods::accountKind($defaultMethod) ?? '')?->first()?->id : null);
    $transferCodes = collect($methods)->where('kind', 'transfer')->pluck('code')->all();
    $planIcon = match ($plan->code) { 'team' => 'crown', 'pro' => 'sparkles', default => 'sprout' };
    $features = collect($card['features'] ?? [])->take(5);
    $footer = app(\App\Branding\Footer::class);
    $paymentLogos = collect($footer->all()['assets'] ?? [])->filter(fn ($asset) => ($asset['enabled'] ?? false) && ($asset['kind'] ?? null) === 'payment');
    $link = fn (string $route, string $label) => '<a href="'.e(route($route)).'" target="_blank" rel="noopener" class="font-medium text-brand-700 underline">'.e($label).'</a>';
@endphp
<x-layouts.public :title="__('billing.checkout.title', ['plan' => $plan->localized('name')])">
    @push('head')<meta name="robots" content="noindex, follow">@endpush
    @php
        app(\App\Support\PageMeta::class)->describe($plan->localized('description') ?: __('billing.checkout.meta_description', ['plan' => $plan->localized('name')]));
    @endphp

    {{-- Changes made here are noted for Admin → Billing → Abandoned checkouts (resources/js/checkout-tracker.ts). --}}
    <section class="bg-cream/60 py-8 sm:py-12" data-test="checkout-page" @if ($attempt ?? null) data-checkout-attempt="{{ $attempt }}" data-checkout-activity="{{ route('billing.checkout.activity') }}" @endif>
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            {{-- Back, where they are in the purchase, and that it is secure. On phones the back link and the secure badge share the first row (badge at the end), the steps the row under them. --}}
            <div class="flex flex-wrap items-center justify-between gap-4">
                <a href="{{ route('pricing') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-gray-700 hover:text-gray-900">
                    @svg('lucide-chevron-left', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true']) {{ __('billing.checkout.back') }}
                </a>
                <ol class="order-last flex w-full items-center gap-2 text-sm font-medium sm:order-none sm:w-auto" aria-label="{{ __('billing.checkout.steps.label') }}">
                    <li class="flex items-center gap-2 text-brand-800"><span class="flex h-6 w-6 items-center justify-center rounded-full bg-brand-800 text-white">@svg('lucide-check', 'h-3.5 w-3.5', ['aria-hidden' => 'true'])</span>{{ __('billing.checkout.steps.plan') }}</li>
                    <li class="h-px w-6 bg-brand-200 sm:w-10" aria-hidden="true"></li>
                    <li class="flex items-center gap-2 text-brand-800" aria-current="step"><span class="flex h-6 w-6 items-center justify-center rounded-full bg-accent text-xs font-bold text-on-accent">2</span>{{ __('billing.checkout.steps.payment') }}</li>
                    <li class="h-px w-6 bg-gray-200 sm:w-10" aria-hidden="true"></li>
                    <li class="flex items-center gap-2 text-gray-500"><span class="flex h-6 w-6 items-center justify-center rounded-full border border-gray-300 text-xs">3</span>{{ __('billing.checkout.steps.done') }}</li>
                </ol>
                <span class="inline-flex items-center gap-1.5 text-sm font-semibold text-gray-800">@svg('lucide-shield-check', 'h-5 w-5 text-green-600', ['aria-hidden' => 'true']) {{ __('billing.checkout.secure_badge') }}</span>
            </div>

            @if (session('billing-error'))
                <p role="alert" class="mt-6 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800" data-test="billing-error">{{ __('billing.errors.'.session('billing-error')) }}</p>
            @endif

            @unless ($available)
                <div class="mt-6 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900" data-test="checkout-unavailable">
                    <p>{{ __('billing.checkout.unavailable') }}</p>
                    <a href="{{ route('contact') }}" class="mt-2 inline-block font-semibold underline">{{ __('billing.checkout.contact') }}</a>
                </div>
            @else
                <div class="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_400px]"
                     x-data="{ period: @js(old('period', $period)), method: @js(old('method', $defaultMethod)), account: @js((string) old('account', $defaultAccount)), transfers: @js($transferCodes), prices: @js($prices), subtotals: @js($subtotals), promoOff: @js($promoOff), perMonth: @js($perMonth) }">

                    {{-- Payment details --}}
                    <form id="checkout-form" method="POST" action="{{ $guest ? route('billing.checkout.continue', $plan) : route('billing.pay', $plan) }}"
                          class="space-y-7 rounded-3xl border border-gray-100 bg-white p-5 shadow-sm sm:p-8" data-test="checkout-form">
                        @csrf
                        @if ($promo)<input type="hidden" name="promo" value="{{ $promo->code }}">@endif
                        <div>
                            <h1 class="font-display text-2xl font-bold text-gray-900">{{ __('billing.checkout.details_title') }}</h1>
                            <p class="mt-1 text-sm text-gray-600">{{ __('billing.checkout.details_intro') }}</p>
                        </div>

                        <fieldset>
                            <legend class="text-sm font-semibold text-gray-900">{{ __('billing.checkout.period') }}</legend>
                            <div class="mt-3 grid gap-3 sm:grid-cols-3">
                                @foreach ($periods as $option => $amount)
                                    <label class="relative flex cursor-pointer flex-col rounded-2xl border-2 p-4 transition" :class="period === @js($option) ? 'border-brand-700 bg-brand-50' : 'border-gray-200 hover:border-gray-300'" data-test="period-{{ $option }}">
                                        <input type="radio" name="period" value="{{ $option }}" x-model="period" class="sr-only">
                                        @if ($savings[$option] > 0)
                                            <span class="absolute -top-2.5 end-3 rounded-full bg-accent px-2 py-0.5 text-[11px] font-bold text-on-accent">{{ __('public.pricing.save', ['percent' => $savings[$option]]) }}</span>
                                        @endif
                                        <span class="text-sm font-semibold text-gray-900">{{ __('billing.periods.'.$option) }}</span>
                                        <span class="mt-1 font-display text-xl font-bold text-gray-900">{{ $prices[$option] }}</span>
                                        @if ($perMonth[$option])
                                            <span class="mt-0.5 text-xs text-gray-500">{{ __('public.pricing.per_month_equivalent', ['price' => $perMonth[$option]]) }}</span>
                                        @endif
                                    </label>
                                @endforeach
                            </div>
                            <x-input-error :messages="$errors->get('period')" class="mt-1" />
                        </fieldset>

                        {{-- A member with a paid plan running gets one short note about it (below) instead. --}}
                        @php
                            $changing = $change && $change['mode'] !== 'new' && ! $blocker;
                        @endphp
                        {{-- One payment for one period: no subscription and nothing taken automatically later. --}}
                        <div @class(['flex gap-3 rounded-2xl bg-brand-50 p-4 text-sm text-brand-900', 'hidden' => $changing]) data-test="one-time-note">
                            @svg('lucide-calendar-check', 'mt-0.5 h-5 w-5 shrink-0', ['aria-hidden' => 'true'])
                            <p>
                                <span class="font-semibold">{{ __('billing.checkout.one_time_title') }}</span>
                                <span x-text="@js(collect(array_keys(\App\Models\Plan::PERIODS))->mapWithKeys(fn ($p) => [$p => __('billing.checkout.one_time.'.$p)])->all())[period]">{{ __('billing.checkout.one_time.'.$period) }}</span>
                            </p>
                        </div>

                        {{-- A member with a paid plan running: what happens to it, in one note. --}}
                        @if ($changing)
                            @php
                                $current = $change['current'];
                                $changeText = match (true) {
                                    $change['mode'] === 'later' => __('billing.checkout.change.later', ['current' => $current->plan->localized('name'), 'plan' => $plan->localized('name'), 'date' => $current->ends_at->timezone(config('saas.business_timezone'))->format('Y-m-d')]),
                                    $current->plan_id === $plan->id => trans_choice('billing.checkout.change.renew_now', $change['days_left'], ['days' => $change['days_left']]),
                                    default => trans_choice('billing.checkout.change.upgrade', $change['days_left'], ['current' => $current->plan->localized('name'), 'plan' => $plan->localized('name'), 'days' => $change['days_left']]),
                                };
                            @endphp
                            <div class="flex gap-3 rounded-2xl border border-brand-300 bg-brand-100/50 p-4 text-sm text-gray-800" data-test="plan-change-note">
                                @svg($change['mode'] === 'later' ? 'lucide-calendar-plus' : 'lucide-circle-arrow-up', 'mt-0.5 h-5 w-5 shrink-0 text-brand-700', ['aria-hidden' => 'true'])
                                <div>
                                    <p class="font-semibold text-gray-900">{{ __('billing.checkout.change.title_'.($change['mode'] === 'later' ? 'later' : ($current->plan_id === $plan->id ? 'renew' : 'upgrade'))) }}</p>
                                    <p class="mt-0.5">{{ $changeText }} {{ __('billing.checkout.change.no_auto') }}</p>
                                    {{-- Only more uses needed: extra uses keep the plan as it is. --}}
                                    @if ($change['mode'] === 'now' && $buysExtra)
                                        <p class="mt-2 text-gray-700" data-test="packs-instead-note">
                                            {{ __('billing.checkout.change.packs_instead') }}
                                            <a href="{{ route('packs.index') }}" class="font-semibold text-brand-700 underline">{{ __('billing.checkout.change.packs_link') }}</a>
                                        </p>
                                    @endif
                                </div>
                            </div>
                        @endif

                        @include('billing._pay-methods', ['confirmNote' => $changing ? null : __('billing.checkout.starts_on_confirmation')])

                        <div class="grid gap-5 sm:grid-cols-2">
                            <div>
                                <x-input-label for="mobile" :value="__('billing.checkout.mobile')" />
                                <x-text-input id="mobile" name="mobile" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" maxlength="20" :required="! $guest"
                                              :value="old('mobile', $mobile)" placeholder="05XXXXXXXX" class="mt-1 block w-full" />
                                <p class="mt-1 text-xs text-gray-500">{{ __('billing.checkout.mobile_hint') }}</p>
                                <x-input-error :messages="$errors->get('mobile')" class="mt-1" />
                            </div>
                        </div>

                        @unless ($guest)
                            <div>
                                <label class="flex items-start gap-2 text-sm text-gray-700">
                                    <input type="checkbox" name="accept" value="1" required class="mt-0.5 rounded border-gray-300" @checked(old('accept'))>
                                    <span>{!! str_replace([':terms', ':refunds'], [$link('terms', __('billing.checkout.terms')), $link('refunds', __('billing.checkout.refunds'))], e(__('billing.checkout.accept'))) !!}</span>
                                </label>
                                <x-input-error :messages="$errors->get('accept')" class="mt-1" />
                            </div>
                        @else
                            {{-- Paying needs an account: what happens next. --}}
                            <div class="flex gap-3 rounded-2xl border border-gray-200 p-4 text-sm text-gray-700" data-test="guest-note">
                                @svg('lucide-user-round-check', 'mt-0.5 h-5 w-5 shrink-0 text-brand-700', ['aria-hidden' => 'true'])
                                <p><span class="font-semibold text-gray-900">{{ __('billing.checkout.guest_title') }}</span> {{ __('billing.checkout.guest_text') }}</p>
                            </div>
                        @endunless
                    </form>

                    {{-- Order summary --}}
                    <aside class="space-y-5 rounded-3xl border border-gray-100 bg-white p-5 shadow-sm sm:p-7 lg:sticky lg:top-24" aria-labelledby="order-summary" data-test="order-summary">
                        <div>
                            <h2 id="order-summary" class="font-display text-xl font-bold text-gray-900">{{ __('billing.checkout.summary_title') }}</h2>
                            <p class="mt-1 text-sm text-gray-600">{{ __('billing.checkout.summary_intro') }}</p>
                        </div>

                        <div class="flex items-start gap-4">
                            <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-800 to-brand-600 text-accent">@svg('lucide-'.$planIcon, 'h-7 w-7', ['aria-hidden' => 'true'])</span>
                            <div class="min-w-0">
                                <p class="font-display text-lg font-bold text-gray-900">{{ $plan->localized('name') }}</p>
                                <p class="text-sm text-gray-600" x-text="@js(collect($periods)->keys()->mapWithKeys(fn ($p) => [$p => __('billing.periods.'.$p)])->all())[period]">{{ __('billing.periods.'.$period) }}</p>
                            </div>
                        </div>

                        @if ($features->isNotEmpty())
                            <ul class="space-y-2" data-test="summary-features">
                                @foreach ($features as $feature)
                                    @include('public._plan-feature', ['unlimited' => $card['unlimited'] ?? []])
                                @endforeach
                            </ul>
                        @endif

                        {{-- A promo code: checked here (the page reloads with the new price). --}}
                        <form method="GET" action="{{ route('billing.checkout', $plan) }}" class="border-t border-gray-100 pt-5" data-test="promo-form">
                            <input type="hidden" name="period" :value="period" value="{{ $period }}">
                            <label for="promo" class="text-sm font-semibold text-gray-900">{{ __('billing.promo.label') }}</label>
                            <div class="mt-2 flex gap-2">
                                <div class="relative grow">
                                    <span class="pointer-events-none absolute inset-y-0 start-3 flex items-center text-gray-400">@svg('lucide-ticket-percent', 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                                    <x-text-input id="promo" name="promo" :value="$promo?->code ?? $promoTyped" dir="ltr" maxlength="40" autocomplete="off" class="block w-full ps-9 font-mono uppercase" />
                                </div>
                                <button type="submit" class="rounded-xl border border-gray-300 bg-white px-4 text-sm font-semibold text-gray-800 hover:bg-gray-50">{{ __('billing.promo.apply') }}</button>
                            </div>
                            @if ($promo)
                                <p class="mt-2 flex items-center gap-1.5 text-sm font-medium text-green-700" data-test="promo-applied">@svg('lucide-circle-check', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('billing.promo.applied', ['code' => $promo->code, 'percent' => $promo->discount_percent]) }}</p>
                            @elseif ($promoProblem)
                                <p class="mt-2 text-sm text-red-700" role="alert" data-test="promo-problem">{{ __('billing.promo.problems.'.$promoProblem) }}</p>
                            @endif
                        </form>

                        <dl class="space-y-2 border-t border-gray-100 pt-5 text-sm">
                            <div class="flex justify-between"><dt class="text-gray-600">{{ __('billing.checkout.subtotal') }}</dt><dd class="font-medium text-gray-900" x-text="subtotals[period]">{{ $subtotals[$period] }}</dd></div>
                            @if ($promo)
                                <div class="flex justify-between text-green-700"><dt>{{ __('billing.checkout.promo_discount') }}</dt><dd class="font-medium">−<span x-text="promoOff[period]">{{ $promoOff[$period] }}</span></dd></div>
                            @endif
                            @if ($discount = $plan->activeDiscount())
                                <p class="text-xs text-rose-700">{{ __('public.pricing.discount', ['percent' => $discount['percent']]) }}</p>
                            @endif
                            <div class="flex items-baseline justify-between border-t border-gray-100 pt-3">
                                <dt class="font-display text-lg font-bold text-gray-900">{{ __('billing.checkout.total') }}</dt>
                                <dd class="font-display text-2xl font-bold text-gray-900" x-text="prices[period]" data-test="checkout-total">{{ $prices[$period] }}</dd>
                            </div>
                        </dl>

                        @if ($guest)
                            <div class="space-y-2">
                                <button type="submit" form="checkout-form" name="next" value="register" class="app-btn w-full justify-center" data-test="guest-register">
                                    @svg('lucide-user-plus', 'h-4 w-4 me-2', ['aria-hidden' => 'true']) {{ __('billing.checkout.guest_register') }}
                                </button>
                                <button type="submit" form="checkout-form" name="next" value="login" formnovalidate class="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-sm font-semibold text-gray-800 hover:bg-gray-50" data-test="guest-login">
                                    {{ __('billing.checkout.guest_login') }}
                                </button>
                            </div>
                        @elseif ($blocker)
                            <div class="space-y-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" role="alert" data-test="checkout-blocked">
                                <p class="font-semibold">{{ __('billing.checkout.blocked.'.$blocker['reason'].'_title') }}</p>
                                <p>{{ __('billing.checkout.blocked.'.$blocker['reason'], ['plan' => ($blocker['subscription'] ?? null)?->plan?->localized('name') ?? '', 'date' => isset($blocker['subscription']) ? $blocker['subscription']->starts_at->timezone(config('saas.business_timezone'))->format('Y-m-d') : '']) }}</p>
                                <a href="{{ isset($blocker['payment']) ? route('billing.payment', $blocker['payment']) : route('billing.index') }}" class="inline-flex font-semibold underline">{{ __('billing.checkout.blocked.'.$blocker['reason'].'_action') }}</a>
                            </div>
                        @else
                            <button type="submit" form="checkout-form" class="app-btn w-full justify-center" data-test="checkout-submit">
                                @svg('lucide-lock', 'h-4 w-4 me-2', ['aria-hidden' => 'true'])
                                <span x-text="transfers.includes(method) ? @js(__('billing.checkout.continue_transfer')) : @js(__('billing.checkout.pay_amount', ['amount' => '__AMOUNT__'])).replace('__AMOUNT__', prices[period])">{{ in_array($defaultMethod, $transferCodes, true) ? __('billing.checkout.continue_transfer') : __('billing.checkout.pay_amount', ['amount' => $prices[$period]]) }}</span>
                            </button>
                            <p class="text-center text-xs text-gray-500" x-show="! transfers.includes(method)" x-cloak>{{ __('billing.checkout.secure') }}</p>
                            <p class="text-center text-xs text-gray-500" x-show="transfers.includes(method)">{{ __('billing.checkout.transfer_next', ['hours' => $reviewHours]) }}</p>
                        @endif

                        @if ($paymentLogos->isNotEmpty())
                            <div class="flex flex-wrap items-center justify-center gap-2 border-t border-gray-100 pt-4" aria-hidden="true">
                                @foreach ($paymentLogos as $asset)
                                    <img src="{{ $footer->assetUrl($asset['file']) }}" alt="{{ $asset['label'] }}" width="120" height="48" class="h-5 w-10 object-contain opacity-80">
                                @endforeach
                            </div>
                        @endif
                    </aside>
                </div>
            @endunless
        </div>
    </section>
</x-layouts.public>
