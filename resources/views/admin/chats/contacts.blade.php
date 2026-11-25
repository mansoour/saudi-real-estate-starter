<x-layouts.admin :title="__('chats.admin.nav.contacts')">
    <x-admin.section-tabs section="chats" />
    @php($zone = config('saas.business_timezone'))

    <p class="max-w-3xl text-sm text-gray-600">{{ __('chats.admin.contacts.intro') }}</p>

    <x-admin.stats class="mt-4" :items="[
        ['label' => __('chats.admin.contacts.counts.active'), 'value' => $counts['active'], 'icon' => 'users-round'],
        ['label' => __('chats.admin.contacts.counts.linked'), 'value' => $counts['linked'], 'icon' => 'link'],
        ['label' => __('chats.admin.contacts.counts.unlinked'), 'value' => $counts['unlinked'], 'icon' => 'user-round'],
        ['label' => __('chats.admin.contacts.counts.blocked'), 'value' => $counts['blocked'], 'icon' => 'user-round-x'],
    ]" />

    <form method="GET" class="mt-4 flex flex-wrap items-end gap-3 text-sm">
        <div>
            <x-input-label for="channel" :value="__('chats.admin.contacts.channel')" />
            <select id="channel" name="channel" class="mt-1 rounded-md border-gray-300 text-sm shadow-sm">
                <option value="">{{ __('chats.admin.contacts.all_channels') }}</option>
                @foreach (\App\Models\ChatContact::CHANNELS as $option)
                    <option value="{{ $option }}" @selected($channel === $option)>{{ __('chats.admin.channels.names.'.$option) }}</option>
                @endforeach
            </select>
        </div>
        @if ($bots->count() > 1)
            <div>
                <x-input-label for="bot" :value="__('chats.admin.contacts.bot')" />
                <select id="bot" name="bot" class="mt-1 rounded-md border-gray-300 text-sm shadow-sm">
                    <option value="">{{ __('chats.admin.contacts.all_bots') }}</option>
                    @foreach ($bots as $bot)
                        <option value="{{ $bot->id }}" @selected($botId === $bot->id)>{{ $bot->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div>
            <x-input-label for="filter" :value="__('chats.admin.contacts.show')" />
            <select id="filter" name="filter" class="mt-1 rounded-md border-gray-300 text-sm shadow-sm">
                <option value="">{{ __('chats.admin.contacts.counts.all') }} ({{ $counts['all'] }})</option>
                @foreach (\App\Http\Controllers\Admin\ChatContactController::FILTERS as $option)
                    <option value="{{ $option }}" @selected($filter === $option)>{{ __('chats.admin.contacts.counts.'.$option) }} ({{ $counts[$option] }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label for="q" :value="__('chats.admin.contacts.search')" />
            <x-text-input id="q" name="q" :value="$search" class="mt-1 block w-56 text-sm" />
        </div>
        <x-secondary-button type="submit">{{ __('chats.admin.contacts.apply') }}</x-secondary-button>
    </form>

    <div class="mt-4 overflow-x-auto rounded-lg border border-gray-200 bg-white">
        <table class="min-w-full divide-y divide-gray-100 text-sm">
            <thead class="bg-gray-50 text-xs text-gray-500">
                <tr>
                    <th scope="col" class="px-4 py-2 text-start font-medium">{{ __('chats.admin.contacts.person') }}</th>
                    <th scope="col" class="px-4 py-2 text-start font-medium">{{ __('chats.admin.contacts.account') }}</th>
                    <th scope="col" class="px-4 py-2 text-start font-medium">{{ __('chats.admin.contacts.language') }}</th>
                    <th scope="col" class="px-4 py-2 text-start font-medium">{{ __('chats.admin.contacts.last_seen') }}</th>
                    <th scope="col" class="px-4 py-2 text-end font-medium">{{ __('chats.admin.contacts.messages') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($people as $person)
                    <tr data-test="chat-contact">
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.chats.show', $person) }}" class="font-medium text-brand-700 hover:underline" dir="auto">{{ $person->displayName() }}</a>
                            @include('admin.chats._channel', ['channel' => $person->channel])
                            @if ($person->username)
                                <span class="block text-xs text-gray-500" dir="ltr">{{ '@'.$person->username }}</span>
                            @endif
                            @if ($person->phone)
                                <span class="block text-xs text-gray-500" dir="ltr">{{ $person->phone }}</span>
                            @endif
                            @if ($person->blocked_at)
                                <span class="mt-0.5 inline-block rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">{{ __('chats.admin.contacts.counts.blocked') }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            @if ($person->user)
                                <a href="{{ route('admin.members.show', $person->user) }}" class="text-brand-700 hover:underline">{{ $person->user->name }}</a>
                                <span class="block text-xs text-gray-500" dir="ltr">{{ $person->user->email }}</span>
                            @else
                                <span class="text-xs text-gray-500">{{ __('chats.admin.contacts.not_linked') }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600">{{ __('telegram.admin.chats.languages.'.$person->speaks()) }}</td>
                        <td class="px-4 py-3 text-xs text-gray-600" dir="ltr">{{ $person->last_seen_at?->setTimezone($zone)->format('Y-m-d H:i') }}</td>
                        <td class="px-4 py-3 text-end tabular-nums">{{ $person->messages_count }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-sm text-gray-500">{{ __('chats.admin.contacts.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $people->links() }}</div>
</x-layouts.admin>
