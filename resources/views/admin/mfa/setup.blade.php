<x-guest-layout>
    <x-slot name="title">{{ __('admin.mfa.setup_title') }}</x-slot>
    <x-slot name="heading">{{ __('admin.mfa.setup_title') }}</x-slot>

    <p class="text-sm text-gray-600">{{ $intro ?? __('admin.mfa.setup_intro') }}</p>

    <ol class="mt-4 list-decimal space-y-4 ps-5 text-sm text-gray-700">
        <li>
            <p>{{ __('admin.mfa.setup_scan') }}</p>
            {{-- SVG generated server-side from our own otpauth URI. --}}
            <div class="mt-2 inline-block rounded-md border border-gray-200 bg-white p-2" aria-hidden="true">{!! $qrCode !!}</div>
            <p class="mt-2">{{ __('admin.mfa.setup_manual') }}</p>
            <code dir="ltr" class="mt-1 block select-all rounded bg-gray-100 px-2 py-1 font-mono text-sm tracking-wider">{{ $secret }}</code>
        </li>
        <li>
            <form method="POST" action="{{ $confirmUrl ?? route('admin.mfa.confirm') }}">
                @csrf
                <x-input-label for="code" :value="__('admin.mfa.setup_enter_code')" />
                <x-text-input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" dir="ltr" class="mt-1 block w-40" required autofocus />
                <x-input-error :messages="$errors->get('code')" class="mt-2" />
                <x-primary-button class="mt-4">{{ __('admin.mfa.setup_submit') }}</x-primary-button>
            </form>
        </li>
    </ol>
</x-guest-layout>
