{{--
    The sign-in window for visitors (resources/js/auth-overlay.ts): a phone (or an email, one tap away)
    receives a code; the code signs in, or someone new gives their first and last name and the other
    address. Google and Apple below when they are set up. Links marked data-auth-open open it; without
    JavaScript they go to the sign-in page as before.
--}}
@php
    $codes = app(\App\Services\Auth\LoginCodes::class);
    $providers = app(\App\Services\Auth\SocialProviders::class)->enabled();
    // The dialling codes offered first; any other works typed with its + code. A code goes only where
    // the phone sender reaches (Tawked: Saudi Arabia, Kuwait, Qatar and Oman).
    $dials = \App\Services\Auth\LoginCodes::DIALS;
    $codeDials = $codes->phoneDials();
    $field = 'block min-h-12 w-full rounded-xl border-gray-300 text-sm focus:border-brand-500 focus:ring-brand-500';
@endphp
<div x-data="authOverlay(@js([
        'routes' => ['send' => route('login.code.send'), 'verify' => route('login.code.verify'), 'details' => route('login.code.details')],
        'phoneAvailable' => $codes->phoneAvailable(),
        'resendIn' => __('auth.code_login.resend_in', ['seconds' => ':seconds']),
        'error' => __('auth.code_login.error'),
     ]))" x-cloak data-test="auth-overlay">
    <div x-show="open" x-transition.opacity class="fixed inset-0 z-[70] bg-black/50 backdrop-blur-[2px]" @click="close()" aria-hidden="true"></div>
    <div x-show="open" x-transition class="fixed inset-0 z-[71] flex items-center justify-center overflow-y-auto p-4" @keydown.escape.window="open && close()">
        <section role="dialog" aria-modal="true" aria-labelledby="auth-title" class="auth-panel relative w-full max-w-md rounded-3xl bg-[#fff] p-6 shadow-[0_12px_32px_-12px_rgb(0_0_0/.22)] sm:p-8" @click.stop>
            <button type="button" class="absolute end-4 top-4 inline-flex h-9 w-9 items-center justify-center rounded-full text-gray-500 hover:bg-gray-100" @click="close()" aria-label="{{ __('auth.code_login.close') }}">@svg('lucide-x', 'h-5 w-5', ['aria-hidden' => 'true'])</button>

            <div class="flex flex-col items-center text-center">
                <span class="flex h-16 w-16 items-center justify-center rounded-full bg-brand-50 text-brand-700 ring-1 ring-brand-100" aria-hidden="true">@svg('lucide-user-round', 'h-7 w-7')</span>
                <h2 id="auth-title" class="mt-4 font-display text-2xl font-bold text-gray-900" x-text="step === 'details' ? @js(__('auth.code_login.details_title')) : (step === 'code' ? @js(__('auth.code_login.code_title')) : @js(__('auth.code_login.title')))">{{ __('auth.code_login.title') }}</h2>
            </div>

            <p x-show="error" x-text="error" role="alert" class="mt-5 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700"></p>

            {{-- 1. The phone (or email) the code goes to. --}}
            <form x-show="step === 'contact'" @submit.prevent="sendCode()" class="mt-6 space-y-4" novalidate>
                <p class="text-sm text-gray-600" x-text="channel === 'phone' ? @js(__('auth.code_login.intro_phone')) : @js(__('auth.code_login.intro_email'))"></p>
                <div x-show="channel === 'phone'">
                    <label for="auth-phone" class="block text-sm font-semibold text-gray-800">{{ __('auth.code_login.phone') }}</label>
                    <div class="mt-1.5 flex gap-2" dir="ltr">
                        <label for="auth-dial" class="sr-only">{{ __('auth.code_login.country_code') }}</label>
                        <select id="auth-dial" x-model="dial" class="min-h-12 w-28 shrink-0 rounded-xl border-gray-300 text-sm focus:border-brand-500 focus:ring-brand-500">
                            @foreach ($codeDials as $country => $dial)
                                <option value="{{ $dial }}">{{ $dial }} {{ $country }}</option>
                            @endforeach
                        </select>
                        <input id="auth-phone" x-model="number" type="tel" inputmode="tel" autocomplete="tel-national" placeholder="5X XXX XXXX" class="{{ $field }} tabular-nums" data-autofocus>
                    </div>
                </div>
                <div x-show="channel === 'email'">
                    <label for="auth-email" class="block text-sm font-semibold text-gray-800">{{ __('auth.code_login.email') }}</label>
                    <input id="auth-email" x-model="email" type="email" inputmode="email" autocomplete="email" dir="ltr" placeholder="your@email.com" class="mt-1.5 {{ $field }} text-start">
                </div>
                <button type="submit" class="auth-btn w-full" :disabled="busy" :aria-busy="busy.toString()" data-test="auth-send"><svg x-show="busy" x-cloak class="auth-spinner" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg><span x-text="busy ? @js(__('auth.code_login.sending')) : @js(__('auth.code_login.send'))">{{ __('auth.code_login.send') }}</span></button>
                <template x-if="phoneAvailable">
                    <button type="button" class="w-full rounded-2xl border border-gray-900/80 px-4 py-3 text-sm font-semibold text-gray-900 hover:bg-gray-50" @click="useChannel(channel === 'phone' ? 'email' : 'phone')"
                            x-text="channel === 'phone' ? @js(__('auth.code_login.use_email')) : @js(__('auth.code_login.use_phone'))" data-test="auth-switch"></button>
                </template>

                @if ($providers !== [])
                    <div class="flex items-center gap-3 pt-2 text-xs text-gray-500" aria-hidden="true"><span class="h-px flex-1 bg-gray-200"></span>{{ __('auth.code_login.or') }}<span class="h-px flex-1 bg-gray-200"></span></div>
                    <div class="flex justify-center gap-3">
                        @foreach ($providers as $provider)
                            <a href="{{ route('social.redirect', $provider) }}" class="inline-flex h-12 w-12 items-center justify-center rounded-full bg-gray-50 ring-1 ring-gray-200 hover:bg-gray-100" aria-label="{{ __('auth.code_login.with', ['provider' => __('account.linked.'.$provider)]) }}" data-test="auth-{{ $provider }}">
                                @if ($provider === 'google')
                                    <svg viewBox="0 0 24 24" class="h-5 w-5" aria-hidden="true"><path fill="#4285F4" d="M23.5 12.27c0-.85-.08-1.67-.22-2.45H12v4.64h6.45a5.52 5.52 0 0 1-2.4 3.62v3h3.88c2.27-2.09 3.57-5.17 3.57-8.81z"/><path fill="#34A853" d="M12 24c3.24 0 5.96-1.07 7.94-2.91l-3.88-3c-1.07.72-2.45 1.15-4.06 1.15-3.12 0-5.77-2.11-6.71-4.95H1.28v3.1A12 12 0 0 0 12 24z"/><path fill="#FBBC05" d="M5.29 14.29A7.2 7.2 0 0 1 4.91 12c0-.8.14-1.57.38-2.29v-3.1H1.28A12 12 0 0 0 0 12c0 1.94.46 3.77 1.28 5.39l4.01-3.1z"/><path fill="#EA4335" d="M12 4.77c1.76 0 3.34.61 4.59 1.8l3.44-3.44A11.53 11.53 0 0 0 12 0 12 12 0 0 0 1.28 6.61l4.01 3.1C6.23 6.88 8.88 4.77 12 4.77z"/></svg>
                                @else
                                    <svg viewBox="0 0 24 24" class="h-5 w-5 text-gray-900" aria-hidden="true"><path fill="currentColor" d="M16.37 12.6c-.03-2.73 2.23-4.04 2.33-4.1-1.27-1.86-3.24-2.11-3.94-2.14-1.68-.17-3.27.99-4.12.99-.85 0-2.16-.96-3.55-.94-1.83.03-3.51 1.06-4.45 2.7-1.9 3.29-.49 8.16 1.36 10.83.9 1.31 1.98 2.78 3.39 2.73 1.36-.05 1.87-.88 3.51-.88 1.64 0 2.1.88 3.54.85 1.46-.02 2.39-1.33 3.28-2.65 1.03-1.52 1.46-2.99 1.48-3.07-.03-.01-2.84-1.09-2.83-4.32zM13.67 4.59c.75-.9 1.25-2.16 1.11-3.41-1.08.04-2.38.72-3.15 1.62-.69.8-1.3 2.08-1.13 3.31 1.2.09 2.42-.61 3.17-1.52z"/></svg>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @endif
                <p class="text-center"><a href="{{ route('login') }}" class="text-xs font-medium text-gray-500 underline hover:text-gray-700">{{ __('auth.code_login.password') }}</a></p>
            </form>

            {{-- 2. The code. --}}
            <form x-show="step === 'code'" @submit.prevent="verifyCode()" class="mt-6 space-y-4" novalidate>
                <p class="text-center text-sm text-gray-600">{{ __('auth.code_login.code_intro') }}
                    <span class="font-semibold text-gray-900" dir="ltr" x-text="sentTo"></span>
                    <button type="button" class="ms-1 font-semibold text-brand-700 underline" @click="step = 'contact'; error = ''">{{ __('auth.code_login.change') }}</button>
                </p>
                <label for="auth-code" class="sr-only">{{ __('auth.code_login.code') }}</label>
                <input id="auth-code" x-model="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr" placeholder="------"
                       class="block min-h-14 w-full rounded-xl border-gray-300 text-center font-display text-2xl tracking-[.6em] tabular-nums focus:border-brand-500 focus:ring-brand-500" data-test="auth-code">
                <button type="submit" class="auth-btn w-full" :disabled="busy || code.length < 6" :aria-busy="busy.toString()" data-test="auth-verify"><svg x-show="busy" x-cloak class="auth-spinner" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg><span x-text="busy ? @js(__('auth.code_login.verifying')) : @js(__('auth.code_login.verify'))">{{ __('auth.code_login.verify') }}</span></button>
                <p class="text-center text-sm">
                    <span x-show="resendLeft > 0" class="text-gray-500" x-text="resendLabel()"></span>
                    <button type="button" x-show="resendLeft === 0" class="font-semibold text-brand-700 underline" @click="sendCode()">{{ __('auth.code_login.resend') }}</button>
                </p>
            </form>

            {{-- 3. Someone new: who they are, and the address they did not use. --}}
            <form x-show="step === 'details'" @submit.prevent="saveDetails()" class="mt-6 space-y-4" novalidate>
                <p class="text-center text-sm text-gray-600">{{ __('auth.code_login.details_intro') }}</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="auth-first" class="block text-sm font-semibold text-gray-800">{{ __('auth.code_login.first_name') }}</label>
                        <input id="auth-first" x-model="firstName" autocomplete="given-name" maxlength="60" placeholder="{{ __('auth.code_login.first_name') }}" class="mt-1.5 {{ $field }}">
                    </div>
                    <div>
                        <label for="auth-last" class="block text-sm font-semibold text-gray-800">{{ __('auth.code_login.last_name') }}</label>
                        <input id="auth-last" x-model="lastName" autocomplete="family-name" maxlength="60" placeholder="{{ __('auth.code_login.last_name') }}" class="mt-1.5 {{ $field }}">
                    </div>
                </div>
                <div x-show="ask === 'email'">
                    <label for="auth-other-email" class="block text-sm font-semibold text-gray-800">{{ __('auth.code_login.email') }}</label>
                    <input id="auth-other-email" x-model="otherEmail" type="email" autocomplete="email" dir="ltr" placeholder="your@email.com" class="mt-1.5 {{ $field }} text-start">
                </div>
                <div x-show="ask === 'phone'">
                    <label for="auth-other-phone" class="block text-sm font-semibold text-gray-800">{{ __('auth.code_login.phone') }}</label>
                    <div class="mt-1.5 flex gap-2" dir="ltr">
                        <select x-model="otherDial" aria-label="{{ __('auth.code_login.country_code') }}" class="min-h-12 w-28 shrink-0 rounded-xl border-gray-300 text-sm focus:border-brand-500 focus:ring-brand-500">
                            @foreach ($dials as $country => $dial)
                                <option value="{{ $dial }}">{{ $dial }} {{ $country }}</option>
                            @endforeach
                        </select>
                        <input id="auth-other-phone" x-model="otherNumber" type="tel" inputmode="tel" autocomplete="tel-national" placeholder="5X XXX XXXX" class="{{ $field }} tabular-nums">
                    </div>
                </div>
                <label class="flex items-start gap-3 text-sm text-gray-800">
                    <input type="checkbox" x-model="marketing" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                    <span>{{ __('auth.code_login.marketing') }}</span>
                </label>
                <button type="submit" class="auth-btn w-full" :disabled="busy" :aria-busy="busy.toString()" data-test="auth-create"><svg x-show="busy" x-cloak class="auth-spinner" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg><span x-text="busy ? @js(__('auth.code_login.saving')) : @js(__('auth.code_login.create'))">{{ __('auth.code_login.create') }}</span></button>
                <p class="text-center text-xs text-gray-500">{!! __('auth.code_login.terms_note', [
                    'terms' => '<a href="'.e(route('terms')).'" class="underline hover:text-gray-700" target="_blank" rel="noopener">'.e(__('auth.code_login.terms')).'</a>',
                    'privacy' => '<a href="'.e(route('privacy')).'" class="underline hover:text-gray-700" target="_blank" rel="noopener">'.e(__('auth.code_login.privacy')).'</a>',
                ]) !!}</p>
            </form>
        </section>
    </div>
</div>
