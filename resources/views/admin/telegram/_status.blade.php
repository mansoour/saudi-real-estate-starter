{{-- The result of the last action on an Admin → Telegram page: green, or red when it failed. --}}
@if (session('status') && Lang::has('telegram.admin.status.'.session('status')))
    @php($failed = str_ends_with(session('status'), 'failed'))
    <p role="status" @class(['mb-4 rounded-md px-3 py-2 text-sm', 'bg-red-50 text-red-800' => $failed, 'bg-green-50 text-green-800' => ! $failed])>
        {{ trans_choice('telegram.admin.status.'.session('status'), session('telegram_count', 1), ['count' => session('telegram_count', 1)]) }}
        @if (session('telegram_error'))
            <span class="block text-xs" dir="ltr">{{ session('telegram_error') }}</span>
        @endif
    </p>
@endif
