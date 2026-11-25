{{-- The result of the last action on an Admin → Chats page: green, or red when it failed. --}}
@if (session('status') && Lang::has('chats.admin.status.'.session('status')))
    @php($failed = str_ends_with(session('status'), 'failed'))
    <p role="status" @class(['mb-4 rounded-md px-3 py-2 text-sm', 'bg-red-50 text-red-800' => $failed, 'bg-green-50 text-green-800' => ! $failed])>
        {{ __('chats.admin.status.'.session('status')) }}
        @if (session('chat_error'))
            <span class="block text-xs" dir="ltr">{{ session('chat_error') }}</span>
        @endif
    </p>
@endif
@if ($errors->any())
    <ul role="alert" class="mb-4 list-inside list-disc rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">
        @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif
