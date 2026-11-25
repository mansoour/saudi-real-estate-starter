<x-guest-layout auth-page="register">
    <x-slot name="title">{{ __('auth.register.title') }}</x-slot>
    <x-slot name="heading">{{ __('auth.register.title') }}</x-slot>
    <x-slot name="subheading">{{ __('auth.register.subheading') }}</x-slot>

    @include('auth.partials.social-buttons')

    <form method="POST" action="{{ route('register') }}" class="space-y-5">
        @csrf

        <div>
            <x-input-label for="name" :value="__('auth.fields.name')" />
            <x-text-input id="name" class="mt-1.5 block w-full rounded-xl border-gray-300 py-2.5 shadow-sm focus:border-brand-500 focus:ring-brand-500" type="text" name="name" :value="old('name')" required autofocus autocomplete="name" />
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="email" :value="__('auth.fields.email')" />
            <x-text-input id="email" class="mt-1.5 block w-full rounded-xl border-gray-300 py-2.5 shadow-sm focus:border-brand-500 focus:ring-brand-500" type="email" name="email" :value="old('email')" required autocomplete="username" dir="ltr" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
        <div>
            <x-input-label for="password" :value="__('auth.fields.password')" />
            <x-text-input id="password" class="mt-1.5 block w-full rounded-xl border-gray-300 py-2.5 shadow-sm focus:border-brand-500 focus:ring-brand-500" type="password" name="password" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password_confirmation" :value="__('auth.fields.password_confirmation')" />
            <x-text-input id="password_confirmation" class="mt-1.5 block w-full rounded-xl border-gray-300 py-2.5 shadow-sm focus:border-brand-500 focus:ring-brand-500" type="password" name="password_confirmation" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>
        </div>

        @php($referralSettings = app(\App\Settings\SettingsService::class))
        @if ($referralSettings->get('security.referral_question') && $referralSettings->get('security.referral_options'))
            <div data-test="referral">
                <x-input-label for="referral_source" :value="__('auth.register.referral.label')" />
                <select id="referral_source" name="referral_source" class="mt-1.5 block w-full rounded-xl border-gray-300 py-2.5 shadow-sm focus:border-brand-500 focus:ring-brand-500">
                    <option value="">{{ __('auth.register.referral.choose') }}</option>
                    @foreach ($referralSettings->get('security.referral_options') as $option)
                        <option value="{{ $option }}" @selected(old('referral_source') === $option)>{{ __("auth.register.referral.options.{$option}") }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('referral_source')" class="mt-2" />
            </div>
        @endif

        <div class="space-y-3 rounded-xl bg-gray-50 p-4 text-sm">
            <div>
                <label class="flex items-start gap-2 text-gray-700" data-test="agreement">
                    <input type="checkbox" name="terms" value="1" required @checked(old('terms')) class="mt-0.5 rounded border-gray-300 text-brand-600 shadow-sm focus:ring-brand-500">
                    <span>
                        {{ __('auth.register.agreement') }}
                        <a href="{{ route('terms') }}" class="text-brand-700 underline" target="_blank">{{ __('auth.register.terms_link') }}</a>
                        {{ __('auth.register.and') }}
                        <a href="{{ route('privacy') }}" class="text-brand-700 underline" target="_blank">{{ __('auth.register.privacy_link') }}</a>
                    </span>
                </label>
                <x-input-error :messages="$errors->get('terms')" class="mt-1" />
            </div>
            <label class="flex items-start gap-2 text-gray-700" data-test="marketing-consent">
                <input type="checkbox" name="marketing" value="1" @checked(old('marketing')) class="mt-0.5 rounded border-gray-300 text-brand-600 shadow-sm focus:ring-brand-500">
                <span>{{ __('auth.register.marketing') }} <span class="block text-xs text-gray-500">{{ __('auth.register.marketing_hint') }}</span></span>
            </label>
        </div>

        {{-- The free plan's trial from sign-up (Settings → Trials). --}}
        @if ($startsWithTrial ?? false)
            <p class="flex items-start gap-2 rounded-xl bg-brand-100/50 px-3 py-2.5 text-sm text-gray-800 ring-1 ring-brand-300" data-test="register-trial">
                @svg('lucide-gift', 'mt-0.5 h-4 w-4 shrink-0 text-brand-700', ['aria-hidden' => 'true'])
                <span>{{ __('auth.register.trial', ['days' => (int) app(\App\Settings\SettingsService::class)->get('trials.free_days')]) }}</span>
            </p>
        @endif

        <x-recaptcha form="register" />

        <x-primary-button class="w-full justify-center !rounded-xl !py-3 !text-sm">{{ __('auth.register.submit') }}</x-primary-button>

        <p class="text-center text-sm text-gray-600">
            {{ __('auth.register.have_account') }}
            <a class="font-semibold text-brand-700 hover:underline" href="{{ route('login') }}">{{ __('auth.register.log_in') }}</a>
        </p>
    </form>
</x-guest-layout>
