<x-layouts.public :title="$member->publicName()">
    @php
        $number = fn (int $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale());
        $links = $showDetails ? array_filter(['website' => $profile->website_url, ...($profile->social_links ?? [])]) : [];
    @endphp

    <div>
        <section class="mx-auto max-w-5xl px-4 pb-2 pt-8 sm:px-6 lg:px-8" data-test="member-page">
            <nav aria-label="{{ __('community.breadcrumbs') }}" class="text-sm text-gray-500"><a href="{{ route('community.index') }}" class="hover:text-gray-900">{{ __('community.title') }}</a></nav>

            @foreach (['member-profile-updated' => 'account.member.saved', 'comment-posted' => 'community.status.comment-posted', 'comment-deleted' => 'community.status.comment-deleted', 'comment-reported' => 'community.status.post-reported'] as $status => $text)
                @if (session('status') === $status)
                    <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __($text) }}</p>
                @endif
            @endforeach

            <div class="member-hero mt-4 flex flex-wrap items-center justify-between gap-5 rounded-3xl bg-gradient-to-r from-brand-800 via-brand-700 to-brand-600 p-6 text-white shadow-sm sm:p-8">
                <div class="flex min-w-0 items-center gap-5">
                    <x-avatar :user="$member" size="h-24 w-24" text="text-3xl" class="shrink-0 ring-4 ring-accent" />
                    <div class="min-w-0">
                        <h1 class="font-display text-2xl font-bold text-white sm:text-3xl">{{ $member->publicName() }}</h1>
                        <p class="text-sm text-white/70" dir="ltr">{{ '@'.$profile->username }}</p>
                        <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                            @if ($member->roles()->exists())
                                <span class="inline-flex items-center gap-1 rounded-full bg-accent px-2.5 py-0.5 font-semibold text-brand-900">@svg('lucide-shield-check', 'h-3 w-3', ['aria-hidden' => 'true']) {{ __('community.post.team') }}</span>
                            @endif
                            @if ($showDetails && $profile->headline)
                                <span class="inline-flex items-center gap-1 rounded-full bg-white/15 px-2.5 py-0.5 font-medium text-white ring-1 ring-white/25">@svg('lucide-briefcase', 'h-3.5 w-3.5', ['aria-hidden' => 'true']) {{ $profile->headline }}</span>
                            @endif
                            <span class="inline-flex items-center gap-1 text-white/75">@svg('lucide-calendar', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('community.member.joined') }} {{ $member->created_at->translatedFormat('F Y') }}</span>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @foreach ($links as $network => $url)
                        <a href="{{ $url }}" target="_blank" rel="nofollow noopener noreferrer ugc" title="{{ $network === 'website' ? __('account.member.website') : __("account.member.social.{$network}") }}"
                           class="flex h-9 w-9 items-center justify-center rounded-full bg-white/15 text-white ring-1 ring-white/25 hover:bg-white hover:text-brand-800">
                            @svg('lucide-'.($network === 'website' ? 'globe' : \App\Models\MemberProfile::SOCIAL[$network][0]), 'h-4 w-4', ['aria-hidden' => 'true'])
                            <span class="sr-only">{{ $network === 'website' ? __('account.member.website') : __("account.member.social.{$network}") }}</span>
                        </a>
                    @endforeach
                    @if ($own)
                        <a href="{{ route('member-profile.edit') }}" class="inline-flex items-center gap-1.5 rounded-xl bg-accent px-3.5 py-2 text-sm font-semibold text-brand-900 hover:bg-brand-300" data-test="edit-profile">
                            @svg('lucide-pencil', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('account.member.edit') }}
                        </a>
                    @endif
                </div>
            </div>
        </section>
    </div>

    <div class="mx-auto grid max-w-5xl gap-6 px-4 py-8 sm:px-6 lg:grid-cols-[1fr_18rem] lg:px-8">
        <div class="side-layout-main lg:space-y-6">
            @if ($showDetails)
                @if ($profile->bio)
                    <section class="member-card p-5" aria-labelledby="about-title">
                        <h2 id="about-title" class="flex items-center gap-2 text-sm font-semibold text-gray-900"><span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-brand-600 to-accent text-white" aria-hidden="true">@svg('lucide-user-round', 'h-4 w-4', ['aria-hidden' => 'true'])</span>{{ __('account.member.bio') }}</h2>
                        <p class="mt-2 whitespace-pre-line text-gray-700" dir="auto">{{ $profile->bio }}</p>
                    </section>
                @endif
            @else
                <p class="rounded-xl bg-gray-50 px-4 py-3 text-sm text-gray-600">{{ __('community.member.private') }}</p>
            @endif

            {{-- Recent threads and replies --}}
            <section class="member-card" aria-labelledby="threads-title" data-test="member-activity">
                <h2 id="threads-title" class="member-card-head"><span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-brand-700 to-brand-500 text-white" aria-hidden="true">@svg('lucide-messages-square', 'h-4 w-4', ['aria-hidden' => 'true'])</span>{{ __('community.member.threads') }}</h2>
                @if ($activity['threads']->isNotEmpty())
                    <ul class="divide-y divide-gray-100">
                        @foreach ($activity['threads'] as $thread)
                            @include('community._thread-row', ['thread' => $thread, 'showCategory' => true])
                        @endforeach
                    </ul>
                @else
                    <p class="px-5 py-4 text-sm text-gray-500">{{ __('community.member.no_threads') }}</p>
                @endif
            </section>

            <section class="member-card" aria-labelledby="replies-title" data-test="member-replies">
                <h2 id="replies-title" class="member-card-head"><span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-brand-600 to-accent text-white" aria-hidden="true">@svg('lucide-message-circle', 'h-4 w-4', ['aria-hidden' => 'true'])</span>{{ __('community.member.recent_replies') }}</h2>
                @if ($activity['recent_replies']->isNotEmpty())
                    <ul class="divide-y divide-gray-100">
                        @foreach ($activity['recent_replies'] as $reply)
                            <li class="px-5 py-3">
                                <a href="{{ app(\App\Services\Community\ForumService::class)->postUrl($reply) }}" class="block text-sm font-medium text-gray-900 hover:text-brand-700">{{ $reply->thread->title }}</a>
                                <p class="mt-0.5 line-clamp-2 text-sm text-gray-600" dir="auto">{{ $reply->excerpt(180) }}</p>
                                <time class="mt-1 block text-xs text-gray-400" datetime="{{ $reply->created_at->toIso8601String() }}">{{ $reply->created_at->locale(app()->getLocale())->diffForHumans() }}</time>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="px-5 py-4 text-sm text-gray-500">{{ __('community.member.no_replies') }}</p>
                @endif
            </section>

            {{-- Comments on the profile --}}
            <section id="comments" class="member-card scroll-mt-20" aria-labelledby="comments-title" data-test="profile-comments">
                <h2 id="comments-title" class="member-card-head">
                    @svg('lucide-message-square-text', 'h-4 w-4 text-brand-600', ['aria-hidden' => 'true']) {{ __('community.member.comments') }}
                    <span class="text-gray-400">{{ $number($comments->total()) }}</span>
                </h2>

                @if ($canComment)
                    <form method="POST" action="{{ route('community.members.comment', $profile->username) }}" class="space-y-2 border-b border-gray-100 p-5">
                        @csrf
                        <label for="comment-body" class="sr-only">{{ __('community.member.write_comment') }}</label>
                        <textarea id="comment-body" name="body" rows="2" maxlength="1000" required placeholder="{{ __('community.member.write_comment') }}"
                                  class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">{{ old('body') }}</textarea>
                        <x-input-error :messages="$errors->profileComment->get('body')" />
                        <x-primary-button>{{ __('community.member.post_comment') }}</x-primary-button>
                    </form>
                @elseif (! $profile->comments_enabled)
                    <p class="border-b border-gray-100 px-5 py-3 text-sm text-gray-500">{{ __('community.member.comments_off') }}</p>
                @elseif (! auth()->check())
                    <p class="border-b border-gray-100 px-5 py-3 text-sm text-gray-600"><a href="{{ route('login') }}" class="font-medium text-brand-700 underline">{{ __('community.member.sign_in_to_comment') }}</a></p>
                @endif

                <ul class="divide-y divide-gray-100">
                    @forelse ($comments as $comment)
                        <li class="flex gap-3 px-5 py-4" data-test="profile-comment">
                            <x-avatar :user="$comment->author" size="h-9 w-9" text="text-xs" />
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-sm">
                                        @if ($comment->author->memberProfile?->username)
                                            <a href="{{ route('community.members.show', $comment->author->memberProfile->username) }}" class="font-medium text-gray-900 hover:text-brand-700">{{ $comment->author->publicName() }}</a>
                                        @else
                                            <span class="font-medium text-gray-900">{{ $comment->author->publicName() }}</span>
                                        @endif
                                        <time class="ms-1 text-xs text-gray-400" datetime="{{ $comment->created_at->toIso8601String() }}">{{ $comment->created_at->locale(app()->getLocale())->diffForHumans() }}</time>
                                    </p>
                                    @auth
                                        <div class="flex items-center gap-3 text-xs">
                                            @if (auth()->id() === $comment->user_id || $own || $moderator)
                                                <form method="POST" action="{{ route('community.comments.destroy', $comment) }}" onsubmit="return confirm(@js(__('community.member.delete_comment_confirm')))">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="text-gray-500 hover:text-red-700">{{ __('community.post.delete') }}</button>
                                                </form>
                                            @endif
                                            @if (auth()->id() !== $comment->user_id)
                                                <details class="relative">
                                                    <summary class="cursor-pointer list-none text-gray-500 hover:text-gray-900">{{ __('community.post.report') }}</summary>
                                                    <form method="POST" action="{{ route('community.comments.report', $comment) }}" class="absolute end-0 z-20 mt-2 w-64 space-y-2 rounded-lg border border-gray-200 bg-white p-3 shadow-lg">
                                                        @csrf
                                                        <select name="reason" class="block w-full rounded-md border-gray-300 text-sm" aria-label="{{ __('community.report.reason') }}">
                                                            @foreach (\App\Models\ForumReport::REASONS as $reason)
                                                                <option value="{{ $reason }}">{{ __("community.report.reasons.{$reason}") }}</option>
                                                            @endforeach
                                                        </select>
                                                        <button type="submit" class="rounded-md bg-red-600 px-3 py-1.5 text-xs font-medium text-white">{{ __('community.report.send') }}</button>
                                                    </form>
                                                </details>
                                            @endif
                                        </div>
                                    @endauth
                                </div>
                                <p class="mt-1 whitespace-pre-line break-words text-sm text-gray-700" dir="auto">{{ $comment->body }}</p>
                            </div>
                        </li>
                    @empty
                        <li class="px-5 py-4 text-sm text-gray-500">{{ __('community.member.no_comments') }}</li>
                    @endforelse
                </ul>
                @if ($comments->hasPages())
                    <div class="border-t border-gray-100 px-5 py-3">{{ $comments->fragment('comments')->links() }}</div>
                @endif
            </section>
        </div>

        <aside class="side-layout-side space-y-4">
            <section class="member-card p-5" aria-labelledby="stats-title">
                <h2 id="stats-title" class="flex items-center gap-2 text-sm font-semibold text-gray-900"><span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-brand-800 to-brand-500 text-white" aria-hidden="true">@svg('lucide-activity', 'h-4 w-4', ['aria-hidden' => 'true'])</span>{{ __('community.member.activity') }}</h2>
                <dl class="mt-3 grid grid-cols-2 gap-3 text-center">
                    @foreach (['thread_count' => ['messages-square', 'from-brand-700 to-brand-500'], 'replies' => ['message-circle', 'from-brand-600 to-accent'], 'helpful' => ['thumbs-up', 'from-brand-800 to-brand-500'], 'answers' => ['badge-check', 'from-brand-600 to-accent']] as $stat => [$icon, $tone])
                        <div class="rounded-2xl bg-cream px-2 py-3 ring-1 ring-gray-100">
                            <span class="mx-auto flex h-8 w-8 items-center justify-center rounded-lg bg-gradient-to-br {{ $tone }} text-white">@svg('lucide-'.$icon, 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                            <dd class="mt-1 font-display text-xl font-bold tabular-nums text-gray-900">{{ $number($activity[$stat]) }}</dd>
                            <dt class="text-xs text-gray-500">{{ __("community.member.stats.{$stat}") }}</dt>
                        </div>
                    @endforeach
                </dl>
            </section>

            @if ($showDetails)
                @php($details = array_filter([
                    'headline' => $profile->headline,
                    'company' => $profile->company,
                    'city' => collect([$profile->city, $profile->country_code])->filter()->implode(', ') ?: null,
                ]))
                @if ($details !== [])
                    <section class="member-card p-5" aria-labelledby="details-title">
                        <h2 id="details-title" class="flex items-center gap-2 text-sm font-semibold text-gray-900"><span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-brand-800 to-brand-500 text-white" aria-hidden="true">@svg('lucide-briefcase', 'h-4 w-4', ['aria-hidden' => 'true'])</span>{{ __('account.member.work') }}</h2>
                        <dl class="mt-3 space-y-2 text-sm">
                            @foreach ($details as $label => $value)
                                <div><dt class="text-xs text-gray-500">{{ __('account.member.'.$label) }}</dt><dd class="font-medium text-gray-900">{{ $value }}</dd></div>
                            @endforeach
                        </dl>
                    </section>
                @endif
            @endif
        </aside>
    </div>
</x-layouts.public>
