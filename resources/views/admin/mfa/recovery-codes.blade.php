<x-guest-layout>
    <x-slot name="title">{{ __('admin.mfa.recovery_title') }}</x-slot>
    <x-slot name="heading">{{ __('admin.mfa.recovery_title') }}</x-slot>

    <p class="text-sm text-gray-600">{{ __('admin.mfa.recovery_intro') }}</p>

    <ul dir="ltr" class="mt-4 grid grid-cols-2 gap-2 rounded-md bg-gray-100 p-4 font-mono text-sm" data-test="recovery-codes">
        @foreach ($codes as $code)
            <li class="select-all">{{ $code }}</li>
        @endforeach
    </ul>

    <p class="mt-4 text-sm font-medium text-amber-700">{{ __('admin.mfa.recovery_once') }}</p>

    <a href="{{ $doneUrl ?? route('admin.dashboard') }}" class="mt-6 inline-flex items-center rounded-md bg-primary px-4 py-2 text-xs font-semibold uppercase tracking-widest text-on-primary hover:bg-primary/90">
        {{ __('admin.mfa.recovery_done') }}
    </a>
</x-guest-layout>
