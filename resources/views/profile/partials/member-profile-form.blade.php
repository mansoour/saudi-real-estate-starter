{{-- Account settings show a preview of the community profile, which has its own page. --}}
@php($profile = $user->memberProfile)
<section id="member-profile" class="flex h-full scroll-mt-6 flex-col" data-test="member-profile-card">
    <div class="flex items-center gap-4">
        <x-avatar :user="$user" size="h-14 w-14" text="text-lg" />
        <div class="min-w-0 flex-1">
            @if ($profile?->username)
                <p class="truncate font-semibold text-gray-900">{{ $user->publicName() }}</p>
                <p class="text-sm text-gray-500" dir="ltr">{{ '@'.$profile->username }}</p>
            @else
                <p class="text-sm text-gray-600">{{ __('account.member.not_set_up') }}</p>
            @endif
        </div>
    </div>

    @if ($profile?->username)
        @if (filled($profile->bio))
            <p class="mt-4 line-clamp-3 rounded-2xl bg-gray-50 px-4 py-3 text-sm text-gray-700" dir="auto">{{ $profile->bio }}</p>
        @endif

        {{-- What members see at a glance. --}}
        <dl class="mt-4 grid grid-cols-2 gap-3 text-sm" data-test="member-profile-preview">
            <div class="rounded-2xl border border-gray-200 p-3">
                <dt class="flex items-center gap-1.5 text-xs text-gray-500">@svg('lucide-eye', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('account.member.visibility') }}</dt>
                <dd class="mt-1 font-semibold text-gray-900">{{ __("account.member.visibilities.{$profile->visibility}.label") }}</dd>
            </div>
            <div class="rounded-2xl border border-gray-200 p-3">
                <dt class="flex items-center gap-1.5 text-xs text-gray-500">@svg('lucide-building-2', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('account.member.company') }}</dt>
                <dd class="mt-1 truncate font-semibold text-gray-900" dir="auto">{{ $profile->company ?: '—' }}</dd>
            </div>
        </dl>
    @else
        <p class="mt-4 rounded-2xl border border-dashed border-gray-300 px-4 py-6 text-center text-sm text-gray-500">{{ __('account.member.preview.empty') }}</p>
    @endif

    <div class="mt-auto flex flex-wrap justify-center gap-2 pt-5">
        <a href="{{ route('member-profile.edit') }}" class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-on-primary hover:bg-brand-700">@svg('lucide-pencil', 'h-4 w-4', ['aria-hidden' => 'true']) {{ $profile?->username ? __('account.member.edit') : __('account.member.set_up') }}</a>
        @if ($profile?->username && app(\App\Support\SitePages::class)->url('community'))
            <a href="{{ route('community.members.show', $profile->username) }}" class="inline-flex items-center gap-1.5 rounded-xl px-4 py-2 text-sm font-semibold text-brand-800 ring-1 ring-brand-200 hover:bg-brand-50">@svg('lucide-external-link', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('account.member.view') }}</a>
        @endif
    </div>
</section>
