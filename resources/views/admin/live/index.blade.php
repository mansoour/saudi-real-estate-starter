<x-layouts.admin :title="__('admin.live.title')">
    <x-admin.section-tabs section="insights" />
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="max-w-2xl text-sm text-gray-600">{{ __('admin.live.intro') }}</p>
        <p class="inline-flex items-center gap-2 text-xs text-gray-500" aria-live="polite">
            <span class="relative flex h-2.5 w-2.5"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-green-400 opacity-75"></span><span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-green-500"></span></span>
            {{ __('admin.live.refreshing') }}
        </p>
    </div>

    @unless ($enabled)
        <p class="mt-4 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800">{{ __('admin.live.off') }} <a href="{{ route('admin.settings.edit') }}#settings-engagement" class="font-medium underline">{{ __('admin.live.settings') }}</a></p>
    @endunless

    <div class="mt-6" x-data="{ refresh() { fetch(@js(route('admin.live.index', ['fragment' => 1])), { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(r => r.ok ? r.text() : null).then(html => { if (html) { this.$refs.list.innerHTML = html; } }).catch(() => {}); } }"
         x-init="setInterval(() => refresh(), 10000)" x-ref="list">
        @include('admin.live._visitors')
    </div>
</x-layouts.admin>
