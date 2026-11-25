<x-guest-layout>
    <x-slot name="title">{{ __('auth.social.confirm_title') }}</x-slot>
    <x-slot name="heading">{{ __('auth.social.confirm_title') }}</x-slot>

    <p class="mb-4 text-sm text-gray-600">{{ __('auth.social.confirm_intro', ['provider' => __("auth.social.providers.{$pending['provider']}")]) }}</p>

    <form method="POST" action="{{ route('social.confirm') }}" data-test="social-confirm">
        @csrf

        <div>
            <x-input-label for="name" :value="__('auth.fields.name')" />
            <x-text-input id="name" class="mt-1 block w-full" type="text" name="name" :value="old('name', $pending['name'])" required autofocus autocomplete="name" />
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label :value="__('auth.fields.email')" />
            <p class="mt-1 rounded-md bg-gray-50 px-3 py-2 text-sm text-gray-700" dir="ltr">{{ $pending['email'] }}</p>
        </div>

        <div class="mt-4 space-y-3 text-sm">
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

        <div class="mt-6 flex items-center justify-end">
            <x-primary-button>{{ __('auth.social.confirm_submit') }}</x-primary-button>
        </div>
    </form>
</x-guest-layout>
