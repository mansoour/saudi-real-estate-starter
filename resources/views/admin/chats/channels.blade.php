<x-layouts.admin :title="__('chats.admin.nav.channels')">
    <x-admin.section-tabs section="chats" />
    @include('admin.chats._status')

    <p class="max-w-3xl text-sm text-gray-600">{{ __('chats.admin.channels.intro') }}</p>

    <form method="POST" action="{{ route('admin.chats.channels.update') }}" class="mt-6 space-y-4" data-test="chat-channels">
        @csrf
        @method('PUT')
        <div class="grid gap-4 lg:grid-cols-2">
            @foreach ($channels as $channel => $parts)
                <section class="rounded-lg border border-gray-200 bg-white p-5" aria-labelledby="channel-{{ $channel }}" data-test="channel-{{ $channel }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 id="channel-{{ $channel }}" class="flex items-center gap-2 font-semibold">@include('admin.chats._channel', ['channel' => $channel])</h2>
                            <p class="mt-1 text-xs text-gray-500">
                                {{ trans_choice('chats.admin.channels.contacts', $contacts[$channel] ?? 0, ['count' => $contacts[$channel] ?? 0]) }}
                                @if ($channel === 'telegram') · {{ trans_choice('chats.admin.channels.bots', $bots, ['count' => $bots]) }} @endif
                            </p>
                        </div>
                        <label class="flex items-center gap-2 text-sm font-medium">
                            <input type="hidden" name="channels[{{ $channel }}][enabled]" value="0">
                            <input type="checkbox" name="channels[{{ $channel }}][enabled]" value="1" @checked($parts['enabled']) class="rounded border-gray-300">
                            {{ __('chats.admin.channels.enabled') }}
                        </label>
                    </div>
                    <p class="mt-2 text-xs text-gray-500">{{ __('chats.admin.channels.about.'.$channel) }}</p>
                    @if ($channel === 'whatsapp')
                        <div class="mt-4 space-y-3 border-t border-gray-100 pt-4 text-sm" data-test="whatsapp-settings">
                            <p @class(['rounded-md px-3 py-2 text-xs', 'bg-green-50 text-green-800' => $whatsappReady, 'bg-amber-50 text-amber-900' => ! $whatsappReady])>
                                {{ __($whatsappReady ? 'chats.admin.channels.whatsapp.ready' : 'chats.admin.channels.whatsapp.not_ready') }}
                                <span class="mt-1 block" dir="ltr">{{ __('chats.admin.channels.whatsapp.webhook') }} {{ route('webhooks.ycloud') }}</span>
                            </p>
                            <div>
                                <x-input-label for="whatsapp-number" :value="__('chats.admin.channels.whatsapp.number')" />
                                <x-text-input id="whatsapp-number" name="channels[whatsapp][number]" :value="old('channels.whatsapp.number', $values['whatsapp']['number'])" dir="ltr" placeholder="+9665…" class="mt-1 block w-56 text-sm" />
                                <p class="mt-1 text-xs text-gray-500">{{ __('chats.admin.channels.whatsapp.number_hint') }}</p>
                            </div>
                            <div class="flex flex-wrap gap-3">
                                <div>
                                    <x-input-label for="whatsapp-template" :value="__('chats.admin.channels.whatsapp.template')" />
                                    <x-text-input id="whatsapp-template" name="channels[whatsapp][template]" :value="old('channels.whatsapp.template', $values['whatsapp']['template'])" dir="ltr" class="mt-1 block w-56 text-sm" />
                                </div>
                                <div>
                                    <x-input-label for="whatsapp-template-language" :value="__('chats.admin.channels.whatsapp.template_language')" />
                                    <x-text-input id="whatsapp-template-language" name="channels[whatsapp][template_language]" :value="old('channels.whatsapp.template_language', $values['whatsapp']['template_language'])" dir="ltr" class="mt-1 block w-24 text-sm" />
                                </div>
                            </div>
                            <p class="text-xs text-gray-500">{{ __('chats.admin.channels.whatsapp.template_hint') }}</p>
                        </div>
                    @endif
                    <ul class="mt-4 space-y-3 border-t border-gray-100 pt-4">
                        @foreach ($parts as $part => $on)
                            @continue($part === 'enabled')
                            <li>
                                <label class="flex items-start gap-2 text-sm">
                                    <input type="hidden" name="channels[{{ $channel }}][{{ $part }}]" value="0">
                                    <input type="checkbox" name="channels[{{ $channel }}][{{ $part }}]" value="1" @checked($on) class="mt-0.5 rounded border-gray-300">
                                    <span><span class="text-gray-800">{{ __('chats.admin.channels.parts.'.$part) }}</span>
                                        <span class="block text-xs text-gray-500">{{ __('chats.admin.channels.hints.'.($channel === 'whatsapp' && $part === 'notifications' ? 'whatsapp_notifications' : $part)) }}</span></span>
                                </label>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
    </form>
</x-layouts.admin>
