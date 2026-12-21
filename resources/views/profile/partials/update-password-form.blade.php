<section>

    {{-- Saved: a clear confirmation that stays, saying what changed and what it means. --}}
    @if (session('status') === 'password-updated')
        <p class="mb-5 flex items-start gap-2 rounded-2xl bg-green-50 p-3 text-sm font-medium text-green-800 ring-1 ring-green-200" role="status" data-test="password-saved">
            @svg('lucide-circle-check', 'mt-0.5 h-4 w-4 shrink-0', ['aria-hidden' => 'true']){{ session('password-created') ? __('account.password.created') : __('account.password.updated') }}
        </p>
    @endif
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
            {{-- No password yet: a code to their email or phone first, so only the account's owner can add one. --}}
            @php
                $destinations = \App\Http\Controllers\Auth\PasswordController::codeDestinations(auth()->user());
                $codeSent = session('password_code');
            @endphp
            @if (! $codeSent)
                <p class="flex items-start gap-2 rounded-2xl bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-amber-200" data-test="create-password-note">
                    @svg('lucide-key-round', 'mt-0.5 h-4 w-4 shrink-0', ['aria-hidden' => 'true']){{ __('account.password.verify_first') }}
                </p>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($destinations as $channel => $address)
                        <button type="submit" form="password-code-form" name="channel" value="{{ $channel }}" class="password-code-option" data-test="password-code-{{ $channel }}">
                            @svg($channel === 'email' ? 'lucide-mail' : 'lucide-smartphone', 'h-5 w-5 shrink-0 text-brand-700', ['aria-hidden' => 'true'])
                            <span class="min-w-0 text-start">
                                <span class="block text-sm font-semibold text-gray-900">{{ __('account.password.send_to_'.$channel) }}</span>
                                <bdi dir="ltr" class="block truncate text-xs text-gray-500">{{ $address }}</bdi>
                            </span>
                        </button>
                    @endforeach
                </div>
                <x-input-error :messages="$errors->updatePassword->get('code')" class="mt-2" />
            @else
                <p class="flex items-start gap-2 rounded-2xl bg-green-50 p-3 text-sm text-green-800 ring-1 ring-green-200" role="status">
                    @svg('lucide-circle-check', 'mt-0.5 h-4 w-4 shrink-0', ['aria-hidden' => 'true'])<span>{{ __('account.password.code_sent') }} <bdi dir="ltr" class="font-semibold">{{ $codeSent['destination'] }}</bdi></span>
                </p>
                <div>
                    <x-input-label for="update_password_code" :value="__('account.password.code')" />
                    <x-text-input id="update_password_code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr" class="mt-1 block w-full text-center font-display text-xl tracking-[.4em]" placeholder="------" />
                    <x-input-error :messages="$errors->updatePassword->get('code')" class="mt-2" />
                    @if (count($destinations) > 0)
                        <button type="submit" form="password-code-form" name="channel" value="{{ $codeSent['channel'] }}" class="mt-2 text-sm font-semibold text-brand-700 underline">{{ __('account.password.resend') }}</button>
                    @endif
                </div>
            @endif
        @endif

        @if (auth()->user()->hasOwnPassword() || session('password_code'))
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
            <x-primary-button>{{ auth()->user()->hasOwnPassword() ? __('ui.actions.save') : __('account.password.add') }}</x-primary-button>


        </div>
        @endif
    </form>
    @unless (auth()->user()->hasOwnPassword())
        <form id="password-code-form" method="POST" action="{{ route('password.code') }}" class="hidden">@csrf</form>
    @endunless
</section>
