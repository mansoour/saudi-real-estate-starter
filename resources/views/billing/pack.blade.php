{{--
    The checkout for extra uses (BillingController::packsCheckout): the packs chosen on the
    Extra uses page, one or several, paid at once. In the plan checkout's design: steps and a
    secure badge on top; how to pay, the mobile number and the terms on the start side; on the
    end side the order summary (each pack with its price, what the member has used of each
    feature and until when extra uses last, the subtotal, discount and total) with the button.
--}}
@php
    $tz = config('saas.business_timezone');
    $openMethods = collect($methods)->where('available', true)->pluck('code');
    $defaultMethod = old('method', $openMethods->first());
    $defaultAccount = old('account', $defaultMethod ? $accounts->get(\App\Billing\Payments\PaymentMethods::accountKind($defaultMethod) ?? '')?->first()?->id : null);
    $transferCodes = collect($methods)->where('kind', 'transfer')->pluck('code')->all();
    $link = fn (string $route, string $label) => '<a href="'.e(route($route)).'" target="_blank" rel="noopener" class="font-medium text-brand-700 underline">'.e($label).'</a>';
    $currency = $packs->first()->currency;
    $money = fn (float $amount) => \App\Billing\PlanPresenter::amount($amount, $currency);
    $total = round((float) $packs->sum('price'), 2);
    $subtotal = round($packs->sum(fn ($pack) => $pack->fullPrice()), 2);
    $footer = app(\App\Branding\Footer::class);
    $paymentLogos = collect($footer->all()['assets'] ?? [])->filter(fn ($asset) => ($asset['enabled'] ?? false) && ($asset['kind'] ?? null) === 'payment');
@endphp
<x-layouts.public :title="__('billing.packs.page_title')">
    @push('head')<meta name="robots" content="noindex, follow">@endpush

    <section class="bg-cream/60 py-8 sm:py-12" data-test="pack-checkout">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <a href="{{ route('packs.index') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-gray-700 hover:text-gray-900">
                    @svg('lucide-chevron-left', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true']) {{ __('billing.packs.back_to_packs') }}
                </a>
                <ol class="order-last flex w-full items-center gap-2 text-sm font-medium sm:order-none sm:w-auto" aria-label="{{ __('billing.checkout.steps.label') }}">
                    <li class="flex items-center gap-2 text-brand-800"><span class="flex h-6 w-6 items-center justify-center rounded-full bg-brand-800 text-white">@svg('lucide-check', 'h-3.5 w-3.5', ['aria-hidden' => 'true'])</span>{{ __('billing.packs.step') }}</li>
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
                     x-data="{ method: @js($defaultMethod), account: @js((string) $defaultAccount), transfers: @js($transferCodes) }">
                    <form id="pack-form" method="POST" action="{{ route('billing.packs.pay') }}" class="space-y-7 rounded-3xl border border-gray-100 bg-white p-5 shadow-sm sm:p-8" data-test="pack-form">
                        @csrf
                        @foreach ($packs as $chosen)
                            <input type="hidden" name="packs[]" value="{{ $chosen->id }}">
                        @endforeach
                        <div>
                            <h1 class="font-display text-2xl font-bold text-gray-900">{{ __('billing.checkout.details_title') }}</h1>
                            <p class="mt-1 text-sm text-gray-600">{{ __('billing.packs.intro') }}</p>
                        </div>

                        @include('billing._pay-methods', ['confirmNote' => __('billing.packs.added_on_confirmation')])

                        <div class="grid gap-5 sm:grid-cols-2">
                            <div>
                                <x-input-label for="mobile" :value="__('billing.checkout.mobile')" />
                                <x-text-input id="mobile" name="mobile" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" maxlength="20" required
                                              :value="old('mobile', $mobile)" placeholder="05XXXXXXXX" class="mt-1 block w-full" />
                                <p class="mt-1 text-xs text-gray-500">{{ __('billing.checkout.mobile_hint') }}</p>
                                <x-input-error :messages="$errors->get('mobile')" class="mt-1" />
                            </div>
                        </div>

                        <div>
                            <label class="flex items-start gap-2 text-sm text-gray-700">
                                <input type="checkbox" name="accept" value="1" required class="mt-0.5 rounded border-gray-300" @checked(old('accept'))>
                                <span>{!! str_replace([':terms', ':refunds'], [$link('terms', __('billing.checkout.terms')), $link('refunds', __('billing.checkout.refunds'))], e(__('billing.checkout.accept'))) !!}</span>
                            </label>
                            <x-input-error :messages="$errors->get('accept')" class="mt-1" />
                        </div>
                    </form>

                    <aside class="space-y-5 rounded-3xl border border-gray-100 bg-white p-5 shadow-sm sm:p-7 lg:sticky lg:top-24" aria-labelledby="pack-summary" data-test="pack-summary">
                        <div>
                            <h2 id="pack-summary" class="font-display text-xl font-bold text-gray-900">{{ __('billing.checkout.summary_title') }}</h2>
                            <p class="mt-1 text-sm text-gray-600">{{ __('billing.checkout.summary_intro') }}</p>
                        </div>
                        <ul class="space-y-3" data-test="pack-lines">
                            @foreach ($packs as $chosen)
                                <li class="flex items-start gap-3">
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-800 to-brand-600 text-accent">@svg('lucide-package-plus', 'h-5 w-5', ['aria-hidden' => 'true'])</span>
                                    <div class="min-w-0 grow">
                                        <p class="font-semibold text-gray-900">{{ $chosen->label() }}</p>
                                        <p class="text-xs text-gray-500">{{ __('billing.packs.per_use', ['price' => $chosen->formattedPerUse()]) }}@if ($chosen->discount_percent > 0) · −{{ $chosen->discount_percent }}%@endif</p>
                                    </div>
                                    <span class="shrink-0 text-sm font-semibold text-gray-900">{{ $chosen->formattedPrice() }}</span>
                                </li>
                            @endforeach
                        </ul>

                        {{-- Where the member stands now in each feature, and how long the extra uses last. --}}
                        <div class="space-y-1 rounded-2xl bg-gray-50 p-4 text-sm text-gray-700" data-test="pack-usage">
                            @foreach ($usage as $code => $now)
                                <p>{{ __('billing.packs.features.'.$code) }}: {{ __('billing.packs.used_now', ['used' => number_format($now['used']), 'limit' => number_format((int) $now['limit'])]) }}</p>
                            @endforeach
                            <p class="pt-1 text-gray-600">
                                @if ($resetsAt)
                                    {{ __('billing.packs.lasts_until', ['date' => $resetsAt->timezone($tz)->format('Y-m-d')]) }}
                                @else
                                    {{ __('billing.packs.lasts') }}
                                @endif
                            </p>
                        </div>

                        <dl class="space-y-2 border-t border-gray-100 pt-5 text-sm">
                            <div class="flex justify-between"><dt class="text-gray-600">{{ __('billing.checkout.subtotal') }}</dt><dd class="font-medium text-gray-900">{{ $money($subtotal) }}</dd></div>
                            @if ($subtotal > $total)
                                <div class="flex justify-between text-green-700" data-test="pack-discount"><dt>{{ __('billing.packs.discount_total') }}</dt><dd class="font-medium">−{{ $money(round($subtotal - $total, 2)) }}</dd></div>
                            @endif
                            <div class="flex items-baseline justify-between border-t border-gray-100 pt-3">
                                <dt class="font-display text-lg font-bold text-gray-900">{{ __('billing.checkout.total') }}</dt>
                                <dd class="font-display text-2xl font-bold text-gray-900" data-test="pack-total">{{ $money($total) }}</dd>
                            </div>
                        </dl>

                        @if ($blocker)
                            <div class="space-y-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" role="alert" data-test="checkout-blocked">
                                <p class="font-semibold">{{ __('billing.checkout.blocked.'.$blocker['reason'].'_title') }}</p>
                                <p>{{ __('billing.checkout.blocked.'.$blocker['reason']) }}</p>
                                <a href="{{ route('billing.payment', $blocker['payment']) }}" class="inline-flex font-semibold underline">{{ __('billing.checkout.blocked.'.$blocker['reason'].'_action') }}</a>
                            </div>
                        @else
                            <button type="submit" form="pack-form" class="app-btn w-full justify-center" data-test="pack-submit">
                                @svg('lucide-lock', 'h-4 w-4 me-2', ['aria-hidden' => 'true'])
                                <span x-text="transfers.includes(method) ? @js(__('billing.checkout.continue_transfer')) : @js(__('billing.checkout.pay_amount', ['amount' => $money($total)]))">{{ in_array($defaultMethod, $transferCodes, true) ? __('billing.checkout.continue_transfer') : __('billing.checkout.pay_amount', ['amount' => $money($total)]) }}</span>
                            </button>
                            <p class="text-center text-xs text-gray-500" x-show="transfers.includes(method)">{{ __('billing.packs.transfer_next', ['hours' => $reviewHours]) }}</p>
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
