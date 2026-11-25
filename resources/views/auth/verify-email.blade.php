<x-guest-layout>
    <x-slot name="title">{{ __('auth.verify.title') }}</x-slot>
    <x-slot name="heading">{{ __('auth.verify.title') }}</x-slot>

    <p class="mb-4 text-sm text-gray-600">{{ __('auth.verify.intro') }}</p>

    @if (session('status') == 'verification-link-sent')
        <p class="mb-4 text-sm font-medium text-green-600" role="status">{{ __('auth.verify.link_sent') }}</p>
    @endif

    <div class="mt-4 flex flex-wrap items-center justify-between gap-4">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <x-primary-button>{{ __('auth.verify.resend') }}</x-primary-button>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="rounded-md text-sm text-gray-600 underline hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:ring-offset-2">
                {{ __('auth.logout') }}
            </button>
        </form>
    </div>
</x-guest-layout>
