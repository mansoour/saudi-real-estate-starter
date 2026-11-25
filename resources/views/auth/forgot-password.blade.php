<x-guest-layout auth-page="forgot">
    <x-slot name="title">{{ __('auth.forgot.title') }}</x-slot>
    <x-slot name="heading">{{ __('auth.forgot.title') }}</x-slot>
    <x-slot name="subheading">{{ __('auth.forgot.intro') }}</x-slot>

    <x-auth-session-status class="mb-4 rounded-xl bg-brand-100/50 px-4 py-3" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
        @csrf

        <div>
            <x-input-label for="email" :value="__('auth.fields.email')" />
            <x-text-input id="email" class="mt-1.5 block w-full rounded-xl border-gray-300 py-2.5 shadow-sm focus:border-brand-500 focus:ring-brand-500" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" dir="ltr" placeholder="name@example.com" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <x-primary-button class="w-full justify-center !rounded-xl !py-3 !text-sm">{{ __('auth.forgot.submit') }}</x-primary-button>

        <p class="text-center text-sm text-gray-600">
            <a class="font-semibold text-brand-700 hover:underline" href="{{ route('login') }}">{{ __('auth.forgot.back') }}</a>
        </p>
    </form>
</x-guest-layout>
