<x-guest-layout>
    <x-slot name="title">{{ __('admin.mfa.challenge_title') }}</x-slot>
    <x-slot name="heading">{{ __('admin.mfa.challenge_title') }}</x-slot>

    <p class="text-sm text-gray-600">{{ __('admin.mfa.challenge_intro') }}</p>

    <form method="POST" action="{{ route('admin.mfa.verify') }}" class="mt-4">
        @csrf
        <x-input-label for="code" :value="__('admin.mfa.code')" />
        <x-text-input id="code" name="code" type="text" autocomplete="one-time-code" dir="ltr" class="mt-1 block w-48" required autofocus />
        <x-input-error :messages="$errors->get('code')" class="mt-2" />
        @if (app(\App\Services\Security\TwoFactorService::class)->recoveryCodesEnabled())
            <p class="mt-2 text-xs text-gray-500">{{ __('admin.mfa.challenge_recovery_hint') }}</p>
        @endif

        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
            <x-primary-button>{{ __('admin.mfa.challenge_submit') }}</x-primary-button>
            <a href="{{ route('home') }}" class="text-sm text-gray-600 underline hover:text-gray-900">{{ __('admin.nav.back_to_site') }}</a>
        </div>
    </form>
</x-guest-layout>
