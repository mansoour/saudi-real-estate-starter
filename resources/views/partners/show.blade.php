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
            </div>
        </div>
    </div>
    </div>
</x-layouts.public>
