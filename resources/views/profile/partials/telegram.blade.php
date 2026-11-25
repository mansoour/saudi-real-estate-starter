{{-- Account → Notifications: connect Telegram through the members bot, or disconnect it (ADR-015). --}}
@php($telegramBot = \App\Models\TelegramBot::forMembers())
@php($telegramAccount = $telegramBot ? \App\Models\ChatContact::query()->onTelegram($telegramBot)->where('user_id', $user->id)->latest('linked_at')->first() : null)
<section id="telegram" class="scroll-mt-6" data-test="telegram-link">
    @if (session('status') === 'telegram-unlinked')
        <p role="status" class="mb-3 text-sm text-green-700">{{ __('notifications.telegram.unlinked') }}</p>
    @endif

    @if ($telegramAccount)
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-gray-700">
                {{ __('notifications.telegram.linked_as', ['name' => $telegramAccount->displayName()]) }}
                @if ($telegramAccount->blocked_at)
                    <span class="block text-xs text-amber-700">{{ __('notifications.telegram.stopped') }}</span>
                @endif
            </p>
            <div class="flex flex-wrap items-center gap-3">
                @if ($telegramBot)
                    <a href="https://t.me/{{ $telegramBot->username }}" target="_blank" rel="noopener" class="text-sm font-medium text-brand-700 underline">{{ __('notifications.telegram.open_bot') }}</a>
                @endif
                <form method="POST" action="{{ route('telegram.unlink') }}" onsubmit="return confirm(@js(__('notifications.telegram.unlink_confirm')))">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-sm text-red-700 underline">{{ __('notifications.telegram.unlink') }}</button>
                </form>
            </div>
        </div>
    @elseif ($telegramBot && app(\App\Services\Chats\ChatChannels::class)->on('telegram', 'linking'))
        <form method="POST" action="{{ route('telegram.link') }}" class="flex flex-wrap items-center justify-between gap-3">
            @csrf
            <p class="text-sm text-gray-600">{{ __('notifications.telegram.how') }}</p>
            <button type="submit" class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-on-primary hover:bg-brand-700" data-test="telegram-connect">
                @svg('lucide-send', 'h-4 w-4 rtl:-scale-x-100', ['aria-hidden' => 'true']){{ __('notifications.telegram.connect') }}
            </button>
        </form>
    @endif
</section>
