<x-layouts.admin :title="__('admin.sections.partners')">
    <x-admin.section-tabs section="marketing" />

    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.partners_admin.intro') }}</p>
        <a href="{{ route('partners.show') }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 text-sm font-medium text-brand-700 underline" data-test="partners-page-link">@svg('lucide-external-link', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('admin.partners_admin.open_page') }}</a>
    </div>

    @if (session('status') === 'settings-saved' || session('status') === 'settings-unchanged')
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.settings.saved') }}</p>
    @endif

    <x-admin.stats class="mt-4" :items="[
        ['label' => __('admin.partners_admin.counts.pending'), 'value' => $counts['pending'], 'icon' => 'inbox', 'tone' => 'amber'],
        ['label' => __('admin.partners_admin.counts.approved'), 'value' => $counts['approved'], 'icon' => 'handshake', 'tone' => 'brand'],
        ['label' => __('admin.partners_admin.counts.available'), 'value' => \App\Billing\PlanPresenter::amount($counts['available'], 'SAR'), 'icon' => 'wallet', 'tone' => 'accent'],
        ['label' => __('admin.partners_admin.counts.paid'), 'value' => \App\Billing\PlanPresenter::amount($counts['paid'], 'SAR'), 'icon' => 'banknote', 'tone' => 'accent'],
    ]" />

    <div class="mt-6 grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white">
            <nav class="admin-tabs flex gap-1 overflow-x-auto border-b border-gray-100 p-2 text-xs font-medium" aria-label="{{ __('admin.sections.partners') }}">
                @foreach ([null, ...\App\Models\Partner::STATUSES] as $option)
                    <a href="{{ route('admin.partners.index', array_filter(['status' => $option])) }}" @class(['rounded-lg px-2.5 py-1.5', 'bg-brand-800 text-white' => $status === $option, 'text-gray-600 hover:bg-gray-50' => $status !== $option])>{{ $option ? __("partners.statuses.{$option}") : __('admin.partners_admin.all') }}</a>
                @endforeach
            </nav>
            @if ($partners->isEmpty())
                <p class="px-6 py-10 text-center text-sm text-gray-500">{{ __('admin.partners_admin.empty') }}</p>
            @else
                <ul class="divide-y divide-gray-100">
                    @foreach ($partners as $partner)
                        <li>
                            <a href="{{ route('admin.partners.show', $partner) }}" class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50" data-test="partner-row">
                                <span class="min-w-0">
                                    <span class="block font-semibold text-gray-900" dir="auto">{{ $partner->full_name }}</span>
                                    <span class="block text-xs text-gray-500" dir="ltr">{{ $partner->user?->email }}</span>
                                </span>
                                <span class="flex flex-wrap items-center gap-2 text-xs">
                                    @if ($partner->payout_requested_at)<span class="rounded-full bg-amber-100 px-2 py-0.5 font-semibold text-amber-800">{{ __('admin.partners_admin.request_badge') }}</span>@endif
                                    @foreach ($partner->promoCodes as $code)<span class="rounded-md bg-brand-50 px-2 py-0.5 font-mono text-brand-800">{{ $code->code }}</span>@endforeach
                                    <span @class(['rounded-full px-2 py-0.5 font-semibold', 'bg-amber-100 text-amber-800' => $partner->status === 'pending', 'bg-brand-100 text-brand-900' => $partner->status === 'approved', 'bg-gray-100 text-gray-600' => in_array($partner->status, ['rejected', 'suspended'], true)])>{{ __('partners.statuses.'.$partner->status) }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                @if ($partners->hasPages())<div class="border-t border-gray-100 p-4">{{ $partners->links() }}</div>@endif
            @endif
        </section>

        @can(\App\Enums\Permission::SettingsManage->value)
            <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-5 rounded-2xl border border-gray-200 bg-white p-5" data-test="partners-settings">
                @csrf
                @method('PUT')
                <input type="hidden" name="back" value="partners">
                @include('admin.settings._group', ['group' => 'partners'])
                <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
            </form>
        @endcan
    </div>
</x-layouts.admin>
