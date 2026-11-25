{{--
    Extra uses (BillingController::packs), laid out like the pricing page: for each feature the
    member's plan limits, what they have used and until when extra uses last, then the packs on
    sale as cards with the price, the price per use and the saving on buying uses one by one.
    Members tick any packs, mixed across features, and pay for them at once: a bar at the
    bottom shows how many are chosen and the total.
--}}
@php
    $tz = config('saas.business_timezone');
    $all = $packs->flatten();
    $prices = $all->mapWithKeys(fn ($pack) => [(string) $pack->id => (float) $pack->price])->all();
    $currency = $all->first()?->currency ?? 'SAR';
@endphp
<x-layouts.public :title="__('billing.packs.page_title')">
    @push('head')<meta name="robots" content="noindex, follow">@endpush

    <section class="public-document-shell mx-auto max-w-6xl px-4 py-12 sm:px-6 lg:px-8" data-test="packs-page">
        <x-public-page-heading :title="__('billing.packs.page_title')" :intro="__('billing.packs.page_intro')" icon="package-plus" illustration="pricing" />

        @if ($usage === [])
            <div class="mt-8 rounded-3xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-600" data-test="packs-empty">
                <p>{{ __($unlimited ? 'billing.packs.unlimited' : 'billing.packs.none') }}</p>
                @unless ($unlimited)
                    <a href="{{ route('pricing') }}" class="mt-3 inline-block font-semibold text-brand-700 underline">{{ __('billing.more.upgrade') }}</a>
                @endunless
            </div>
        @endif

        @if (session('billing-error'))
            <p role="alert" class="mt-6 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800">{{ __('billing.errors.'.session('billing-error')) }}</p>
        @endif

        <form method="GET" action="{{ route('billing.packs.checkout') }}" data-test="packs-form"
              x-data="{ chosen: [], prices: @js($prices), money: new Intl.NumberFormat(@js(app()->getLocale() === 'ar' ? 'ar-SA' : 'en'), { style: 'currency', currency: @js($currency), minimumFractionDigits: 0 }),
                        get total() { return this.chosen.reduce((sum, id) => sum + (this.prices[id] ?? 0), 0) } }">
        @foreach ($usage as $code => $now)
            @php($featurePacks = $packs->get($code, collect()))
            <section id="{{ $code }}" class="mt-10 scroll-mt-24" aria-labelledby="feature-{{ $code }}" data-test="packs-{{ $code }}">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 id="feature-{{ $code }}" class="font-display text-2xl font-bold text-gray-900">{{ __('billing.packs.features.'.$code) }}</h2>
                        <p class="mt-1 text-sm text-gray-600">
                            {{ __('billing.packs.used_now', ['used' => number_format($now['used']), 'limit' => number_format((int) $now['limit'])]) }}
                            @if ($now['resets']) {{ __(\App\Billing\FeatureCatalog::meter($code) === 'count' ? 'billing.packs.lasts_until_list' : 'billing.packs.lasts_until', ['date' => $now['resets']->timezone($tz)->format('Y-m-d')]) }}@else {{ __('billing.packs.lasts') }}@endif
                        </p>
                    </div>
                </div>

                @if ($featurePacks->isEmpty())
                    <p class="mt-4 rounded-2xl border border-dashed border-gray-300 bg-white p-5 text-sm text-gray-600" data-test="packs-none-{{ $code }}">{{ __('billing.packs.none_for_feature') }}</p>
                @endif
                <div class="mt-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($featurePacks as $pack)
                        <label @class(['plan-card cursor-pointer transition', 'plan-card--featured' => $pack->discount_percent > 0 && $pack->discount_percent === $featurePacks->max('discount_percent')])
                               :class="chosen.includes(@js((string) $pack->id)) ? 'ring-2 ring-brand-700' : ''" data-test="pack-{{ $pack->id }}">
                            <div class="plan-card-top">
                                <div class="flex items-start justify-between gap-3">
                                    <h3 class="font-display text-lg font-bold text-gray-900">{{ $pack->label() }}</h3>
                                    @if ($pack->discount_percent > 0)
                                        <span class="shrink-0 rounded-full bg-accent px-2.5 py-0.5 text-xs font-bold text-on-accent" data-test="pack-saving">{{ __('public.pricing.save', ['percent' => $pack->discount_percent]) }}</span>
                                    @endif
                                </div>
                                <p class="mt-4 flex flex-wrap items-baseline gap-2">
                                    <span class="font-display text-3xl font-bold text-gray-900">{{ $pack->formattedPrice() }}</span>
                                    @if ($pack->discount_percent > 0)
                                        <span class="text-sm text-gray-500 line-through">{{ \App\Billing\PlanPresenter::amount($pack->fullPrice(), $pack->currency) }}</span>
                                    @endif
                                </p>
                                <p class="mt-1 text-xs text-gray-500">{{ __('billing.packs.per_use', ['price' => $pack->formattedPerUse()]) }} · {{ __('billing.packs.one_time') }}</p>
                                <span class="plan-button mt-5 gap-2" data-test="pack-buy">
                                    <input type="checkbox" name="packs[]" value="{{ $pack->id }}" x-model="chosen" class="rounded border-gray-300 text-brand-700">
                                    <span x-text="chosen.includes(@js((string) $pack->id)) ? @js(__('billing.packs.chosen')) : @js(__('billing.packs.choose'))">{{ __('billing.packs.choose') }}</span>
                                </span>
                            </div>
                        </label>
                    @endforeach
                </div>
            </section>
        @endforeach

            {{-- The packs chosen and their total; one payment for all of them. --}}
            @if ($all->isNotEmpty())
                <div class="sticky bottom-4 z-20 mt-8 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-gray-200 bg-white/95 p-4 shadow-lg backdrop-blur" data-test="packs-bar">
                    <p class="text-sm text-gray-700">
                        <span x-show="chosen.length === 0">{{ __('billing.packs.pick_hint') }}</span>
                        <span x-show="chosen.length > 0" x-cloak>
                            <span x-text="@js(__('billing.packs.chosen_count', ['count' => '__N__'])).replace('__N__', chosen.length)"></span>
                            · <span class="font-display text-lg font-bold text-gray-900" x-text="money.format(total)"></span>
                        </span>
                    </p>
                    <button type="submit" class="app-btn" :disabled="chosen.length === 0" :class="chosen.length === 0 ? 'opacity-50 cursor-not-allowed' : ''" data-test="packs-continue">
                        @svg('lucide-lock', 'h-4 w-4 me-2', ['aria-hidden' => 'true']) {{ __('billing.packs.continue') }}
                    </button>
                </div>
            @endif
        </form>

        {{-- Or a new period now, with a full allowance and the days left kept. --}}
        <section class="mt-10 rounded-3xl border border-gray-200 bg-brand-50 p-6 sm:p-8" aria-labelledby="or-plan">
            <h2 id="or-plan" class="text-xl font-semibold text-gray-900">{{ __('billing.packs.or_plan_title') }}</h2>
            <p class="mt-2 text-gray-700">{{ __('billing.packs.or_plan') }}</p>
            <div class="mt-5 flex flex-wrap gap-3">
                <a href="{{ route('pricing') }}" class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2.5 text-sm font-medium text-on-primary hover:bg-brand-700">@svg('lucide-circle-arrow-up', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('billing.more.upgrade') }}</a>
                <a href="{{ route('usage.index') }}" class="inline-flex items-center gap-2 rounded-md bg-white px-4 py-2.5 text-sm font-medium text-brand-700 ring-1 ring-brand-200 hover:bg-brand-50">@svg('lucide-gauge', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('billing.packs.back') }}</a>
            </div>
        </section>
    </section>
</x-layouts.public>
