{{-- "Online now" in the forums: members and guests browsing the community in the last two minutes. --}}
@if (app(\App\Settings\SettingsService::class)->get('engagement.forum_online'))
    @php
        $online = \App\Models\SitePresence::query()->online()->where('path', 'like', '/community%')->with('user.memberProfile')->get();
        $members = $online->whereNotNull('user_id')->unique('user_id')->filter(fn ($row) => $row->user?->memberProfile?->username);
        $guests = $online->count() - $online->whereNotNull('user_id')->count();
        $number = fn (int $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale());
    @endphp
    <section class="member-card p-5" aria-labelledby="community-online" data-test="forum-online">
        <h2 id="community-online" class="flex items-center gap-2 text-sm font-semibold text-gray-900">
            <span class="relative flex h-2.5 w-2.5" aria-hidden="true"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-green-400 opacity-75"></span><span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-green-500"></span></span>
            {{ __('community.online.title') }}
        </h2>
        <p class="mt-2 text-xs text-gray-500">{{ trans_choice('community.online.members', $members->count(), ['count' => $number($members->count())]) }} · {{ trans_choice('community.online.guests', $guests, ['count' => $number($guests)]) }}</p>
        @if ($members->isNotEmpty())
            <ul class="mt-3 flex flex-wrap gap-2">
                @foreach ($members->take(24) as $row)
                    <li>
                        <a href="{{ route('community.members.show', $row->user->memberProfile->username) }}" title="{{ $row->user->publicName() }}" class="block">
                            <x-avatar :user="$row->user" size="h-8 w-8" text="text-xs" />
                            <span class="sr-only">{{ $row->user->publicName() }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endif
