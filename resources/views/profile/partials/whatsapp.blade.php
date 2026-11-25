{{-- Account → Notifications: connect WhatsApp with a one-time code, or disconnect it (ADR-016). --}}
@php($whatsappAccount = \App\Models\ChatContact::query()->where('channel', 'whatsapp')->where('user_id', $user->id)->latest('linked_at')->first())
<section id="whatsapp" class="scroll-mt-6" data-test="whatsapp-link">
    @if (session('status') === 'whatsapp-unlinked')
        <p role="status" class="mb-3 text-sm text-green-700">{{ __('notifications.whatsapp.unlinked') }}</p>
    @endif

    @if ($whatsappAccount)
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-gray-700">{{ __('notifications.whatsapp.linked_as', ['number' => $whatsappAccount->phone]) }}</p>
            <form method="POST" action="{{ route('whatsapp.unlink') }}" onsubmit="return confirm(@js(__('notifications.whatsapp.unlink_confirm')))">
                @csrf
                @method('DELETE')
                <button type="submit" class="text-sm text-red-700 underline">{{ __('notifications.whatsapp.unlink') }}</button>
            </form>
        </div>
    @elseif (session('whatsapp_code'))
        {{-- The message to send, to copy or to open in WhatsApp ready to send; the site's number for when WhatsApp does not open. --}}
        @php($whatsappMessage = __('notifications.whatsapp.code_message', ['code' => session('whatsapp_code')]))
        @php($whatsappNumber = session('whatsapp_url') ? '+'.trim((string) parse_url(session('whatsapp_url'), PHP_URL_PATH), '/') : null)
        <div class="space-y-3 rounded-xl border border-green-200 bg-green-50/60 p-4 text-sm" x-data="{ copied: false }" data-test="whatsapp-code">
            <p class="text-gray-700">{{ __('notifications.whatsapp.send_message') }}</p>
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-white px-4 py-3">
                {{-- Spaced capitals for the code only: letter spacing would pull the Arabic word apart. --}}
                <span class="text-lg font-semibold text-gray-900" dir="auto" data-test="whatsapp-message">{{ Str::before($whatsappMessage, session('whatsapp_code')) }}<span class="font-mono tracking-wider">{{ session('whatsapp_code') }}</span>{{ Str::after($whatsappMessage, session('whatsapp_code')) }}</span>
                <button type="button" class="inline-flex shrink-0 items-center gap-1.5 rounded-md border border-gray-200 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50"
                        @click="navigator.clipboard?.writeText(@js($whatsappMessage)); copied = true; setTimeout(() => copied = false, 2000)" data-test="whatsapp-copy">
                    <span x-show="! copied" class="inline-flex items-center gap-1.5">@svg('lucide-copy', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('notifications.whatsapp.copy') }}</span>
                    <span x-show="copied" x-cloak class="inline-flex items-center gap-1.5 text-green-700">@svg('lucide-check', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('notifications.whatsapp.copied') }}</span>
                </button>
                <span role="status" class="sr-only" x-text="copied ? @js(__('notifications.whatsapp.copied')) : ''"></span>
            </div>
            @if (session('whatsapp_url'))
                <a href="{{ session('whatsapp_url') }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-md bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-700">
                    @svg('lucide-message-circle', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('notifications.whatsapp.open') }}
                </a>
                <p class="text-xs text-gray-600">{{ __('notifications.whatsapp.or_number', ['number' => "\u{2066}{$whatsappNumber}\u{2069}"]) }}</p>
            @endif
            <p class="flex items-center gap-1.5 text-xs text-gray-500">@svg('lucide-clock', 'h-3.5 w-3.5 shrink-0', ['aria-hidden' => 'true']){{ __('notifications.whatsapp.code_hint') }}</p>
        </div>
    @else
        <form method="POST" action="{{ route('whatsapp.link') }}" class="flex flex-wrap items-center justify-between gap-3">
            @csrf
            <p class="text-sm text-gray-600">{{ __('notifications.whatsapp.how') }}</p>
            <button type="submit" class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-on-primary hover:bg-brand-700" data-test="whatsapp-connect">
                @svg('lucide-message-circle', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('notifications.whatsapp.connect') }}
            </button>
        </form>
    @endif
</section>
