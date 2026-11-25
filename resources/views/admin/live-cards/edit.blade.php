<x-layouts.admin :title="__('admin.nav.live_cards')">
    <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.settings.groups.live_cards.intro') }}</p>

    @if (session('status') === 'settings-saved')
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.settings.saved') }}</p>
    @elseif (session('status') === 'settings-unchanged')
        <p role="status" class="mt-4 rounded-md bg-gray-100 px-3 py-2 text-sm text-gray-700">{{ __('admin.settings.unchanged') }}</p>
    @endif

    <div class="mt-6 grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-5 rounded-xl border border-gray-200 bg-white p-5" data-test="live-cards-settings">
            @csrf
            @method('PUT')
            <input type="hidden" name="back" value="live-cards">
            @include('admin.settings._group', ['group' => 'live_cards'])
            <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
        </form>

        {{-- What a card looks like, as visitors see it. --}}
        <aside class="space-y-3 xl:sticky xl:top-20">
            <p class="text-sm font-semibold text-gray-900">{{ __('admin.live_cards.preview') }}</p>
            <div class="flex items-center gap-3 rounded-2xl border border-gray-200 bg-white p-3 shadow-xl">
                <span class="relative flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-800 text-accent" aria-hidden="true">@svg('lucide-badge-dollar-sign', 'h-5 w-5')<span class="absolute -end-0.5 -top-0.5 h-2.5 w-2.5 rounded-full bg-accent ring-2 ring-white"></span></span>
                <p class="min-w-0 flex-1 text-sm"><span class="block font-medium text-gray-800">{{ __('ui.live.plan_started', ['name' => __('admin.live_cards.sample_name')]) }}</span><span class="block text-xs text-gray-500">{{ __('ui.live.just_now') }}</span></p>
            </div>
            <p class="text-xs leading-relaxed text-gray-500">{{ __('admin.live_cards.how') }}</p>
        </aside>
    </div>
</x-layouts.admin>
