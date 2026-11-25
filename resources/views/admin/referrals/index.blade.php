<x-layouts.admin :title="__('admin.referrals.title')">
    <x-admin.section-tabs section="insights" />
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">{{ __('admin.referrals.intro') }}</p>
        <nav class="flex gap-1 rounded-xl bg-gray-100 p-1 text-sm" aria-label="{{ __('admin.referrals.period') }}">
            @foreach (array_keys(\App\Http\Controllers\Admin\ReferralStatsController::PERIODS) as $key)
                <a href="{{ route('admin.referrals.index', ['period' => $key]) }}" @class(['rounded-lg px-3 py-1.5 font-medium', 'bg-white text-brand-800 shadow-sm' => $period === $key, 'text-gray-600 hover:text-gray-900' => $period !== $key])>{{ __("admin.referrals.periods.{$key}") }}</a>
            @endforeach
        </nav>
    </div>

    @unless ($asking)
        <p class="mt-4 flex items-start gap-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-900 ring-1 ring-amber-200" data-test="referral-off">
            @svg('lucide-info', 'mt-0.5 h-4 w-4 shrink-0', ['aria-hidden' => 'true'])
            <span>{{ __('admin.referrals.off') }} <a href="{{ route('admin.settings.edit').'#security' }}" class="font-semibold underline">{{ __('admin.referrals.turn_on') }}</a></span>
        </p>
    @endunless

    <dl class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
        <div class="rounded-2xl border border-gray-200 bg-white p-4"><dt class="text-xs text-gray-500">{{ __('admin.referrals.signups') }}</dt><dd class="mt-1 font-display text-2xl font-bold">{{ number_format($signups) }}</dd></div>
        <div class="rounded-2xl border border-gray-200 bg-white p-4"><dt class="text-xs text-gray-500">{{ __('admin.referrals.answered') }}</dt><dd class="mt-1 font-display text-2xl font-bold">{{ number_format($answered) }}</dd></div>
        <div class="rounded-2xl border border-gray-200 bg-white p-4"><dt class="text-xs text-gray-500">{{ __('admin.referrals.rate') }}</dt><dd class="mt-1 font-display text-2xl font-bold">{{ $signups ? round($answered / $signups * 100) : 0 }}%</dd></div>
    </dl>

    <section class="mt-6 rounded-2xl border border-gray-200 bg-white p-5" data-test="referral-stats">
        <h2 class="font-semibold text-gray-900">{{ __('admin.referrals.by_answer') }}</h2>
        @if ($answered === 0)
            <p class="mt-3 text-sm text-gray-500">{{ __('admin.referrals.empty') }}</p>
        @else
            <ul class="mt-4 space-y-3">
                @foreach ($counts as $source => $total)
                    @php($share = round($total / $answered * 100))
                    <li data-test="referral-{{ $source }}">
                        <div class="flex items-center justify-between text-sm">
                            <span class="font-medium text-gray-800">{{ __("auth.register.referral.options.{$source}") }}</span>
                            <span class="tabular-nums text-gray-600">{{ number_format($total) }} · {{ $share }}%</span>
                        </div>
                        <div class="mt-1.5 h-2.5 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-brand-600" style="width: {{ max(2, $share) }}%"></div></div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($latest->isNotEmpty())
        <section class="mt-6 overflow-x-auto rounded-2xl border border-gray-200 bg-white">
            <h2 class="px-5 pt-4 font-semibold text-gray-900">{{ __('admin.referrals.latest') }}</h2>
            <table class="mt-3 min-w-full divide-y divide-gray-200 text-sm">
                <tbody class="divide-y divide-gray-100">
                    @foreach ($latest as $member)
                        <tr>
                            <td class="px-5 py-2"><a href="{{ route('admin.members.show', $member) }}" class="font-medium text-gray-900 hover:underline">{{ $member->name }}</a><span class="block text-xs text-gray-500" dir="ltr">{{ $member->email }}</span></td>
                            <td class="px-5 py-2 text-gray-700">{{ __("auth.register.referral.options.{$member->referral_source}") }}</td>
                            <td class="px-5 py-2 text-gray-500">{{ $member->created_at?->timezone(config('saas.business_timezone'))->format('Y-m-d') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif
</x-layouts.admin>
