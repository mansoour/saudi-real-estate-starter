<x-app-layout>
    <x-slot name="title">{{ __('account.title') }}</x-slot>

    <x-slot name="header">
        <x-account.header icon="settings" :title="__('account.title')" :intro="__('account.intro')" />
    </x-slot>

    <x-account.page>
        {{-- Same height side by side. --}}
        <div class="grid gap-6 lg:grid-cols-2">
            <x-account.card icon="user-round" :title="__('account.information.title')" :intro="__('account.information.intro')" class="flex flex-col">
                @include('profile.partials.update-profile-information-form')
            </x-account.card>

            <x-account.card icon="at-sign" :title="__('account.contact.title')" :intro="__('account.contact.intro')" class="flex flex-col" data-test="account-contact">
                @include('profile.partials.contact-form')
            </x-account.card>

            <x-account.card icon="id-card" :title="__('account.member.title')" :intro="__('account.member.intro')" class="flex flex-col">
                @include('profile.partials.member-profile-form')
            </x-account.card>
        </div>

        {{-- The other account pages, one step away. --}}
        <x-account.card icon="layers" :title="__('account.more.title')" :intro="__('account.more.intro')" data-test="account-more">
            <div class="grid gap-3 sm:grid-cols-3">
                @foreach ([['account.security', 'shield-check', 'security'], ['notifications.settings', 'bell-ring', 'notifications'], ['account.privacy', 'database', 'privacy']] as [$route, $icon, $key])
                    <a href="{{ route($route) }}" class="group flex items-start gap-3 rounded-2xl border border-gray-200 p-4 transition hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-md">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-brand-800 text-accent">@svg('lucide-'.$icon, 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                        <span class="min-w-0">
                            <span class="block text-sm font-semibold text-gray-900 group-hover:text-brand-800">{{ __("account.more.{$key}.title") }}</span>
                            <span class="mt-0.5 block text-xs text-gray-500">{{ __("account.more.{$key}.text") }}</span>
                        </span>
                    </a>
                @endforeach
            </div>
        </x-account.card>
    </x-account.page>
</x-app-layout>
