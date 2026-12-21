{{--
    The account's email and phone. Changing either needs the password (a member without one adds it
    first on the Security page), then a code sent to the new email or phone.
--}}
@php
    $pending = session('contact_change');
    $rows = [
        'email' => ['mail', $user->email, $user->hasVerifiedEmail()],
        'phone' => ['smartphone', $user->login_phone ?: $user->phone, (bool) $user->login_phone],
    ];
@endphp
<div class="space-y-4" x-data="{ editing: @js(old('field', $errors->contactChange->any() && ! $pending ? old('field') : null)) }">
    @if (session('status') === 'contact-updated')
        <p class="flex items-start gap-2 rounded-2xl bg-green-50 p-3 text-sm font-medium text-green-800 ring-1 ring-green-200" role="status" data-test="contact-updated">
            @svg('lucide-circle-check', 'mt-0.5 h-4 w-4 shrink-0', ['aria-hidden' => 'true']){{ __('account.contact.updated_'.session('contact-field')) }}
        </p>
    @endif

    @if (session('status') === 'verification-link-sent')
        <p class="rounded-2xl bg-green-50 p-3 text-sm font-medium text-green-800 ring-1 ring-green-200" role="status">{{ __('account.information.link_sent') }}</p>
    @endif

    @unless ($user->hasOwnPassword())
        <p class="flex items-start gap-2 rounded-2xl bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-amber-200" data-test="contact-needs-password">
            @svg('lucide-key-round', 'mt-0.5 h-4 w-4 shrink-0', ['aria-hidden' => 'true'])
            <span>{{ __('account.contact.needs_password') }} <a href="{{ route('account.security') }}" class="font-semibold underline">{{ __('account.contact.add_password') }}</a></span>
        </p>
    @endunless

    @foreach ($rows as $field => [$icon, $current, $verified])
        <div class="rounded-2xl border border-gray-200 p-4" data-test="contact-{{ $field }}">
            <div class="flex flex-wrap items-center gap-3">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700">@svg('lucide-'.$icon, 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                <div class="min-w-0 flex-1">
                    <p class="text-xs text-gray-500">{{ __('auth.fields.'.$field) }}</p>
                    <p class="truncate font-semibold text-gray-900"><bdi dir="ltr">{{ $current ? ($field === 'phone' ? \App\Billing\Payments\Checkout::localMobile($current) : $current) : __('account.contact.none') }}</bdi></p>
                </div>
                @if ($current && $verified)
                    <span class="inline-flex items-center gap-1 rounded-full bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700">@svg('lucide-badge-check', 'h-3.5 w-3.5', ['aria-hidden' => 'true']) {{ __('account.contact.verified') }}</span>
                @elseif ($field === 'email' && $current)
                    <button form="send-verification" class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800 ring-1 ring-amber-200 hover:bg-amber-100" data-test="email-unverified">{{ __('account.information.resend') }}</button>
                @endif
                @if ($user->hasOwnPassword() && ! ($pending && $pending['field'] === $field))
                    <button type="button" class="rounded-xl px-3 py-1.5 text-sm font-semibold text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50" @click="editing = editing === @js($field) ? null : @js($field)" data-test="contact-change-{{ $field }}">{{ $current ? __('account.contact.change') : __('account.contact.add') }}</button>
                @endif
            </div>

            @if ($pending && $pending['field'] === $field)
                {{-- Step 2: the code sent to the new address. --}}
                <form method="POST" action="{{ route('account.contact.confirm') }}" class="mt-4 space-y-3 border-t border-gray-100 pt-4">
                    @csrf
                    <p class="text-sm text-gray-700">{{ __('account.contact.code_sent') }} <bdi dir="ltr" class="font-semibold">{{ $field === 'phone' ? \App\Billing\Payments\Checkout::localMobile($pending['value']) : $pending['value'] }}</bdi></p>
                    <div>
                        <x-input-label :for="'contact-code-'.$field" :value="__('account.password.code')" :required="true" />
                        <x-text-input :id="'contact-code-'.$field" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr" class="mt-1 block w-full text-center font-display text-xl tracking-[.4em]" placeholder="------" required autofocus />
                        <x-input-error :messages="$errors->contactChange->get('code')" class="mt-2" />
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <x-primary-button>{{ __('account.contact.confirm') }}</x-primary-button>
                        <button type="submit" form="contact-cancel" class="text-sm font-semibold text-gray-600 underline">{{ __('account.contact.cancel') }}</button>
                    </div>
                </form>
            @elseif ($user->hasOwnPassword())
                {{-- Step 1: the new address and the password. --}}
                <form method="POST" action="{{ route('account.contact.send') }}" x-show="editing === @js($field)" x-cloak class="mt-4 space-y-3 border-t border-gray-100 pt-4">
                    @csrf
                    <input type="hidden" name="field" value="{{ $field }}">
                    <div>
                        <x-input-label :for="'contact-value-'.$field" :value="__('account.contact.new_'.$field)" :required="true" />
                        <x-text-input :id="'contact-value-'.$field" name="value" :type="$field === 'email' ? 'email' : 'tel'" dir="ltr" class="mt-1 block w-full" :value="old('field') === $field ? old('value') : ''" :placeholder="$field === 'phone' ? '05XXXXXXXX' : 'name@example.com'" required />
                        @if (old('field') === $field)<x-input-error :messages="$errors->contactChange->get('value')" class="mt-2" />@endif
                    </div>
                    <div>
                        <x-input-label :for="'contact-password-'.$field" :value="__('auth.fields.current_password')" :required="true" />
                        <x-text-input :id="'contact-password-'.$field" name="current_password" type="password" class="mt-1 block w-full" autocomplete="current-password" required />
                        @if (old('field') === $field)<x-input-error :messages="$errors->contactChange->get('current_password')" class="mt-2" />@endif
                    </div>
                    <p class="text-xs text-gray-500">{{ __('account.contact.how_'.$field) }}</p>
                    <x-primary-button>{{ __('account.contact.send_code') }}</x-primary-button>
                </form>
            @endif
        </div>
    @endforeach
    <form id="contact-cancel" method="POST" action="{{ route('account.contact.cancel') }}" class="hidden">@csrf</form>
</div>
