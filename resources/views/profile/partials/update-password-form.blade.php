<section>

    <form method="post" action="{{ route('password.update') }}" class="space-y-5">
        @csrf
        @method('put')

        @if (auth()->user()->hasOwnPassword())
            <div>
                <x-input-label for="update_password_current_password" :value="__('auth.fields.current_password')" />
                <x-text-input id="update_password_current_password" name="current_password" type="password" class="mt-1 block w-full" autocomplete="current-password" />
                <x-input-error :messages="$errors->updatePassword->get('current_password')" class="mt-2" />
            </div>
        @else
            <p class="flex items-start gap-2 rounded-2xl bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-amber-200" data-test="create-password-note">
                @svg('lucide-key-round', 'mt-0.5 h-4 w-4 shrink-0', ['aria-hidden' => 'true']){{ __('account.password.create_note') }}
            </p>
        @endif

        <div>
            <x-input-label for="update_password_password" :value="__('auth.fields.new_password')" />
            <x-text-input id="update_password_password" name="password" type="password" class="mt-1 block w-full" autocomplete="new-password" />
            <x-input-error :messages="$errors->updatePassword->get('password')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="update_password_password_confirmation" :value="__('auth.fields.password_confirmation')" />
            <x-text-input id="update_password_password_confirmation" name="password_confirmation" type="password" class="mt-1 block w-full" autocomplete="new-password" />
            <x-input-error :messages="$errors->updatePassword->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="flex flex-wrap items-center justify-center gap-4">
            <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>

            @if (session('status') === 'password-updated')
                <p x-data="{ show: true }" x-show="show" x-transition x-init="setTimeout(() => show = false, 2000)" class="text-sm text-gray-600" role="status">
                    {{ __('ui.actions.saved') }}
                </p>
            @endif
        </div>
    </form>
</section>
