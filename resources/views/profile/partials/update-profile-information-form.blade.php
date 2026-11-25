<section>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" class="space-y-5">
        @csrf
        @method('patch')

        <div>
            <x-input-label for="name" :value="__('auth.fields.name')" />
            <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $user->name)" required autofocus autocomplete="name" />
            <x-input-error class="mt-2" :messages="$errors->get('name')" />
        </div>

        <div>
            <x-input-label for="phone" :value="__('auth.fields.phone')" />
            <x-text-input id="phone" name="phone" type="tel" class="mt-1 block w-full" :value="old('phone', $user->phone)" autocomplete="tel" dir="ltr" />
            <x-input-error class="mt-2" :messages="$errors->get('phone')" />
        </div>

        <div>
            <x-input-label for="email" :value="__('auth.fields.email')" />
            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $user->email)" required autocomplete="username" dir="ltr" />
            <x-input-error class="mt-2" :messages="$errors->get('email')" />

            @if ($user->hasOwnPassword())
                <div class="mt-3" data-test="email-password">
                    <x-input-label for="profile_current_password" :value="__('auth.fields.current_password')" />
                    <x-text-input id="profile_current_password" name="current_password" type="password" class="mt-1 block w-full" autocomplete="current-password" />
                    <p class="mt-1 text-xs text-gray-500">{{ __('account.information.email_password_hint') }}</p>
                    <x-input-error class="mt-2" :messages="$errors->get('current_password')" />
                </div>
            @endif

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div class="mt-3 rounded-xl bg-amber-50 p-4 ring-1 ring-amber-200" data-test="email-unverified">
                    <p class="text-sm font-semibold text-amber-900">{{ __('account.information.unverified') }}</p>
                    <button form="send-verification" class="mt-3 inline-flex items-center rounded-lg bg-white px-3 py-2 text-sm font-semibold text-brand-800 ring-1 ring-brand-200 hover:bg-brand-50 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:ring-offset-2">
                        {{ __('account.information.resend') }}
                    </button>

                    @if (session('status') === 'verification-link-sent')
                        <p class="mt-3 text-sm font-medium text-brand-800" role="status">{{ __('account.information.link_sent') }}</p>
                    @endif
                </div>
            @endif
        </div>

        <div class="flex flex-wrap items-center justify-center gap-4">
            <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>

            @if (session('status') === 'profile-updated')
                <p x-data="{ show: true }" x-show="show" x-transition x-init="setTimeout(() => show = false, 2000)" class="text-sm text-gray-600" role="status">
                    {{ __('ui.actions.saved') }}
                </p>
            @endif
        </div>
    </form>
</section>
