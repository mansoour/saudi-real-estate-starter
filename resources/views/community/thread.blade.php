<x-layouts.public :title="$thread->title.' · '.__('community.title')">
    @php
        $crumbs = array_filter([
            $thread->category->parent?->localized('title') => $thread->category->parent ? route('community.categories.show', $thread->category->parent) : null,
            $thread->category->localized('title') => route('community.categories.show', $thread->category),
        ]);
        $number = fn (int $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale());
        // In search results the thread is described by the start of its first post.
        app(\App\Support\PageMeta::class)->describe($thread->firstPost?->excerpt());
    @endphp
    {{-- A discussion, its author and replies, and where it sits in the community. --}}
    <x-structured-data :items="[
        array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'DiscussionForumPosting',
            'headline' => $thread->title,
            'text' => $thread->firstPost?->excerpt(500),
            'url' => $thread->url(),
            'datePublished' => $thread->created_at?->toIso8601String(),
            'author' => $thread->author ? ['@type' => 'Person', 'name' => $thread->author->publicName()] : null,
            'interactionStatistic' => ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/CommentAction', 'userInteractionCount' => (int) $thread->replies_count],
        ]),
        \App\Support\StructuredData::breadcrumbs([
            [__('community.title'), route('community.index')],
            ...($thread->category->parent ? [[$thread->category->parent->localized('title'), route('community.categories.show', $thread->category->parent)]] : []),
            [$thread->category->localized('title'), route('community.categories.show', $thread->category)],
            [$thread->title, $thread->url()],
        ]),
    ]" />

    <x-community.header :title="$thread->title" :crumbs="$crumbs">
        <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-gray-600">
            <x-community.thread-prefix :thread="$thread" class="!me-0 !text-sm" />
            @if ($thread->is_pinned)
                <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800">@svg('lucide-pin', 'h-3 w-3', ['aria-hidden' => 'true']) {{ __('community.pinned') }}</span>
            @endif
            @if ($thread->is_locked)
                <span class="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700">@svg('lucide-lock', 'h-3 w-3', ['aria-hidden' => 'true']) {{ __('community.locked') }}</span>
            @endif
            @if ($thread->isAnswered())
                <span class="inline-flex items-center gap-1 rounded-full bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700">@svg('lucide-badge-check', 'h-3 w-3', ['aria-hidden' => 'true']) {{ __('community.answered') }}</span>
            @endif
            <span class="inline-flex items-center gap-1">@svg('lucide-user', 'h-4 w-4', ['aria-hidden' => 'true']) {{ $thread->author->publicName() }}</span>
            <span class="inline-flex items-center gap-1">@svg('lucide-message-circle', 'h-4 w-4', ['aria-hidden' => 'true']) {{ trans_choice('community.count.replies', $thread->replies_count, ['count' => $number($thread->replies_count)]) }}</span>
            <span class="inline-flex items-center gap-1" data-test="thread-views">@svg('lucide-eye', 'h-4 w-4', ['aria-hidden' => 'true']) {{ trans_choice('community.count.views', $thread->views_count, ['count' => $number($thread->views_count)]) }}</span>

            @auth
                <form method="POST" action="{{ route('community.threads.follow', $thread) }}" class="ms-auto">
                    @csrf
                    <button type="submit" class="public-heading-button public-heading-button--primary" aria-pressed="{{ $following ? 'true' : 'false' }}">
                        @svg($following ? 'lucide-bell-off' : 'lucide-bell', 'h-4 w-4', ['aria-hidden' => 'true'])
                        {{ $following ? __('community.unfollow') : __('community.follow') }}
                    </button>
                </form>
            @endauth
        </div>
    </x-community.header>

    <div class="mx-auto max-w-6xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @foreach (['thread-updated', 'post-deleted', 'post-reported'] as $status)
            @if (session('status') === $status)
                <p role="status" class="rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __("community.status.{$status}") }}</p>
            @endif
        @endforeach

        @if ($moderator)
            <section class="flex flex-wrap items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm" aria-label="{{ __('community.moderation.label') }}" data-test="moderation">
                <span class="inline-flex items-center gap-1 font-medium text-amber-900">@svg('lucide-shield', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('community.moderation.label') }}</span>
                @foreach (['is_pinned' => ['pin', 'unpin'], 'is_locked' => ['lock', 'unlock']] as $field => [$on, $off])
                    <form method="POST" action="{{ route('community.threads.moderate', $thread) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="{{ $field }}" value="{{ $thread->{$field} ? 0 : 1 }}">
                        <button type="submit" class="rounded-md bg-white px-3 py-1 font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">{{ __('community.moderation.'.($thread->{$field} ? $off : $on)) }}</button>
                    </form>
                @endforeach
                <form method="POST" action="{{ route('community.threads.moderate', $thread) }}" class="flex items-center gap-2">
                    @csrf
                    @method('PATCH')
                    <label for="move-category" class="text-gray-700">{{ __('community.moderation.move') }}</label>
                    <select id="move-category" name="category_id" class="rounded-md border-gray-300 py-1 text-sm">
                        @foreach ($moveTargets as $main)
                            @if ($main->children->isEmpty())
                                <option value="{{ $main->id }}" @selected($main->id === $thread->category_id)>{{ $main->localized('title') }}</option>
                            @else
                                {{-- A main category with sections only groups them: shown greyed out, not a choice. --}}
                                <optgroup label="{{ $main->localized('title') }}">
                                    @foreach ($main->children as $section)
                                        <option value="{{ $section->id }}" @selected($section->id === $thread->category_id)>{{ $section->localized('title') }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        @endforeach
                    </select>
                    <button type="submit" class="rounded-md bg-white px-3 py-1 font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">{{ __('community.moderation.move_submit') }}</button>
                    <x-input-error :messages="$errors->get('category_id')" class="w-full" />
                </form>
            </section>
        @endif

        @if ($accepted && ! $posts->getCollection()->contains('id', $accepted->id))
            <a href="{{ app(\App\Services\Community\ForumService::class)->postUrl($accepted) }}" class="flex items-center gap-3 rounded-xl border border-green-200 bg-green-50 p-4 text-sm text-green-900 hover:bg-green-100">
                @svg('lucide-badge-check', 'h-5 w-5 shrink-0', ['aria-hidden' => 'true'])
                <span><span class="font-semibold">{{ __('community.see_answer', ['name' => $accepted->author->publicName()]) }}</span> {{ $accepted->excerpt(120) }}</span>
            </a>
        @endif

        <div class="space-y-4">
            @foreach ($posts as $post)
                @include('community._post', [
                    'post' => $post,
                    'html' => $html[$post->id],
                    'voted' => in_array($post->id, $votedIds, true),
                    'position' => ($posts->currentPage() - 1) * $posts->perPage() + $loop->iteration,
                ])
            @endforeach
        </div>

        {{ $posts->links() }}

        {{-- Reply --}}
        <section id="reply" class="member-card scroll-mt-20" aria-labelledby="reply-title">
            <h2 id="reply-title" class="member-card-head"><span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-brand-600 to-accent text-white" aria-hidden="true">@svg('lucide-reply', 'h-4 w-4', ['aria-hidden' => 'true'])</span>{{ __('community.reply.title') }}</h2>
            <div class="p-5">
            @if ($canReply && ! $needsUsername)
                <form method="POST" action="{{ route('community.posts.store', $thread) }}" enctype="multipart/form-data" class="mt-3 space-y-3">
                    @csrf
                    <x-community.editor id="reply-body" :label="__('community.reply.title')" :value="old('body')" :rows="6" :draft-key="'community-reply-'.$thread->id" />
                    @if (app(\App\Billing\Entitlements::class)->allows(auth()->user(), 'community_pictures'))
                    <div>
                        <label for="images" class="text-sm font-medium text-gray-700">{{ __('community.images.label') }}</label>
                        <input id="images" name="images[]" type="file" multiple accept="image/png,image/jpeg,image/webp" class="mt-1 block text-sm">
                        <p class="mt-1 text-xs text-gray-500">{{ __('community.images.hint', ['count' => \App\Models\ForumAttachment::MAX_PER_POST, 'mb' => \App\Models\ForumAttachment::MAX_KB / 1024]) }}</p>
                        <x-input-error :messages="array_merge($errors->get('images'), $errors->get('images.*') ? array_merge(...array_values($errors->get('images.*'))) : [])" class="mt-1" />
                    </div>
                    @endif
                    <x-primary-button>{{ __('community.reply.submit') }}</x-primary-button>
                </form>
            @elseif ($needsUsername && $canReply)
                <p class="mt-2 text-sm text-gray-600">{{ __('community.reply.needs_username') }} <a href="{{ route('member-profile.edit') }}" class="font-medium text-brand-700 underline">{{ __('community.reply.set_username') }}</a></p>
            @elseif ($thread->is_locked)
                <p class="mt-2 inline-flex items-center gap-2 text-sm text-gray-600">@svg('lucide-lock', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('community.reply.locked') }}</p>
            @elseif (! auth()->check())
                <p class="mt-2 text-sm text-gray-600"><a href="{{ route('login') }}" class="font-medium text-brand-700 underline">{{ __('community.sign_in_to_post') }}</a></p>
            @elseif (! auth()->user()->hasVerifiedEmail())
                <p class="mt-2 text-sm text-gray-600">{{ __('community.reply.verify_email') }}</p>
            @else
                <p class="mt-2 text-sm text-gray-600">{{ __('community.reply.not_allowed') }}</p>
            @endif
            </div>
        </section>
    </div>
</x-layouts.public>
