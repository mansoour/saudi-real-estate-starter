@php($number = fn (int $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale()))
<li class="grid gap-4 px-6 py-5 transition-colors hover:bg-brand-50/50 sm:grid-cols-[minmax(0,1fr)_8rem_12rem] sm:items-center" data-test="thread-row">
    <div class="flex min-w-0 gap-3">
        <x-avatar :user="$thread->author" size="h-10 w-10" />
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-1.5">
                @if ($thread->is_pinned)
                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800">@svg('lucide-pin', 'h-3 w-3', ['aria-hidden' => 'true']) {{ __('community.pinned') }}</span>
                @endif
                @if ($thread->is_locked)
                    <span class="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700">@svg('lucide-lock', 'h-3 w-3', ['aria-hidden' => 'true']) {{ __('community.locked') }}</span>
                @endif
                @if ($thread->isAnswered())
                    <span class="inline-flex items-center gap-1 rounded-full bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700">@svg('lucide-badge-check', 'h-3 w-3', ['aria-hidden' => 'true']) {{ __('community.answered') }}</span>
                @endif
                <x-community.thread-prefix :thread="$thread" /><a href="{{ $thread->url() }}" class="font-medium text-gray-900 hover:text-brand-700">{{ $thread->title }}</a>
            </div>
            <p class="mt-0.5 text-xs text-gray-500">
                {{ $thread->author->publicName() }}
                · <time datetime="{{ $thread->created_at->toIso8601String() }}">{{ $thread->created_at->locale(app()->getLocale())->diffForHumans() }}</time>
                @isset($showCategory)
                    · <a href="{{ route('community.categories.show', $thread->category) }}" class="hover:text-gray-700">{{ $thread->category->localized('title') }}</a>
                @endisset
            </p>
        </div>
    </div>
    <dl class="flex gap-4 text-xs text-gray-500 sm:justify-end">
        <div class="flex items-center gap-1" title="{{ __('community.replies') }}">
            <dt>@svg('lucide-message-circle', 'h-3.5 w-3.5', ['aria-hidden' => 'true'])<span class="sr-only">{{ __('community.replies') }}</span></dt>
            <dd class="tabular-nums">{{ $number($thread->replies_count) }}</dd>
        </div>
        <div class="flex items-center gap-1" title="{{ __('community.views') }}">
            <dt>@svg('lucide-eye', 'h-3.5 w-3.5', ['aria-hidden' => 'true'])<span class="sr-only">{{ __('community.views') }}</span></dt>
            <dd class="tabular-nums" data-test="views">{{ $number($thread->views_count) }}</dd>
        </div>
    </dl>
    <div class="flex items-center gap-2 text-xs text-gray-500 sm:justify-end">
        @if ($thread->lastPoster)
            <x-avatar :user="$thread->lastPoster" size="h-6 w-6" text="text-[10px]" />
            <span class="min-w-0">
                <span class="block truncate text-gray-700" dir="auto">{{ $thread->lastPoster->publicName() }}</span>
                <time datetime="{{ $thread->last_post_at?->toIso8601String() }}">{{ $thread->last_post_at?->locale(app()->getLocale())->diffForHumans() }}</time>
            </span>
        @endif
    </div>
</li>
