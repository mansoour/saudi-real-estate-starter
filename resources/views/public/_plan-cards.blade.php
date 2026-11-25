{{--
    Plan cards with a billing period toggle: monthly, 6 months, annually, as the plans offer them (Pricing and the homepage). Each card: name and
    "Most popular" chip, the price for the chosen period, a short description, one button,
    then its features: the first plan lists what it includes, each later plan only what it
    adds ("Everything in <plan> plus:"). The first few show; the rest fold under "Show all".
    Expects $plans (public plans, in display order); $foldFeatures (default true) folds all
    but the first few features (the homepage); Pricing passes false to show them all.
--}}
@php
    $cards = \App\Billing\PlanPresenter::cards($plans);
    $offersByPlan = collect($cards)->mapWithKeys(fn ($card) => [$card['plan']->id => \App\Billing\PlanPresenter::offers($card['plan'])]);
    $periods = \App\Billing\PlanPresenter::periods($plans);
    $hasToggle = count($periods) > 1;
    $periodLabels = ['month' => __('public.pricing.monthly'), 'half_year' => __('public.pricing.half_yearly'), 'year' => __('public.pricing.annually')];
    $shown = ($foldFeatures ?? true) ? 5 : PHP_INT_MAX;
    // Online (the payment provider in use) or by bank transfer or wallet: either way the plan can be bought here.
    $onlineCheckout = app(\App\Billing\Payments\PaymentMethods::class)->anyAvailable();
@endphp

<div x-data="{ period: @js($periods[0] ?? 'month') }" data-test="plan-cards">
    @if ($hasToggle)
        <div class="plan-toggle" role="group" aria-label="{{ __('public.pricing.billing') }}" data-test="plan-toggle">
            @foreach ($periods as $period)
                <button type="button" class="plan-toggle-option" :aria-pressed="(period === @js($period)).toString()" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" @click="period = @js($period)" data-test="plan-toggle-{{ $period }}">
                    {{ $periodLabels[$period] }}
                    @if ($period !== 'month' && ($saving = \App\Billing\PlanPresenter::bestSaving($plans, $period)))
                        <span class="plan-toggle-save">{{ __('public.pricing.save', ['percent' => $saving]) }}</span>
                    @endif
                </button>
            @endforeach
        </div>
    @endif

    <div @class(['mt-8 grid items-stretch gap-5 md:grid-cols-2', 'lg:grid-cols-3' => $plans->count() === 3, 'xl:grid-cols-4' => $plans->count() >= 4])>
        @foreach ($cards as $card)
            @php
                $plan = $card['plan'];
                $offers = $offersByPlan[$plan->id];
                $discount = $plan->activeDiscount();
            @endphp
            <article @class(['plan-card', 'plan-card--featured' => $plan->is_featured]) data-test="plan-{{ $plan->code }}">
                <div class="plan-card-top">
                    <div class="flex items-start justify-between gap-3">
                        <h3 class="font-display text-xl font-bold text-gray-900">{{ $plan->localized('name') }}</h3>
                        @if ($plan->is_featured)
                            <span class="plan-chip" data-test="plan-popular">{{ __('public.pricing.popular') }}</span>
                        @endif
                    </div>

                    {{-- Price for the chosen period: monthly shows first; annual swaps in with the toggle. --}}
                    <div class="plan-price-area">
                        @if ($plan->is_free || $offers === [])
                            <p class="plan-amount">{{ \App\Billing\PlanPresenter::price($plan) }}</p>
                        @else
                            @foreach ($offers as $period => $offer)
                                <div @if ($hasToggle) x-show="period === '{{ $period }}'" @if ($period !== 'month') x-cloak @endif @endif data-test="plan-price-{{ $period }}">
                                    <p class="flex flex-wrap items-baseline gap-x-2">
                                        <span class="plan-amount">{{ $offer['amount'] }}</span>
                                        <span class="text-sm text-gray-600">/ {{ $offer['period'] }}</span>
                                        @if ($offer['original'])
                                            <del class="text-sm text-gray-400">{{ $offer['original'] }}</del>
                                        @endif
                                    </p>
                                    @if ($offer['per_month'] || $offer['saving'])
                                        <p class="mt-1 flex flex-wrap items-center gap-2 text-xs text-gray-600">
                                            @if ($offer['per_month'])<span>{{ __('public.pricing.per_month_equivalent', ['price' => $offer['per_month']]) }}</span>@endif
                                            @if ($offer['saving'] > 0)<span class="font-semibold text-brand-700" data-test="plan-saving">{{ __('public.pricing.save', ['percent' => $offer['saving']]) }}</span>@endif
                                        </p>
                                    @endif
                                </div>
                            @endforeach
                            @if ($discount)
                                <p class="mt-2 text-xs font-semibold text-rose-700" data-test="plan-discount">
                                    {{ ($discount['label'][app()->getLocale()] ?? null) ?: ($discount['label']['en'] ?? null) ?: __('public.pricing.discount', ['percent' => $discount['percent']]) }}
                                    @if ($discount['ends_on']) · {{ __('public.pricing.discount_until', ['date' => \Illuminate\Support\Carbon::parse($discount['ends_on'])->locale(app()->getLocale())->translatedFormat('j F Y')]) }}@endif
                                </p>
                            @endif
                        @endif
                    </div>

                    @if ($plan->localized('description'))
                        <p class="text-sm leading-relaxed text-gray-600">{{ $plan->localized('description') }}</p>
                    @endif

                    @if ($plan->is_free)
                        @auth
                            <a href="{{ route('dashboard') }}" class="plan-button">{{ __('public.home.cta_start') }}</a>
                        @else
                            @if ($registrationOpen ?? true)
                                <a href="{{ route('register') }}" class="plan-button">{{ __('public.pricing.free.cta') }}</a>
                            @endif
                        @endauth
                    @elseif ($plan->on_sale && $onlineCheckout)
                        {{-- Online payment for the period chosen above; guests sign in first. --}}
                        @php($checkoutUrl = route('billing.checkout', $plan))
                        <a href="{{ $checkoutUrl }}" :href="@js($checkoutUrl) + '?period=' + period" class="plan-button" data-test="plan-subscribe">{{ __('public.pricing.subscribe') }}</a>
                    @elseif ($plan->on_sale)
                        {{-- Online payment is off: subscribing goes through the team. --}}
                        <a href="{{ route('contact') }}" class="plan-button" data-test="plan-subscribe">{{ __('public.pricing.subscribe') }}</a>
                    @endif
                    {{-- The plan's free trial, when it offers one and the member has not used theirs. --}}
                    @if (app(\App\Billing\Trials::class)->canStart(auth()->user(), $plan))
                        @auth
                            <form method="POST" action="{{ route('billing.trial', $plan) }}">
                                @csrf
                                <button type="submit" class="w-full text-center text-sm font-semibold text-brand-700 underline underline-offset-4 hover:text-brand-900" data-test="plan-trial">{{ trans_choice('public.pricing.trial', $plan->trial_days, ['days' => $plan->trial_days]) }}</button>
                            </form>
                        @else
                            @if ($registrationOpen ?? true)
                                <a href="{{ route('register') }}" class="block text-center text-sm font-semibold text-brand-700 underline underline-offset-4 hover:text-brand-900" data-test="plan-trial">{{ trans_choice('public.pricing.trial', $plan->trial_days, ['days' => $plan->trial_days]) }}</a>
                            @endif
                        @endauth
                    @endif
                </div>

                <div class="plan-card-features">
                    <p class="plan-features-label">{{ __('public.pricing.features') }}</p>
                    <p class="mt-1 text-sm text-gray-600" data-test="plan-features-heading">
                        {{ $card['base'] ? __('public.pricing.everything_in', ['plan' => $card['base']->localized('name')]) : __('public.pricing.includes') }}
                    </p>
                    <ul class="mt-4 space-y-3">
                        @foreach ($card['features']->take($shown) as $feature)
                            @include('public._plan-feature', ['unlimited' => $card['unlimited']])
                        @endforeach
                    </ul>
                    @if ($card['features']->count() > $shown)
                        <details class="mt-3" data-animate>
                            <summary class="cursor-pointer text-sm font-medium text-brand-700 underline underline-offset-4">{{ __('public.pricing.show_all', ['count' => $card['features']->count()]) }}</summary>
                            <div><ul class="space-y-3 pt-3">
                                @foreach ($card['features']->skip($shown) as $feature)
                                    @include('public._plan-feature', ['unlimited' => $card['unlimited']])
                                @endforeach
                            </ul></div>
                        </details>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
</div>
