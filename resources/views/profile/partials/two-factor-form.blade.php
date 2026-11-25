@php($user = auth()->user())
@php($twoFactor = app(\App\Services\Security\TwoFactorService::class))
<section data-test="two-factor">

    @if (session('status') === 'two-factor-enabled')
        <p role="status" class="mb-4 rounded-xl bg-brand-100/50 px-3 py-2 text-sm text-brand-900">{{ __('auth.two_factor.enabled_status') }}</p>
    @elseif (session('status') === 'two-factor-disabled')
        <p role="status" class="mb-4 rounded-xl bg-gray-50 px-3 py-2 text-sm text-gray-700">{{ __('auth.two_factor.disabled_status') }}</p>
    @endif

    @if ($user->hasTwoFactorEnabled())
        <div class="flex items-center gap-3 rounded-2xl bg-brand-100/50 p-4 ring-1 ring-brand-300" data-test="two-factor-on">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-accent text-brand-900">@svg('lucide-check', 'h-5 w-5', ['aria-hidden' => 'true'])</span>
            <div>
                <p class="font-semibold text-brand-900">{{ __('admin.mfa.security_enabled') }}</p>
                <p class="text-xs text-brand-800">{{ __('auth.two_factor.on_hint') }}</p>
            </div>
        </div>

        @if ($twoFactor->recoveryCodesEnabled())
            <div class="mt-4 space-y-3 rounded-2xl border border-gray-200 p-4">
                <div class="min-w-0">
                    <p class="flex items-center gap-2 text-sm font-semibold text-gray-900">@svg('lucide-key-square', 'h-4 w-4 text-brand-600', ['aria-hidden' => 'true']){{ __('admin.mfa.regenerate') }}</p>
                    <p class="mt-0.5 text-xs text-gray-500">{{ __('auth.two_factor.regenerate_hint') }}</p>
                </div>
                <form method="POST" action="{{ route('two-factor.recovery-codes.regenerate') }}" class="flex justify-center"
                      x-data @submit="if (! confirm(@js(__('admin.mfa.regenerate_confirm')))) $event.preventDefault()">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-1.5 rounded-xl bg-white px-3 py-2 text-sm font-semibold text-brand-800 ring-1 ring-brand-200 hover:bg-brand-50">@svg('lucide-refresh-cw', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('auth.two_factor.regenerate_button') }}</button>
                </form>
            </div>
        @endif

        <form method="POST" action="{{ route('two-factor.destroy') }}" class="mt-4 rounded-2xl border border-red-100 bg-red-50/40 p-4" data-test="two-factor-off">
            @csrf
            @method('DELETE')
            <p class="flex items-center gap-2 text-sm font-semibold text-gray-900">@svg('lucide-shield-off', 'h-4 w-4 text-red-600', ['aria-hidden' => 'true']){{ __('auth.two_factor.turn_off') }}</p>
            <p class="mt-0.5 text-xs text-gray-500">{{ __('auth.two_factor.turn_off_hint') }}</p>
            <div class="mt-3 flex flex-wrap items-end justify-center gap-3">
                <div class="w-full min-w-0">
                    <x-input-label for="two_factor_password" :value="__('auth.fields.current_password')" />
                    <x-text-input id="two_factor_password" name="password" type="password" autocomplete="current-password" class="mt-1 block w-full" />
                </div>
                <button type="submit" class="inline-flex min-h-[2.6rem] items-center gap-1.5 rounded-xl bg-red-600 px-4 text-sm font-semibold text-white hover:bg-red-700">@svg('lucide-power', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('auth.two_factor.turn_off') }}</button>
            </div>
            <x-input-error :messages="$errors->twoFactor->get('password')" class="mt-2" />
        </form>
    @elseif (app(\App\Settings\SettingsService::class)->get('security.member_two_factor') || $user->can(\App\Enums\Permission::AdminAccess->value))
        <div class="flex justify-center">
        <a href="{{ route('two-factor.setup') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-on-primary hover:bg-brand-700">
            @svg('lucide-smartphone', 'h-4 w-4', ['aria-hidden' => 'true'])
            {{ __('auth.two_factor.turn_on') }}
        </a>
        </div>
    @else
        <p class="mt-4 text-sm text-gray-500">{{ __('auth.two_factor.unavailable') }}</p>
    @endif
</section>
