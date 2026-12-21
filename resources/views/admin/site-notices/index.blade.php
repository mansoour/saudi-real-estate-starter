<x-layouts.admin :title="__('admin.site_notices.title')">
    @php($zone = config('saas.business_timezone'))
    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-2xl text-sm text-gray-600">{{ __('admin.site_notices.intro') }}</p>
        <a href="{{ route('admin.site-notices.create') }}" class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-on-primary hover:bg-brand-700">@svg('lucide-plus', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('admin.site_notices.new') }}</a>
    </div>

    @if (session('status') && Lang::has('admin.site_notices.status_messages.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.site_notices.status_messages.'.session('status')) }}</p>
    @endif

    @if ($notices->isEmpty())
        <p class="mt-6 rounded-lg border border-dashed border-gray-300 bg-white p-6 text-sm text-gray-500">{{ __('admin.site_notices.empty') }}</p>
    @else
        <ul class="mt-6 divide-y divide-gray-100 overflow-hidden rounded-lg border border-gray-200 bg-white">
            @foreach ($notices as $notice)
                @php($status = $notice->status())
                <li class="flex flex-wrap items-start justify-between gap-3 px-4 py-3" data-test="site-notice-row">
                    <div class="min-w-0 flex-1">
                        <p class="font-medium text-gray-900" dir="auto">{{ $notice->localized('message') }}</p>
                        <p class="mt-0.5 text-xs text-gray-500">
                            {{ __('admin.site_notices.tones.'.$notice->tone) }} · {{ __('admin.site_notices.positions.'.$notice->position) }}
                            @if ($notice->starts_at || $notice->ends_at)
                                · <span dir="ltr">{{ $notice->starts_at?->setTimezone($zone)->format('Y-m-d H:i') ?? '…' }} – {{ $notice->ends_at?->setTimezone($zone)->format('Y-m-d H:i') ?? '…' }}</span>
                            @endif
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span @class([
                            'rounded-full px-2 py-0.5 font-medium',
                            'bg-green-50 text-green-700' => $status === 'live',
                            'bg-accent/10 text-brand-700' => $status === 'scheduled',
                            'bg-gray-100 text-gray-600' => in_array($status, ['ended', 'off'], true),
                        ]) data-test="site-notice-status">{{ __('admin.site_notices.statuses.'.$status) }}</span>
                        <a href="{{ route('admin.site-notices.edit', $notice) }}" class="rounded-md px-2 py-1 text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('admin.common.edit') }}</a>
                        <form method="POST" action="{{ route('admin.site-notices.destroy', $notice) }}" onsubmit="return confirm(@js(__('admin.site_notices.delete_confirm')))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="rounded-md px-2 py-1 text-red-700 ring-1 ring-gray-200 hover:bg-red-50">{{ __('admin.common.delete') }}</button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.admin>
