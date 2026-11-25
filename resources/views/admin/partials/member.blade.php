@if ($user)
    <a href="{{ route('admin.members.show', $user) }}" class="flex items-center gap-2 hover:underline">
        <x-avatar :user="$user" size="h-7 w-7" text="text-xs" />
        <span class="min-w-0">
            <span class="block truncate font-medium text-gray-900">{{ $user->name }}</span>
            <span class="block truncate text-xs text-gray-500" dir="ltr">{{ $user->email }}</span>
        </span>
    </a>
@else
    <span class="text-gray-400">—</span>
@endif
