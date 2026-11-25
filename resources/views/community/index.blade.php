<x-layouts.public :title="__('community.title')">
    @php($number = fn (int $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale()))

    <x-community.header page="community" :title="__('community.title')" :intro="__('community.intro')" :new-thread-url="$canStart ? route('community.threads.create') : null" />

    <div class="mx-auto grid max-w-6xl items-start gap-6 px-4 py-10 sm:px-6 lg:grid-cols-[minmax(0,1fr)_18rem] lg:gap-8 lg:px-8">
        {{-- On phones the side column (numbers, latest activity, rules) comes after all the categories. --}}
        <div class="min-w-0 space-y-6">
            @forelse ($tree as $main)
                <section class="member-card" aria-labelledby="category-{{ $main->id }}" data-test="category-{{ $main->slug }}">
                    <div class="flex items-center gap-4 bg-gradient-to-r from-brand-800 via-brand-700 to-brand-600 p-5 text-white sm:p-6">
                        <x-community.category-icon :category="$main" tone="bg-accent text-brand-900" />
                        <div class="min-w-0 flex-1">
                            <h2 id="category-{{ $main->id }}" class="text-lg font-bold text-white">
                                <a href="{{ route('community.categories.show', $main) }}" class="hover:text-accent">{{ $main->localized('title') }}</a>
                                @if ($main->is_locked)
                                    <span class="ms-1 align-middle text-white/60" title="{{ __('community.locked') }}">@svg('lucide-lock', 'inline h-4 w-4', ['aria-hidden' => 'true'])</span>
                                @endif
                            </h2>
                            @if ($main->localized('description'))
                                <p class="mt-1 text-sm text-white/75">{{ $main->localized('description') }}</p>
                            @endif
                        </div>
                    </div>

                    <ul class="divide-y divide-gray-100">
                        {{-- A main category without sections lists itself, so its threads stay reachable. --}}
                        @foreach ($main->children->isEmpty() ? [$main] : $main->children as $child)
                            @php($last = $child->last_thread_id ? ($lastThreads[$child->last_thread_id] ?? null) : null)
                            <li class="grid gap-3 px-5 py-4 transition hover:bg-cream/70 sm:grid-cols-[1fr_8rem_14rem] sm:items-center">
                                <div class="flex min-w-0 items-start gap-3">
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br {{ ['from-brand-700 to-brand-500', 'from-brand-600 to-accent', 'from-brand-800 to-brand-500', 'from-brand-600 to-accent', 'from-brand-800 to-brand-500', 'from-brand-800 to-brand-500'][$loop->index % 6] }} text-white shadow-sm" aria-hidden="true">@svg('lucide-'.($child->icon ?: 'message-circle'), 'h-5 w-5')</span>
                                    <div class="min-w-0">
                                        <a href="{{ route('community.categories.show', $child) }}" class="font-semibold text-gray-900 hover:text-brand-700">{{ $child->localized('title') }}</a>
                                        @if ($child->localized('description'))
                                            <p class="text-sm text-gray-500">{{ $child->localized('description') }}</p>
                                        @endif
                                    </div>
                                </div>
                                <dl class="flex flex-wrap gap-1.5 text-xs text-brand-800 sm:flex-col sm:items-end">
                                    <div class="rounded-full bg-brand-50 px-2 py-0.5"><dt class="sr-only">{{ __('community.threads') }}</dt><dd>{{ trans_choice('community.count.threads', $child->threads_count, ['count' => $number($child->threads_count)]) }}</dd></div>
                                    <div class="rounded-full bg-brand-100/50 px-2 py-0.5"><dt class="sr-only">{{ __('community.replies') }}</dt><dd>{{ trans_choice('community.count.replies', max(0, $child->posts_count - $child->threads_count), ['count' => $number(max(0, $child->posts_count - $child->threads_count))]) }}</dd></div>
                                </dl>
                                <div class="min-w-0 text-sm">
                                    @if ($last)
                                        <a href="{{ $last->url() }}" class="block truncate font-medium text-gray-800 hover:text-brand-700" dir="auto">{{ $last->title }}</a>
                                        <span class="text-xs text-gray-500">{{ $last->lastPoster?->publicName() }} · <time datetime="{{ $last->last_post_at?->toIso8601String() }}">{{ $last->last_post_at?->locale(app()->getLocale())->diffForHumans() }}</time></span>
                                    @else
                                        <span class="text-xs text-gray-400">{{ __('community.no_threads_yet') }}</span>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @empty
                <p class="rounded-lg border border-gray-200 bg-white p-6 text-sm text-gray-500">{{ __('community.no_categories') }}</p>
            @endforelse
        </div>

        <aside class="space-y-6 lg:sticky lg:top-24" aria-label="{{ __('community.sidebar') }}">
            <section class="member-card p-5" aria-labelledby="community-stats">
                <h2 id="community-stats" class="flex items-center gap-2 text-sm font-semibold text-gray-900"><span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-brand-800 to-brand-500 text-white" aria-hidden="true">@svg('lucide-chart-column', 'h-4 w-4', ['aria-hidden' => 'true'])</span>{{ __('community.stats.title') }}</h2>
                <dl class="mt-3 grid grid-cols-3 gap-2 text-center" data-test="community-stats">
                    @foreach (['threads' => ['messages-square', 'from-brand-700 to-brand-500'], 'replies' => ['message-circle', 'from-brand-600 to-accent'], 'members' => ['users', 'from-brand-600 to-accent']] as $stat => [$icon, $tone])
                        <div class="rounded-2xl bg-cream px-2 py-3 ring-1 ring-gray-100">
                            <span class="mx-auto flex h-8 w-8 items-center justify-center rounded-lg bg-gradient-to-br {{ $tone }} text-white">@svg('lucide-'.$icon, 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                            <dd class="mt-1 font-display text-lg font-bold text-gray-900 tabular-nums">{{ $number($stats[$stat]) }}</dd>
                            <dt class="text-xs text-gray-500">{{ __("community.stats.{$stat}") }}</dt>
                        </div>
                    @endforeach
                </dl>
            </section>

            <x-community.online />

            <section class="member-card" aria-labelledby="community-recent">
                <h2 id="community-recent" class="member-card-head"><span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-brand-600 to-accent text-white" aria-hidden="true">@svg('lucide-clock', 'h-4 w-4', ['aria-hidden' => 'true'])</span>{{ __('community.recent') }}</h2>
                <ul class="space-y-3 p-5">
                    @forelse ($recent as $thread)
                        <li class="flex gap-3">
                            <x-avatar :user="$thread->author" size="h-8 w-8" text="text-xs" />
                            <div class="min-w-0 text-sm">
                                <a href="{{ $thread->url() }}" class="line-clamp-2 font-medium text-gray-800 hover:text-brand-700">{{ $thread->title }}</a>
                                <span class="text-xs text-gray-500">{{ $thread->category->localized('title') }} · {{ $thread->last_post_at?->locale(app()->getLocale())->diffForHumans() }}</span>
                            </div>
                        </li>
                    @empty
                        <li class="text-sm text-gray-500">{{ __('community.no_threads_yet') }}</li>
                    @endforelse
                </ul>
            </section>

            <section class="rounded-3xl border border-brand-300 bg-gradient-to-br from-brand-100/50 to-cream p-5 text-sm" aria-labelledby="community-rules">
                <h2 id="community-rules" class="flex items-center gap-2 font-semibold text-brand-900">@svg('lucide-heart-handshake', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('community.rules.title') }}</h2>
                <ul class="mt-2 list-disc space-y-1 ps-5 text-brand-900">
                    @foreach (['kind', 'private', 'search'] as $rule)
                        <li>{{ __("community.rules.{$rule}") }}</li>
                    @endforeach
                </ul>
            </section>
        </aside>
    </div>
</x-layouts.public>
