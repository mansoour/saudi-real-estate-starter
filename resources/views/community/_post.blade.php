@php
    $author = $post->author;
    $profile = $author->memberProfile;
    $stats = $authorStats[$author->id] ?? ['replies' => 0, 'helpful' => 0, 'answers' => 0];
    $isAccepted = $thread->accepted_post_id === $post->id;
    $user = auth()->user();
    $number = fn (int $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale());
@endphp
<article id="post-{{ $post->id }}" @class([
    'scroll-mt-24 overflow-hidden rounded-3xl border bg-white shadow-sm dark:bg-surface',
    'border-green-300 ring-1 ring-green-200' => $isAccepted,
    'border-gray-200' => ! $isAccepted,
]) data-test="post">
    <div class="grid md:grid-cols-[13rem_minmax(0,1fr)]">
        {{-- Author --}}
        {{-- The author on the dark green of the member profile. --}}
        <aside class="flex gap-3 bg-gradient-to-b from-brand-800 to-brand-700 p-5 text-white md:flex-col" aria-label="{{ __('community.post.author') }}">
            <x-avatar :user="$author" size="h-12 w-12 md:h-16 md:w-16" text="text-lg" class="shrink-0 ring-2 ring-accent" />
            <div class="min-w-0 text-sm">
                @if ($profile?->username)
                    <a href="{{ route('community.members.show', $profile->username) }}" class="font-semibold text-white hover:text-accent">{{ $author->publicName() }}</a>
                    <span class="block text-xs text-white/60" dir="ltr">{{ '@'.$profile->username }}</span>
                @else
                    <span class="font-semibold text-white">{{ $author->publicName() }}</span>
                @endif
                <div class="mt-1 flex flex-wrap gap-1">
                    @if ($author->roles->isNotEmpty())
                        <span class="inline-flex items-center gap-1 rounded-full bg-accent px-2 py-0.5 text-[11px] font-semibold text-brand-900">@svg('lucide-shield-check', 'h-3 w-3', ['aria-hidden' => 'true']) {{ __('community.post.team') }}</span>
                    @endif
                    @if ($author->id === $thread->user_id)
                        <span class="rounded-full bg-white/15 px-2 py-0.5 text-[11px] font-medium text-white ring-1 ring-white/25">{{ __('community.post.starter') }}</span>
                    @endif
                    @if ($profile?->headline && $profile->detailsVisibleTo($user))
                        <span class="rounded-full bg-white/15 px-2 py-0.5 text-[11px] font-medium text-white ring-1 ring-white/25">{{ $profile->headline }}</span>
                    @endif
                </div>
                <dl class="mt-3 hidden space-y-0.5 border-t border-white/15 pt-2 text-xs text-white/70 md:block">
                    <div class="flex justify-between gap-2"><dt>{{ __('community.replies') }}</dt><dd class="tabular-nums">{{ $number($stats['replies']) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt>{{ __('community.post.helpful_received') }}</dt><dd class="tabular-nums">{{ $number($stats['helpful']) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt>{{ __('community.post.answers') }}</dt><dd class="tabular-nums">{{ $number($stats['answers']) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt>{{ __('community.member.joined') }}</dt><dd>{{ $author->created_at->translatedFormat('M Y') }}</dd></div>
                </dl>
            </div>
        </aside>

        {{-- Body --}}
        <div class="flex min-w-0 flex-col">
            <header class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 bg-cream px-5 py-2 text-xs text-gray-500">
                <span>
                    <time datetime="{{ $post->created_at->toIso8601String() }}" title="{{ $post->created_at->timezone(config('saas.business_timezone'))->translatedFormat('j F Y, H:i') }}">{{ $post->created_at->locale(app()->getLocale())->diffForHumans() }}</time>
                    @if ($post->edited_at)
                        · <span title="{{ $post->edited_at->timezone(config('saas.business_timezone'))->translatedFormat('j F Y, H:i') }}">{{ $post->edited_by && $post->edited_by !== $post->user_id ? __('community.post.edited_by_moderator') : __('community.post.edited') }}</span>
                    @endif
                </span>
                <span class="flex items-center gap-2">
                    @if ($isAccepted)
                        <span class="inline-flex items-center gap-1 font-medium text-green-700" data-test="accepted">@svg('lucide-badge-check', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('community.post.accepted') }}</span>
                    @endif
                    <a href="#post-{{ $post->id }}" class="hover:text-gray-700" aria-label="{{ __('community.post.link') }}">#{{ $number($position) }}</a>
                </span>
            </header>

            <div class="prose prose-sm max-w-none flex-1 break-words px-5 py-4 dark:prose-invert prose-a:text-brand-700 [&_.mention]:font-medium [&_.mention]:no-underline">
                {!! $html !!}
            </div>

            @if ($post->attachments->isNotEmpty())
                <ul class="grid grid-cols-2 gap-2 px-5 pb-4 sm:grid-cols-4" data-test="attachments">
                    @foreach ($post->attachments as $attachment)
                        <li>
                            <a href="{{ $attachment->url() }}" target="_blank" rel="noopener" class="block overflow-hidden rounded-lg border border-gray-200 hover:opacity-90">
                                <img src="{{ $attachment->url() }}" alt="{{ __('community.images.alt', ['number' => $loop->iteration]) }}" loading="lazy" class="aspect-square w-full object-cover">
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif

            <footer class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-gray-100 px-5 py-2 text-sm">
                {{-- Helpful --}}
                @if ($user && $user->id !== $post->user_id)
                    <form method="POST" action="{{ route('community.posts.helpful', $post) }}">
                        @csrf
                        <button type="submit" @class([
                            'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1',
                            'bg-brand-50 font-medium text-brand-700' => $voted,
                            'text-gray-600 hover:bg-gray-100' => ! $voted,
                        ]) aria-pressed="{{ $voted ? 'true' : 'false' }}" data-test="helpful">
                            @svg('lucide-thumbs-up', 'h-4 w-4', ['aria-hidden' => 'true'])
                            {{ __('community.post.helpful') }}
                            <span class="tabular-nums">{{ $number($post->helpful_count) }}</span>
                        </button>
                    </form>
                @else
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-gray-500">
                        @svg('lucide-thumbs-up', 'h-4 w-4', ['aria-hidden' => 'true'])
                        <span class="sr-only">{{ __('community.post.helpful') }}</span>
                        <span class="tabular-nums">{{ $number($post->helpful_count) }}</span>
                    </span>
                @endif

                @if ($canReply)
                    <a href="#reply" class="inline-flex items-center gap-1 text-gray-600 hover:text-gray-900"
                       @if ($profile?->username) data-mention="{{ '@'.$profile->username }}" onclick="var b=document.getElementById('reply-body');if(b){b.value+=(b.value?'\n\n':'')+this.dataset.mention+' ';b.focus();}" @endif>
                        @svg('lucide-reply', 'h-4 w-4 rtl:-scale-x-100', ['aria-hidden' => 'true']) {{ __('community.post.reply') }}
                    </a>
                @endif

                @if (! $post->is_first && $access->canAccept($user, $thread))
                    <form method="POST" action="{{ route('community.posts.accept', $post) }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-1 text-gray-600 hover:text-green-700">
                            @svg('lucide-badge-check', 'h-4 w-4', ['aria-hidden' => 'true']) {{ $isAccepted ? __('community.post.unaccept') : __('community.post.accept') }}
                        </button>
                    </form>
                @endif

                <span class="ms-auto flex flex-wrap items-center gap-3">
                    @if ($access->canEdit($user, $post))
                        <a href="{{ route('community.posts.edit', $post) }}" class="inline-flex items-center gap-1 text-gray-500 hover:text-gray-900">@svg('lucide-pencil', 'h-3.5 w-3.5', ['aria-hidden' => 'true']) {{ __('community.post.edit') }}</a>
                    @endif
                    @if ($access->canDelete($user, $post))
                        <form method="POST" action="{{ route('community.posts.destroy', $post) }}" onsubmit="return confirm(@js($post->is_first ? __('community.post.delete_thread_confirm') : __('community.post.delete_confirm')))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="inline-flex items-center gap-1 text-gray-500 hover:text-red-700">@svg('lucide-trash-2', 'h-3.5 w-3.5', ['aria-hidden' => 'true']) {{ __('community.post.delete') }}</button>
                        </form>
                    @endif
                    @if ($user && $user->id !== $post->user_id)
                        <details class="relative">
                            <summary class="inline-flex cursor-pointer list-none items-center gap-1 text-gray-500 hover:text-gray-900">@svg('lucide-flag', 'h-3.5 w-3.5', ['aria-hidden' => 'true']) {{ __('community.post.report') }}</summary>
                            <form method="POST" action="{{ route('community.posts.report', $post) }}" class="absolute end-0 z-20 mt-2 w-72 space-y-2 rounded-lg public-surface-card border border-gray-200 p-3 shadow-lg">
                                @csrf
                                <label for="report-reason-{{ $post->id }}" class="block text-xs font-medium text-gray-700">{{ __('community.report.reason') }}</label>
                                <select id="report-reason-{{ $post->id }}" name="reason" class="block w-full rounded-md border-gray-300 text-sm">
                                    @foreach (\App\Models\ForumReport::REASONS as $reason)
                                        <option value="{{ $reason }}">{{ __("community.report.reasons.{$reason}") }}</option>
                                    @endforeach
                                </select>
                                <label for="report-note-{{ $post->id }}" class="block text-xs font-medium text-gray-700">{{ __('community.report.note') }}</label>
                                <textarea id="report-note-{{ $post->id }}" name="note" rows="2" maxlength="500" class="block w-full rounded-md border-gray-300 text-sm"></textarea>
                                <button type="submit" class="rounded-md bg-red-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-red-700">{{ __('community.report.send') }}</button>
                            </form>
                        </details>
                    @endif
                </span>
            </footer>
        </div>
    </div>
</article>
