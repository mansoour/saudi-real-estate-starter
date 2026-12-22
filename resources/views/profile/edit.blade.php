<x-app-layout>
    <x-slot name="title">{{ __('account.title') }}</x-slot>

    <x-slot name="header">
        <x-account.header icon="settings" :title="__('account.title')" :intro="__('account.intro')" />
    </x-slot>

    <x-account.page>
        @include('profile.partials.member-profile-form')
    </x-account.page>
</x-app-layout>
