<x-guest-layout>
    <x-slot name="title">{{ __('ui.maintenance.title') }}</x-slot>

    <div class="py-4 text-center" data-test="maintenance">
        <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-brand-50 text-brand-600">
            @svg('lucide-construction', 'h-7 w-7', ['aria-hidden' => 'true'])
        </span>
        <h1 class="mt-4 font-display text-xl font-semibold text-gray-900">{{ __('ui.maintenance.title') }}</h1>
        <p class="mt-2 whitespace-pre-line text-sm text-gray-600">{{ $message }}</p>
        <p class="mt-6 text-xs text-gray-500">
            <a href="{{ route('login') }}" class="underline hover:text-gray-700">{{ __('ui.maintenance.staff_login') }}</a>
        </p>
    </div>
</x-guest-layout>
