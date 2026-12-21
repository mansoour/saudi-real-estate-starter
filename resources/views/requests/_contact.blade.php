{{-- The visitor's name, mobile, email and message, the honeypot and reCAPTCHA: shared by every request form. $idPrefix keeps ids unique; $dark styles it for the property page's dark box. --}}
@php
    $idPrefix ??= 'r';
    $dark ??= false;
    $field = 'mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-sm focus:border-brand-500 focus:ring-brand-500';
    $label = $dark ? 'block text-sm font-medium text-white' : 'block text-sm font-medium text-gray-700';
    $error = $dark ? 'mt-1 text-sm text-red-200' : 'mt-1 text-sm text-red-600';
    $messageLabel ??= __('requests.fields.message');
@endphp
<div class="grid gap-4 sm:grid-cols-2">
    <div @class(['sm:col-span-2' => $dark])>
        <label for="{{ $idPrefix }}-name" class="{{ $label }}">{{ __('requests.fields.name') }}</label>
        <input id="{{ $idPrefix }}-name" name="name" type="text" class="{{ $field }}" value="{{ old('name', auth()->user()?->name) }}" required maxlength="120" autocomplete="name"
               @if ($errors->has('name')) aria-invalid="true" aria-describedby="{{ $idPrefix }}-name-error" @endif>
        @error('name')<p id="{{ $idPrefix }}-name-error" class="{{ $error }}">{{ $message }}</p>@enderror
    </div>
    <div @class(['sm:col-span-2' => $dark])>
        <label for="{{ $idPrefix }}-phone" class="{{ $label }}">{{ __('requests.fields.phone') }}</label>
        <input id="{{ $idPrefix }}-phone" name="phone" type="tel" class="{{ $field }}" value="{{ old('phone', auth()->user()?->phone) }}" required maxlength="20" autocomplete="tel" dir="ltr" placeholder="05XXXXXXXX"
               @if ($errors->has('phone')) aria-invalid="true" aria-describedby="{{ $idPrefix }}-phone-error" @endif>
        @error('phone')<p id="{{ $idPrefix }}-phone-error" class="{{ $error }}">{{ $message }}</p>@enderror
    </div>
    <div class="sm:col-span-2">
        <label for="{{ $idPrefix }}-email" class="{{ $label }}">{{ __('requests.fields.email') }} <span class="font-normal opacity-75">{{ __('requests.optional') }}</span></label>
        <input id="{{ $idPrefix }}-email" name="email" type="email" class="{{ $field }}" value="{{ old('email', auth()->user()?->email) }}" maxlength="255" autocomplete="email" dir="ltr"
               @if ($errors->has('email')) aria-invalid="true" aria-describedby="{{ $idPrefix }}-email-error" @endif>
        @error('email')<p id="{{ $idPrefix }}-email-error" class="{{ $error }}">{{ $message }}</p>@enderror
    </div>
    <div class="sm:col-span-2">
        <label for="{{ $idPrefix }}-message" class="{{ $label }}">{{ $messageLabel }} <span class="font-normal opacity-75">{{ __('requests.optional') }}</span></label>
        <textarea id="{{ $idPrefix }}-message" name="message" rows="{{ $dark ? 3 : 4 }}" maxlength="2000" class="{{ $field }}"
                  @if ($errors->has('message')) aria-invalid="true" aria-describedby="{{ $idPrefix }}-message-error" @endif>{{ old('message') }}</textarea>
        @error('message')<p id="{{ $idPrefix }}-message-error" class="{{ $error }}">{{ $message }}</p>@enderror
    </div>
</div>

{{-- Honeypot: hidden from people and assistive technology. --}}
<div class="hidden" aria-hidden="true">
    <label for="{{ $idPrefix }}-website">{{ __('requests.fields.website') }}</label>
    <input id="{{ $idPrefix }}-website" name="website" type="text" tabindex="-1" autocomplete="off">
</div>

<x-recaptcha form="contact" />
@error('recaptcha_token')<p class="{{ $error }}">{{ $message }}</p>@enderror

<p @class(['text-xs', 'text-white/75' => $dark, 'text-gray-500' => ! $dark])>
    {{ __('requests.privacy_note') }}
    <a href="{{ route('privacy') }}" class="underline">{{ __('requests.privacy_link') }}</a>
</p>
