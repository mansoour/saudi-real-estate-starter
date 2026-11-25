<x-layouts.admin :title="__('admin.announcements.title')">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-2xl text-sm text-gray-600">{{ __('admin.announcements.intro') }}</p>
        <a href="{{ route('admin.announcements.create') }}" class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-on-primary hover:bg-brand-700">
            @svg('lucide-megaphone', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('admin.announcements.new') }}
        </a>
    </div>

    @if (session('status') === 'sent')
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.announcements.sent') }}</p>
    @endif

    @if ($announcements->isEmpty())
        <p class="mt-6 text-sm text-gray-500">{{ __('admin.announcements.empty') }}</p>
    @else
        <div class="mt-6 overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="min-w-full divide-y divide-gray-200 align-top text-sm">
                <thead class="bg-gray-50 text-xs font-medium uppercase text-gray-500">
                    <tr>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.announcements.subject') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.announcements.audience') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.announcements.recipients') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.announcements.sent_at') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($announcements as $announcement)
                        <tr data-test="announcement-row">
                            <td class="max-w-md px-3 py-2">
                                <span class="block font-medium text-gray-900">{{ $announcement->localized('title') }}</span>
                                <span class="line-clamp-2 block text-xs text-gray-600">{{ $announcement->localized('body') }}</span>
                            </td>
                            <td class="px-3 py-2">
                                {{ str_starts_with($announcement->audience, 'plan:')
                                    ? __('admin.announcements.audiences.plan', ['plan' => $plans->firstWhere('code', substr($announcement->audience, 5))?->localized('name') ?? substr($announcement->audience, 5)])
                                    : __('admin.announcements.audiences.'.$announcement->audience) }}
                                @if ($announcement->send_email)
                                    <span class="ms-1 inline-flex items-center gap-1 text-xs text-gray-500">@svg('lucide-mail', 'h-3 w-3', ['aria-hidden' => 'true']) {{ __('admin.announcements.with_email') }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-2 tabular-nums">{{ $announcement->sent_at ? number_format($announcement->recipients) : __('admin.announcements.sending') }}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-gray-600">
                                {{ $announcement->created_at->timezone(config('saas.business_timezone'))->translatedFormat('j M Y, H:i') }}
                                <span class="block text-xs">{{ $announcement->author?->name }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $announcements->links() }}</div>
    @endif
</x-layouts.admin>
