@push('head')
    {{-- Shared by invitation only: kept out of search results. --}}
    <meta name="robots" content="noindex, nofollow">
@endpush
<x-layouts.public :title="app(\App\Support\SitePages::class)->title('partners', __('partners.title'))">
    <div class="public-canvas">
    <div class="mx-auto max-w-6xl space-y-12 px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
        <x-public-page-heading page="partners" :title="__('partners.title')" :intro="__('partners.intro')" icon="handshake" illustration="about" data-test="partners-hero">
            <div class="public-heading-actions">
                <span class="inline-flex items-center gap-2 rounded-full bg-accent/25 px-4 py-2 text-sm font-semibold text-brand-800">@svg('lucide-mail-open', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('partners.invite_badge') }}</span>
                @if ($partner?->isApproved())
                    <a href="{{ route('partners.dashboard') }}" class="public-heading-button public-heading-button--primary">{{ __('partners.open_dashboard') }}</a>
                @else
                    <a href="#apply" class="public-heading-button public-heading-button--primary">{{ __('partners.apply.title') }}</a>
                @endif
            </div>
        </x-public-page-heading>

        {{-- The deal in four numbers. --}}
        <dl class="grid grid-cols-2 gap-4 md:grid-cols-4">
            @foreach ([['discount', 'ticket-percent', 'from-brand-700 to-brand-500', ['percent' => $percent]], ['commission', 'coins', 'from-brand-600 to-accent', ['percent' => $percent]], ['hold', 'hourglass', 'from-brand-600 to-accent', ['days' => $payoutDays]], ['minimum', 'banknote', 'from-brand-800 to-brand-500', ['amount' => $minPayout]]] as [$key, $icon, $tone, $params])
                <div data-reveal class="flex flex-col rounded-3xl border border-gray-200 bg-white p-5 shadow-sm dark:bg-surface">
                    <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-gradient-to-br {{ $tone }} text-white shadow-sm" aria-hidden="true">@svg('lucide-'.$icon, 'h-5 w-5')</span>
                    <dd class="mt-4 font-display text-lg font-bold text-brand-700">{{ __("partners.figures.{$key}", $params) }}</dd>
                </div>
            @endforeach
        </dl>

        @unless (app(\App\Support\SitePages::class)->custom('partners'))
        <section aria-labelledby="partners-how">
            <x-public-section-title id="partners-how" icon="footprints" class="text-2xl sm:text-3xl">{{ __('partners.how.title') }}</x-public-section-title>
            <ol class="mt-6 grid gap-4 md:grid-cols-3">
                @foreach (['apply', 'share', 'earn'] as $step)
                    <li data-reveal class="relative flex flex-col overflow-hidden rounded-3xl bg-gradient-to-br from-brand-800 to-brand-600 p-6 text-white shadow-sm">
                        <div class="flex items-center gap-3">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-accent font-display text-lg font-bold text-brand-900" aria-hidden="true">{{ $loop->iteration }}</span>
                            <h3 class="text-lg font-bold">{{ __("partners.how.steps.{$step}.title") }}</h3>
                        </div>
                        <p class="mt-3 text-sm leading-relaxed text-white/85">{{ __("partners.how.steps.{$step}.body") }}</p>
                    </li>
                @endforeach
            </ol>
        </section>
        @endunless

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_24rem]">
            {{-- The terms, in full, on this page. --}}
            <section id="terms" aria-labelledby="partners-terms" class="public-surface-card scroll-mt-24 rounded-3xl p-6 sm:p-8" data-test="partners-terms">
                <x-public-section-title id="partners-terms" icon="scale" class="text-xl sm:text-2xl">{{ __('partners.terms.title') }}</x-public-section-title>
                <p class="mt-2 text-sm text-gray-600">{{ __('partners.terms.intro') }}</p>
                <dl class="mt-4 divide-y divide-gray-100">
                    @foreach (\App\Support\CopyKeys::of('partners.terms.sections') as $section)
                        <div class="py-4">
                            <dt class="font-semibold text-gray-900">{{ $loop->iteration }}. {{ __("partners.terms.sections.{$section}.title") }}</dt>
                            <dd class="mt-1.5 text-sm leading-relaxed text-gray-600">{{ __("partners.terms.sections.{$section}.body", ['days' => $holdDays, 'payout_days' => $payoutDays, 'amount' => $minPayout]) }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            <div class="space-y-6">
            {{-- Applying (or where the application stands). --}}
            <aside id="apply" class="scroll-mt-24 rounded-3xl bg-gradient-to-br from-brand-900 to-brand-700 p-6 text-white" data-test="partners-apply">
                <h2 class="flex items-center gap-2 font-display text-xl font-bold">@svg('lucide-handshake', 'h-5 w-5 text-accent', ['aria-hidden' => 'true']){{ __('partners.apply.title') }}</h2>
                @if (session('status') === 'applied')
                    <p role="status" class="mt-4 rounded-xl bg-white/10 p-3 text-sm">{{ __('partners.apply.applied') }}</p>
                @endif
                @if ($partner)
                    <p class="mt-4 text-sm text-white/85">{{ __('partners.your_status', ['status' => __('partners.statuses.'.$partner->status)]) }}</p>
                    <a href="{{ route('partners.dashboard') }}" class="mt-4 flex justify-center rounded-xl bg-accent px-4 py-2.5 text-sm font-semibold text-brand-900">{{ __('partners.open_dashboard') }}</a>
                @elseif (! $open)
                    <p class="mt-4 text-sm text-white/85">{{ __('partners.apply.closed') }}</p>
                @elseif (! auth()->check())
                    <p class="mt-4 text-sm text-white/85">{{ __('partners.apply.sign_in') }}</p>
                    <div class="mt-4 grid gap-2">
                        <a href="{{ route('login', ['return' => '/partners']) }}" class="flex justify-center rounded-xl bg-accent px-4 py-2.5 text-sm font-semibold text-brand-900">{{ __('partners.apply.sign_in_button') }}</a>
                        <a href="{{ route('register') }}" class="flex justify-center rounded-xl bg-white/10 px-4 py-2.5 text-sm font-semibold ring-1 ring-white/20">{{ __('partners.apply.register_button') }}</a>
                    </div>
                @else
                    <form method="POST" action="{{ route('partners.apply') }}" class="mt-4 space-y-3 text-sm" data-test="partners-form">
                        @csrf
                        @foreach (['full_name' => auth()->user()->name, 'phone' => null] as $field => $default)
                            <div>
                                <label for="{{ $field }}" class="font-medium text-white/90">{{ __("partners.apply.{$field}") }}</label>
                                <input id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $default) }}" required maxlength="{{ $field === 'phone' ? 10 : 120 }}" @if ($field === 'phone') type="tel" inputmode="numeric" pattern="05[0-9]{8}" placeholder="05XXXXXXXX" dir="ltr" @endif class="mt-1 block w-full rounded-lg border-0 text-gray-900">
                                <x-input-error :messages="$errors->get($field)" class="mt-1 !text-red-200" />
                            </div>
                        @endforeach
                        @foreach (['channels', 'plan'] as $field)
                            <div>
                                <label for="{{ $field }}" class="font-medium text-white/90">{{ __("partners.apply.{$field}") }}</label>
                                <textarea id="{{ $field }}" name="{{ $field }}" rows="3" required maxlength="2000" dir="auto" class="mt-1 block w-full rounded-lg border-0 text-gray-900">{{ old($field) }}</textarea>
                                <p class="mt-1 text-xs text-white/60">{{ __("partners.apply.{$field}_hint") }}</p>
                                <x-input-error :messages="$errors->get($field)" class="mt-1 !text-red-200" />
                            </div>
                        @endforeach
                        <label class="flex items-start gap-2 text-white/90">
                            <input type="checkbox" name="terms" value="1" required class="mt-0.5 rounded border-0 text-brand-700"> <span>{{ __('partners.apply.terms') }}</span>
                        </label>
                        <x-input-error :messages="$errors->get('terms')" class="!text-red-200" />
                        <button type="submit" class="w-full rounded-xl bg-accent px-4 py-2.5 font-semibold text-brand-900 hover:bg-accent/90">{{ __('partners.apply.submit') }}</button>
                    </form>
                @endif
            </aside>
                {{-- What you could earn: a plan, a period and how many customers; then a few examples. --}}
                @if ($calculator !== [])
                    @php($money = fn (float $amount) => \App\Billing\PlanPresenter::amount($amount, 'SAR'))
                    <section class="public-surface-card rounded-3xl p-6" aria-labelledby="partners-calc" data-test="partners-calculator"
                             x-data="{ plans: @js($calculator), plan: 0, period: @js(array_key_first($calculator[0]['periods'])), students: 10,
                                       money: new Intl.NumberFormat(@js(app()->getLocale() === 'ar' ? 'ar-SA' : 'en'), { style: 'currency', currency: 'SAR', minimumFractionDigits: 0, maximumFractionDigits: 2 }),
                                       get row() { return this.plans[this.plan].periods[this.period] ?? Object.values(this.plans[this.plan].periods)[0] } }">
                        <h2 id="partners-calc" class="flex items-center gap-2 font-display text-lg font-bold text-gray-900">@svg('lucide-calculator', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']){{ __('partners.calculator.title') }}</h2>
                        <p class="mt-1 text-sm text-gray-600">{{ __('partners.calculator.intro', ['percent' => $percent]) }}</p>
                        <div class="mt-4 grid grid-cols-2 gap-3 text-sm">
                            <label class="block">
                                <span class="text-xs font-medium text-gray-700">{{ __('partners.calculator.plan') }}</span>
                                <select x-model.number="plan" class="mt-1 block w-full rounded-lg border-gray-300 text-sm">
                                    @foreach ($calculator as $index => $option)
                                        <option value="{{ $index }}">{{ $option['name'] }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="block">
                                <span class="text-xs font-medium text-gray-700">{{ __('partners.calculator.period') }}</span>
                                <select x-model="period" class="mt-1 block w-full rounded-lg border-gray-300 text-sm">
                                    @foreach (array_keys(\App\Models\Plan::PERIODS) as $option)
                                        <option value="{{ $option }}" x-show="plans[plan].periods[@js($option)]">{{ __('billing.periods.'.$option) }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>
                        <label class="mt-4 block text-sm">
                            <span class="flex items-center justify-between text-xs font-medium text-gray-700">{{ __('partners.calculator.students') }} <span class="font-display text-base font-bold text-brand-800" x-text="students"></span></span>
                            <input type="range" min="1" max="100" x-model.number="students" class="mt-2 w-full accent-brand-700">
                        </label>
                        <dl class="mt-4 space-y-2 rounded-2xl bg-brand-50 p-4 text-sm">
                            <div class="flex justify-between gap-3"><dt class="text-gray-600">{{ __('partners.calculator.student_pays') }}</dt><dd class="font-semibold text-gray-900" x-text="money.format(row.pays)"></dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-gray-600">{{ __('partners.calculator.each') }}</dt><dd class="font-semibold text-gray-900" x-text="money.format(row.earns)"></dd></div>
                            <div class="flex items-baseline justify-between gap-3 border-t border-brand-100 pt-2"><dt class="font-semibold text-gray-900">{{ __('partners.calculator.total') }}</dt><dd class="font-display text-2xl font-bold text-brand-800" x-text="money.format(row.earns * students)" data-test="partners-calc-total"></dd></div>
                        </dl>
                        <p class="mt-2 text-xs text-gray-500">{{ __('partners.calculator.note') }}</p>

                        {{-- A few examples, worked out with today's prices. --}}
                        @php($first = $calculator[0])
                        @php($last = $calculator[count($calculator) - 1])
                        @php($examples = array_values(array_filter([
                            [5, $first, 'month'],
                            [10, $first, array_key_exists('half_year', $first['periods']) ? 'half_year' : 'month'],
                            [20, $last, array_key_exists('year', $last['periods']) ? 'year' : array_key_last($last['periods'])],
                        ], fn ($example) => isset($example[1]['periods'][$example[2]]))))
                        <h3 class="mt-6 text-sm font-semibold text-gray-900">{{ __('partners.calculator.examples') }}</h3>
                        <ul class="mt-2 space-y-2 text-sm" data-test="partners-examples">
                            @foreach ($examples as [$count, $option, $period])
                                <li class="flex items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white px-3 py-2">
                                    <span class="text-gray-700">{{ __('partners.calculator.example', ['students' => $count, 'plan' => $option['name'], 'period' => __('billing.periods.'.$period)]) }}</span>
                                    <span class="shrink-0 font-semibold text-brand-800">{{ $money(round($option['periods'][$period]['earns'] * $count, 2)) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>
        </div>
    </div>
    </div>
</x-layouts.public>
