<x-app-layout>
    <x-slot name="title">{{ __('notifications.preferences.title') }}</x-slot>

    <x-slot name="header">
        <x-account.header icon="bell-ring" :title="__('notifications.preferences.title')" :intro="__('notifications.preferences.intro')" />
    </x-slot>

    <x-account.page>
        @if ((\App\Models\TelegramBot::forMembers() && app(\App\Services\Chats\ChatChannels::class)->on('telegram', 'linking')) || \App\Models\ChatContact::query()->onTelegram()->where('user_id', $user->id)->exists())
            <x-account.card icon="send" :title="__('notifications.telegram.title')" :intro="__('notifications.telegram.intro')">
                @include('profile.partials.telegram')
            </x-account.card>
        @endif
        @if ((app(\App\Services\Chats\ChatChannels::class)->on('whatsapp', 'linking') && app(\App\Services\WhatsApp\YCloudClient::class)->configured()) || \App\Models\ChatContact::query()->where('channel', 'whatsapp')->where('user_id', $user->id)->exists())
            <x-account.card icon="message-circle" :title="__('notifications.whatsapp.title')" :intro="__('notifications.whatsapp.intro')">
                @include('profile.partials.whatsapp')
            </x-account.card>
        @endif
        <x-account.card icon="sliders-horizontal" :title="__('notifications.preferences.channels')" :intro="__('notifications.preferences.channels_intro')">
            @include('profile.partials.notification-preferences')
        </x-account.card>
    </x-account.page>
</x-app-layout>
