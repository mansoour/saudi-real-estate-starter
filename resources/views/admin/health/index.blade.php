<x-layouts.admin :title="__('admin.health.title')">
    <p class="text-sm text-gray-600">{{ __('admin.health.intro') }}</p>

    @if (session('status') === 'cache-cleared')
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.health.clear_cache.done') }}</p>
    @endif

    @php
        $badge = [
            'ok' => 'bg-green-100 text-green-800',
            'warning' => 'bg-amber-100 text-amber-800',
            'failed' => 'bg-red-100 text-red-800',
        ];
    @endphp

    <ul class="mt-6 divide-y divide-gray-100 rounded-lg border border-gray-200 bg-white">
        @foreach ($checks as $check)
            <li class="flex flex-wrap items-start justify-between gap-3 px-4 py-3" data-test="check-{{ $check['check'] }}" data-status="{{ $check['status'] }}">
                <div>
                    <p class="font-medium text-gray-900">{{ __("admin.health.checks.{$check['check']}") }}</p>
                    <p class="text-sm text-gray-600">{{ __("admin.health.messages.{$check['check']}.{$check['message']}", $check['params']) }}</p>
                </div>
                <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $badge[$check['status']] }}">{{ __("admin.health.status.{$check['status']}") }}</span>
            </li>
        @endforeach
    </ul>

    @if (is_array($restore))
        <p class="mt-4 text-sm text-gray-500">
            {{ __('admin.health.last_restore', [
                'date' => \Illuminate\Support\Carbon::createFromTimestamp($restore['checked_at'])->timezone(config('saas.business_timezone'))->translatedFormat('j M Y, H:i'),
                'backup' => $restore['backup'] ?? '—',
            ]) }}
        </p>
    @endif

    {{-- The one action here: settings, texts, branding, the directory and page templates are read again. --}}
    <section class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-white px-4 py-3" data-test="clear-cache">
        <div class="max-w-2xl">
            <h2 class="flex items-center gap-2 font-medium text-gray-900">@svg('lucide-refresh-ccw', 'h-4 w-4 text-gray-500', ['aria-hidden' => 'true']){{ __('admin.health.clear_cache.title') }}</h2>
            <p class="text-sm text-gray-600">{{ __('admin.health.clear_cache.hint') }}</p>
        </div>
        <form method="POST" action="{{ route('admin.health.clear-cache') }}">
            @csrf
            <x-secondary-button type="submit">{{ __('admin.health.clear_cache.button') }}</x-secondary-button>
        </form>
    </section>

    <p class="mt-4 text-sm text-gray-500">{{ __('admin.health.runbook') }}</p>
</x-layouts.admin>
