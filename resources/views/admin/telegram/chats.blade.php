<x-layouts.admin :title="__('telegram.admin.nav.chats')">
    <x-admin.section-tabs section="telegram" />
    @include('admin.telegram._status')

    <p class="max-w-3xl text-sm text-gray-600">{{ __('telegram.admin.chats.intro') }}</p>

    <div class="mt-6 space-y-4">
        @forelse ($chats as $chat)
            <article @class(['rounded-lg border bg-white p-4', 'border-amber-300' => $chat->status === 'pending', 'border-gray-200' => $chat->status !== 'pending'])
                     data-test="telegram-chat" x-data="{ open: @js($chat->status === 'pending') }">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-medium text-gray-900" dir="auto">{{ $chat->title ?: $chat->chat_id }}
                            @if ($chat->username)
                                <a href="https://t.me/{{ $chat->username }}" target="_blank" rel="noopener" class="ms-1 text-sm font-normal text-brand-700 hover:underline" dir="ltr">{{ '@'.$chat->username }}</a>
                            @endif
                        </p>
                        <p class="mt-0.5 text-xs text-gray-500">
                            {{ __('telegram.admin.chats.types.'.$chat->type) }}
                            · {{ __('telegram.admin.chats.via', ['bot' => $chat->bot?->name]) }}
                            @if ($chat->member_count !== null)
                                · {{ trans_choice('telegram.admin.chats.members', $chat->member_count, ['count' => number_format($chat->member_count)]) }}
                            @endif
                            @if ($chat->status === 'approved')
                                · {{ __('telegram.admin.chats.languages.'.$chat->language) }}
                                · {{ trans_choice('telegram.admin.chats.events_count', count($chat->events ?? []), ['count' => count($chat->events ?? [])]) }}
                                @if ($chat->requires_approval)
                                    · {{ __('telegram.admin.chats.approval_on') }}
                                @endif
                            @endif
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span @class(['rounded-full px-2 py-0.5 font-medium',
                            'bg-amber-50 text-amber-800' => $chat->status === 'pending',
                            'bg-green-50 text-green-700' => $chat->status === 'approved',
                            'bg-gray-100 text-gray-600' => $chat->status === 'removed'])>{{ __('telegram.admin.chats.statuses.'.$chat->status) }}</span>
                        @if ($chat->status === 'approved')
                            <form method="POST" action="{{ route('admin.telegram.chats.test', $chat) }}">
                                @csrf
                                <button type="submit" class="rounded-md px-2 py-1 text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('telegram.admin.chats.test') }}</button>
                            </form>
                        @endif
                        @if ($chat->status !== 'removed')
                            <button type="button" @click="open = ! open" :aria-expanded="open.toString()" class="rounded-md px-2 py-1 text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('telegram.admin.chats.settings') }}</button>
                        @endif
                        <form method="POST" action="{{ route('admin.telegram.chats.destroy', $chat) }}" onsubmit="return confirm(@js(__('telegram.admin.chats.remove_confirm')))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-1 text-red-700 underline">{{ __('telegram.admin.chats.remove') }}</button>
                        </form>
                    </div>
                </div>

                @if ($chat->status !== 'removed')
                    <form method="POST" action="{{ route('admin.telegram.chats.update', $chat) }}" x-show="open" x-cloak class="mt-4 space-y-4 border-t border-gray-100 pt-4">
                        @csrf
                        @method('PUT')
                        <fieldset>
                            <legend class="text-sm font-medium text-gray-700">{{ __('telegram.admin.chats.events') }}</legend>
                            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                @foreach (\App\Models\TelegramChat::EVENTS as $event)
                                    <label class="flex items-start gap-2 text-sm">
                                        <input type="checkbox" name="events[]" value="{{ $event }}" @checked($chat->status === 'pending' || $chat->wants($event)) class="mt-0.5 rounded border-gray-300">
                                        <span><span class="text-gray-800">{{ __('telegram.admin.events.'.$event.'.label') }}</span><span class="block text-xs text-gray-500">{{ __('telegram.admin.events.'.$event.'.hint') }}</span></span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                        <div class="flex flex-wrap items-end gap-4">
                            <div>
                                <x-input-label :for="'language-'.$chat->id" :value="__('telegram.admin.chats.language')" />
                                <select id="language-{{ $chat->id }}" name="language" class="mt-1 block rounded-md border-gray-300 text-sm shadow-sm">
                                    @foreach (\App\Models\TelegramChat::LANGUAGES as $language)
                                        <option value="{{ $language }}" @selected($chat->language === $language)>{{ __('telegram.admin.chats.languages.'.$language) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <label class="flex items-start gap-2 pb-1 text-sm">
                                <input type="hidden" name="requires_approval" value="0">
                                <input type="checkbox" name="requires_approval" value="1" @checked($chat->requires_approval) class="mt-0.5 rounded border-gray-300">
                                <span><span class="text-gray-800">{{ __('telegram.admin.chats.requires_approval') }}</span><span class="block text-xs text-gray-500">{{ __('telegram.admin.chats.requires_approval_hint') }}</span></span>
                            </label>
                        </div>
                        <div class="flex flex-wrap gap-3">
                            @if ($chat->status === 'pending')
                                <button type="submit" name="status" value="approved" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-on-primary hover:bg-brand-700" data-test="telegram-approve-chat">{{ __('telegram.admin.chats.approve') }}</button>
                            @else
                                <button type="submit" name="status" value="approved" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-on-primary hover:bg-brand-700">{{ __('ui.actions.save') }}</button>
                                <button type="submit" name="status" value="pending" class="rounded-md px-4 py-2 text-sm text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">{{ __('telegram.admin.chats.pause') }}</button>
                            @endif
                        </div>
                    </form>
                @endif
            </article>
        @empty
            <p class="rounded-lg border border-dashed border-gray-300 bg-white p-6 text-sm text-gray-500">{{ __('telegram.admin.chats.empty') }}</p>
        @endforelse
    </div>
</x-layouts.admin>
