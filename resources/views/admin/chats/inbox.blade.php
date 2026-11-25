<x-layouts.admin :title="__('chats.admin.nav.inbox')">
    <x-admin.section-tabs section="chats" />
    @php($zone = config('saas.business_timezone'))

    <p class="max-w-3xl text-sm text-gray-600">{{ __('chats.admin.inbox.intro') }}</p>

    <x-admin.stats class="mt-4" :items="[
        ['label' => __('chats.admin.inbox.stats.ai_today'), 'value' => $aiToday, 'icon' => 'sparkles'],
        ['label' => __('chats.admin.inbox.stats.auto'), 'value' => (int) ($answers['auto'] ?? 0), 'icon' => 'message-square-reply', 'hint' => __('chats.admin.inbox.stats.last_30')],
        ['label' => __('chats.admin.inbox.stats.ai'), 'value' => (int) ($answers['ai'] ?? 0), 'icon' => 'bot', 'hint' => __('chats.admin.inbox.stats.last_30')],
        ['label' => __('chats.admin.inbox.stats.staff'), 'value' => (int) ($answers['staff'] ?? 0), 'icon' => 'user-round', 'hint' => __('chats.admin.inbox.stats.last_30')],
        ['label' => __('chats.admin.inbox.stats.flagged'), 'value' => $flaggedCount, 'icon' => 'flag'],
    ]" />

    {{-- Messages people sent each day, last 14 days. --}}
    @php($peak = max(1, max($days)))
    <figure class="mt-4 rounded-lg border border-gray-200 bg-white p-4" data-test="telegram-daily">
        <figcaption class="text-sm font-medium text-gray-700">{{ __('chats.admin.inbox.daily') }}</figcaption>
        <ol class="mt-3 flex h-28 items-end gap-1">
            @foreach ($days as $day => $count)
                <li class="flex flex-1 flex-col items-center justify-end gap-1" title="{{ $day }}: {{ $count }}">
                    <span class="text-[10px] tabular-nums text-gray-500">{{ $count ?: '' }}</span>
                    <span class="w-full rounded-t bg-brand-500" style="height: {{ max(2, (int) round($count / $peak * 80)) }}px" aria-hidden="true"></span>
                    <span class="text-[10px] text-gray-400" dir="ltr">{{ \Illuminate\Support\Carbon::parse($day)->format('d') }}</span>
                </li>
            @endforeach
        </ol>
    </figure>

    <nav class="mt-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('chats.admin.inbox.filter') }}">
        <a href="{{ route('admin.chats.inbox') }}" @class(['rounded-full px-3 py-1 ring-1', 'bg-brand-50 font-medium text-brand-800 ring-brand-200' => ! $flagged && ! $channel, 'text-gray-600 ring-gray-200 hover:bg-gray-50' => $flagged || $channel])>{{ __('chats.admin.inbox.all') }}</a>
        @foreach (\App\Models\ChatContact::CHANNELS as $option)
            <a href="{{ route('admin.chats.inbox', ['channel' => $option]) }}" @class(['rounded-full px-3 py-1 ring-1', 'bg-brand-50 font-medium text-brand-800 ring-brand-200' => $channel === $option, 'text-gray-600 ring-gray-200 hover:bg-gray-50' => $channel !== $option])>{{ __('chats.admin.channels.names.'.$option) }}</a>
        @endforeach
        <a href="{{ route('admin.chats.inbox', ['show' => 'flagged']) }}" @class(['rounded-full px-3 py-1 ring-1', 'bg-brand-50 font-medium text-brand-800 ring-brand-200' => $flagged, 'text-gray-600 ring-gray-200 hover:bg-gray-50' => ! $flagged])>{{ __('chats.admin.inbox.flagged') }} ({{ $flaggedCount }})</a>
    </nav>

    <ul class="mt-3 divide-y divide-gray-100 overflow-hidden rounded-lg border border-gray-200 bg-white">
        @forelse ($people as $person)
            <li data-test="chat-inbox-row">
                <a href="{{ route('admin.chats.show', $person) }}" class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                    <span class="min-w-0">
                        <span @class(['block', 'font-semibold text-gray-900' => $person->unread_count > 0, 'text-gray-800' => $person->unread_count === 0]) dir="auto">{{ $person->displayName() }} @include('admin.chats._channel', ['channel' => $person->channel])</span>
                        <span class="block text-xs text-gray-500">
                            {{ $person->user ? $person->user->email : __('chats.admin.contacts.not_linked') }}
                            @if ($person->phone) · <span dir="ltr">{{ $person->phone }}</span> @endif
                            @if ($person->muted_at) · {{ __('chats.admin.inbox.muted') }} @endif
                        </span>
                    </span>
                    <span class="flex items-center gap-2 text-xs text-gray-500">
                        <span dir="ltr">{{ $person->last_in_at ? \Illuminate\Support\Carbon::parse($person->last_in_at)->setTimezone($zone)->format('Y-m-d H:i') : '' }}</span>
                        @if ($person->unread_count > 0)
                            <span class="rounded-full bg-brand-600 px-2 py-0.5 font-semibold text-on-primary">{{ $person->unread_count }}</span>
                        @endif
                    </span>
                </a>
            </li>
        @empty
            <li class="px-4 py-6 text-sm text-gray-500">{{ __('chats.admin.inbox.empty') }}</li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $people->links() }}</div>
</x-layouts.admin>
