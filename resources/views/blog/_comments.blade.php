{{-- A post's approved comments and, when comments are open, the form (members comment under their name; visitors give a name and email, never shown). --}}
@if ($commentsOpen || $comments->isNotEmpty())
    <section id="comments" aria-labelledby="comments-title" class="mt-12 scroll-mt-24" data-test="blog-comments">
        <h2 id="comments-title" class="flex items-center gap-2 font-display text-xl font-bold text-gray-900">
            @svg('lucide-message-circle', 'h-5 w-5 text-brand-600', ['aria-hidden' => 'true'])
            {{ trans_choice('blog.comments.title', $comments->count(), ['count' => $comments->count()]) }}
        </h2>

        @if (session('comment_status'))
            <p role="status" class="mt-4 rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800" data-test="comment-status">{{ __('blog.comments.'.session('comment_status')) }}</p>
        @endif

        @if ($comments->isNotEmpty())
            <ol class="mt-5 space-y-4">
                @foreach ($comments as $comment)
                    <li class="flex gap-3" data-test="comment">
                        @if ($photo = $comment->user?->avatarUrl())
                            <img src="{{ $photo }}" alt="{{ $comment->authorName() }}" width="36" height="36" loading="lazy" class="h-9 w-9 shrink-0 rounded-full object-cover">
                        @else
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-100 text-sm font-semibold text-brand-700" aria-hidden="true">{{ mb_substr($comment->authorName(), 0, 1) }}</span>
                        @endif
                        <div class="min-w-0 flex-1 rounded-2xl bg-gray-50 px-4 py-3">
                            <p class="text-sm">
                                <span class="font-semibold text-gray-900">{{ $comment->authorName() }}</span>
                                <time datetime="{{ $comment->created_at->toIso8601String() }}" class="ms-2 text-xs text-gray-500">{{ $comment->created_at->timezone(config('saas.business_timezone'))->translatedFormat('j F Y') }}</time>
                            </p>
                            <p class="mt-1 whitespace-pre-line text-gray-700" dir="auto">{{ $comment->body }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif

        @if ($commentsOpen)
            <form method="POST" action="{{ route('blog.comments.store', $post) }}" class="mt-6 space-y-4 rounded-2xl border border-gray-200 bg-white p-5 dark:bg-surface" data-test="comment-form">
                @csrf
                <h3 class="font-semibold text-gray-900">{{ __('blog.comments.add') }}</h3>
                @guest
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <x-input-label for="author_name" :value="__('blog.comments.name')" />
                            <x-text-input id="author_name" name="author_name" :value="old('author_name')" required maxlength="80" autocomplete="name" class="mt-1 block w-full" />
                            <x-input-error :messages="$errors->get('author_name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="author_email" :value="__('blog.comments.email')" />
                            <x-text-input id="author_email" name="author_email" type="email" :value="old('author_email')" required maxlength="255" autocomplete="email" dir="ltr" class="mt-1 block w-full" />
                            <p class="mt-1 text-xs text-gray-500">{{ __('blog.comments.email_hint') }}</p>
                            <x-input-error :messages="$errors->get('author_email')" class="mt-1" />
                        </div>
                    </div>
                @else
                    <p class="text-sm text-gray-600">{{ __('blog.comments.as', ['name' => auth()->user()->name]) }}</p>
                @endguest
                <div>
                    <x-input-label for="comment_body" :value="__('blog.comments.body')" />
                    <textarea id="comment_body" name="body" rows="4" required minlength="3" maxlength="2000" dir="auto" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500">{{ old('body') }}</textarea>
                    <x-input-error :messages="$errors->get('body')" class="mt-1" />
                </div>
                {{-- Left empty by people; bots that fill in every field are refused. --}}
                <div class="hidden" aria-hidden="true">
                    <label for="website">{{ __('blog.comments.website') }}</label>
                    <input id="website" type="text" name="website" tabindex="-1" autocomplete="off">
                </div>
                <x-recaptcha form="comment" />
                <x-primary-button>{{ __('blog.comments.submit') }}</x-primary-button>
            </form>
        @endif
    </section>
@endif
