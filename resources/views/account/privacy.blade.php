<x-app-layout>
    <x-slot name="title">{{ __('account.privacy.title') }}</x-slot>

    <x-slot name="header">
        <x-account.header icon="database" :title="__('account.privacy.title')" :intro="__('account.privacy.intro')" />
    </x-slot>

    <x-account.page>
        <div class="grid gap-6 lg:grid-cols-2">
            <x-account.card icon="download" :title="__('account.export.title')" :intro="__('account.export.intro')" tone="lime">
                @include('profile.partials.export-data')
            </x-account.card>

            <x-account.card icon="trash-2" :title="__('account.delete.title')" :intro="__('account.delete.intro')" tone="danger">
                @include('profile.partials.delete-user-form')
            </x-account.card>
        </div>
    </x-account.page>
</x-app-layout>
