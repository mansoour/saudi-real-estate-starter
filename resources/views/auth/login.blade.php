<x-guest-layout auth-page="login">
    <x-slot name="title">{{ __('auth.login.title') }}</x-slot>
    <x-slot name="heading">{{ __('auth.login.heading') }}</x-slot>
    <x-slot name="subheading">{{ __('auth.login.subheading') }}</x-slot>

    <x-auth-session-status class="mb-4 rounded-xl bg-brand-100/50 px-4 py-3" :status="session('status')" />

    @include('auth.partials.social-buttons')

    <form method="POST" action="{{ route('login') }}" class="space-y-5">
        @csrf

        <div>
            <x-input-label for="email" :value="__('auth.fields.email')" />
            <x-text-input id="email" class="mt-1.5 block w-full rounded-xl border-gray-300 py-2.5 shadow-sm focus:border-brand-500 focus:ring-brand-500" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" dir="ltr" placeholder="name@example.com" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <div class="flex items-center justify-between gap-3">
                <x-input-label for="password" :value="__('auth.fields.password')" />
                @if (Route::has('password.request'))
                    <a class="text-xs font-semibold text-brand-700 hover:underline" href="{{ route('password.request') }}">{{ __('auth.login.forgot') }}</a>
                @endif
            </div>
            <x-text-input id="password" class="mt-1.5 block w-full rounded-xl border-gray-300 py-2.5 shadow-sm focus:border-brand-500 focus:ring-brand-500" type="password" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <label for="remember_me" class="inline-flex items-center gap-2 text-sm text-gray-600">
            <input id="remember_me" type="checkbox" class="rounded border-gray-300 text-brand-600 shadow-sm focus:ring-brand-500" name="remember">
            {{ __('auth.fields.remember') }}
        </label>

        <x-primary-button class="w-full justify-center !rounded-xl !py-3 !text-sm">{{ __('auth.login.submit') }}</x-primary-button>

        @if ($registrationOpen ?? true)
            <p class="text-center text-sm text-gray-600">
                {{ __('auth.login.new_here') }}
                <a class="font-semibold text-brand-700 hover:underline" href="{{ route('register') }}">{{ __('auth.login.create_account') }}</a>
            </p>
        @endif
    </form>
</x-guest-layout>
