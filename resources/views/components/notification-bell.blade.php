{{-- The signed-in member's notifications: unread count and the latest few in a panel (Alpine). Those pointing at
     the page being shown are read now, however it was opened; the bell only shows on a page that opened. --}}
@auth
    @php
        app(\App\Notifications\NotificationsForPage::class)->read(auth()->user(), request()->url());
        $presenter = app(\App\Notifications\NotificationPresenter::class);
        $latest = $presenter->presentAll(auth()->user()->notifications()->latest()->limit(6)->get());
        $unread = auth()->user()->unreadNotifications()->count();
    @endphp
    <div x-data="{ open: false }" class="relative" @keydown.escape.window="open = false" @click.outside="open = false" data-test="notification-bell">
        <button type="button" @click="open = ! open" :aria-expanded="open.toString()" aria-haspopup="true"
                aria-label="{{ $unread > 0 ? trans_choice('notifications.bell.label', $unread, ['count' => $unread]) : __('notifications.title') }}"
                class="relative inline-flex h-8 w-8 items-center justify-center rounded-md text-gray-600 hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500">
            @svg('lucide-bell', 'h-5 w-5 fill-current', ['aria-hidden' => 'true'])
            @if ($unread > 0)
                <span class="absolute -end-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-bold leading-none text-white" data-test="unread-count">{{ $unread > 99 ? '99+' : $unread }}</span>
            @endif
        </button>

        <div x-show="open" x-cloak x-transition.origin.top
             class="absolute end-0 z-40 mt-2 w-80 max-w-[calc(100vw-2rem)] overflow-hidden rounded-lg border border-gray-200 bg-white shadow-lg max-sm:fixed max-sm:inset-x-3 max-sm:top-16 max-sm:mt-0 max-sm:w-auto max-sm:max-w-none">
            <div class="flex items-center justify-between border-b border-gray-100 px-4 py-2">
                <p class="text-sm font-semibold text-gray-900">{{ __('notifications.title') }}</p>
                @if ($unread > 0)
                    <form method="POST" action="{{ route('notifications.read-all') }}">
                        @csrf
                        <button type="submit" class="text-xs font-medium text-brand-700 hover:underline">{{ __('notifications.mark_all_read') }}</button>
                    </form>
                @endif
            </div>
            <ul class="max-h-96 divide-y divide-gray-100 overflow-y-auto">
                @forelse ($latest as $item)
                    <li>
                        <form method="POST" action="{{ route('notifications.open', $item['id']) }}">
                            @csrf
                            <button type="submit" @class(['flex w-full gap-3 px-4 py-3 text-start hover:bg-gray-50', 'bg-brand-50/60' => ! $item['read']])>
                                <span class="mt-0.5 text-brand-600">@svg('lucide-'.$item['icon'], 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-medium text-gray-900">{{ $item['title'] }}</span>
                                    <span class="line-clamp-2 block text-xs text-gray-600">{{ $item['body'] }}</span>
                                    <span class="mt-1 block text-[11px] text-gray-500">{{ $item['ago'] }}</span>
                                </span>
                            </button>
                        </form>
                    </li>
                @empty
                    <li class="px-4 py-6 text-center text-sm text-gray-500">{{ __('notifications.empty') }}</li>
                @endforelse
            </ul>
            <a href="{{ route('notifications.index') }}" class="block border-t border-gray-100 px-4 py-2 text-center text-sm font-medium text-brand-700 hover:bg-gray-50">{{ __('notifications.see_all') }}</a>
        </div>
    </div>
@endauth
