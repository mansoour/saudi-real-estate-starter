<x-app-layout>
    <x-slot name="title">{{ __('notifications.title') }}</x-slot>

    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-xl font-semibold leading-tight text-gray-800">{{ __('notifications.title') }}</h1>
            <div class="flex items-center gap-4 text-sm">
                <a href="{{ route('notifications.settings') }}" class="inline-flex items-center gap-1 text-gray-600 hover:text-gray-900">
                    @svg('lucide-settings-2', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('notifications.settings') }}
                </a>
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-1 font-medium text-brand-700 hover:underline">
                        @svg('lucide-check-check', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('notifications.mark_all_read') }}
                    </button>
                </form>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            @if ($items === [])
                <div class="rounded-lg border border-gray-200 bg-white px-6 py-12 text-center">
                    <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-gray-100 text-gray-500">@svg('lucide-bell-off', 'h-6 w-6', ['aria-hidden' => 'true'])</span>
                    <p class="mt-3 text-sm text-gray-600">{{ __('notifications.empty') }}</p>
                </div>
            @else
                <ul class="divide-y divide-gray-100 overflow-hidden rounded-lg border border-gray-200 bg-white" data-test="notifications">
                    @foreach ($items as $item)
                        <li>
                            <form method="POST" action="{{ route('notifications.open', $item['id']) }}">
                                @csrf
                                <button type="submit" @class(['flex w-full gap-4 px-5 py-4 text-start hover:bg-gray-50', 'bg-brand-50/50' => ! $item['read']])>
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-brand-800 to-brand-600 text-accent">@svg('lucide-'.$item['icon'], 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="flex items-center gap-2">
                                            <span class="font-medium text-gray-900">{{ $item['title'] }}</span>
                                            @unless ($item['read'])
                                                <span class="h-2 w-2 rounded-full bg-brand-600"><span class="sr-only">{{ __('notifications.unread') }}</span></span>
                                            @endunless
                                        </span>
                                        <span class="mt-0.5 block whitespace-pre-line text-sm text-gray-600">{{ $item['body'] }}</span>
                                        <time class="mt-1 block text-xs text-gray-500" datetime="{{ $item['created_at'] }}">{{ $item['ago'] }}</time>
                                    </span>
                                </button>
                            </form>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-4">{{ $notifications->links() }}</div>
            @endif
        </div>
    </div>
</x-app-layout>
