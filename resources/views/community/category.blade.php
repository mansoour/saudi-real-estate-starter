{{-- A sub-section is named with its section ("Questions · Help"): sub-sections of different sections may share names. --}}
<x-layouts.public :title="$category->localized('title').' · '.($category->parent ? $category->parent->localized('title') : __('community.title'))">
    @php
        $crumbs = $category->parent ? [$category->parent->localized('title') => route('community.categories.show', $category->parent)] : [];
        $number = fn (int $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale());
        // Sub-sections of different sections may share descriptions: each names its section in search results.
        if ($category->parent && filled($category->localized('description'))) {
            app(\App\Support\PageMeta::class)->describe($category->localized('description').' · '.$category->parent->localized('title'));
        }
    @endphp

    <x-community.header :title="$category->localized('title')" :intro="$category->localized('description')" :crumbs="$crumbs"
                        :new-thread-url="$canPost ? route('community.threads.create', ['category' => $category->slug]) : null">
        @if ($category->is_locked)
            <p class="mt-4 inline-flex items-center gap-2 rounded-md bg-gray-100 px-3 py-1.5 text-sm text-gray-700">@svg('lucide-lock', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('community.category_locked') }}</p>
        @elseif (! auth()->check())
            <p class="mt-4 text-sm text-gray-600"><a href="{{ route('login') }}" class="font-medium text-brand-700 underline">{{ __('community.sign_in_to_post') }}</a></p>
        @endif
    </x-community.header>

    <div class="mx-auto max-w-6xl space-y-8 px-4 py-10 sm:px-6 lg:px-8">
        @if (session('status') === 'thread-deleted')
            <p role="status" class="rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('community.status.thread-deleted') }}</p>
        @endif

        @if ($children->isNotEmpty())
            <section aria-labelledby="subcategories-title">
                <h2 id="subcategories-title" class="flex items-center gap-2 font-display text-lg font-bold text-gray-900"><span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-brand-800 to-brand-500 text-white" aria-hidden="true">@svg('lucide-folders', 'h-4 w-4', ['aria-hidden' => 'true'])</span>{{ __('community.subcategories') }}</h2>
                <ul class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($children as $child)
                        @php($last = $child->last_thread_id ? ($childLastThreads[$child->last_thread_id] ?? null) : null)
                        <li class="flex gap-3 rounded-3xl border border-gray-200 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md dark:bg-surface">
                            <x-community.category-icon :category="$child" size="h-10 w-10" :tone="['bg-gradient-to-br from-brand-700 to-brand-500 text-white', 'bg-gradient-to-br from-brand-600 to-accent text-white', 'bg-gradient-to-br from-brand-800 to-brand-500 text-white', 'bg-gradient-to-br from-brand-600 to-accent text-white', 'bg-gradient-to-br from-brand-800 to-brand-500 text-white', 'bg-gradient-to-br from-brand-800 to-brand-500 text-white'][$loop->index % 6]" />
                            <div class="min-w-0">
                                <a href="{{ route('community.categories.show', $child) }}" class="font-semibold text-gray-900 hover:text-brand-700">{{ $child->localized('title') }}</a>
                                <p class="text-xs text-gray-500">{{ trans_choice('community.count.threads', $child->threads_count, ['count' => $number($child->threads_count)]) }} · {{ trans_choice('community.count.replies', max(0, $child->posts_count - $child->threads_count), ['count' => $number(max(0, $child->posts_count - $child->threads_count))]) }}</p>
                                @if ($last)
                                    <a href="{{ $last->url() }}" class="mt-1 block truncate text-xs text-gray-600 hover:text-brand-700" dir="auto">{{ $last->title }}</a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($threads->total() > 0 || $children->isEmpty())
            <section aria-labelledby="threads-title">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="threads-title" class="flex items-center gap-2 font-display text-lg font-bold text-gray-900"><span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-brand-700 to-brand-500 text-white" aria-hidden="true">@svg('lucide-messages-square', 'h-4 w-4', ['aria-hidden' => 'true'])</span>{{ __('community.threads') }}</h2>
                    <nav aria-label="{{ __('community.sort.label') }}" class="flex flex-wrap gap-1 rounded-2xl bg-cream p-1 text-sm ring-1 ring-gray-200">
                        @foreach (\App\Http\Controllers\Community\CommunityController::SORTS as $option)
                            <a href="{{ route('community.categories.show', [$category, 'sort' => $option]) }}" @class([
                                'rounded-xl px-3 py-1.5 font-medium transition',
                                'bg-brand-800 text-white shadow-sm' => $sort === $option,
                                'text-gray-600 hover:bg-white' => $sort !== $option,
                            ]) @if ($sort === $option) aria-current="page" @endif>{{ __("community.sort.{$option}") }}</a>
                        @endforeach
                    </nav>
                </div>

                @if (count($labels) > 1 || $label)
                    {{-- The labels (or countries) used here: one shows only its threads. --}}
                    <nav aria-label="{{ __('community.labels.filter') }}" class="mt-3 flex flex-wrap gap-2 text-sm" data-test="label-filter">
                        @foreach ([null => __('community.labels.all')] + $labels as $key => $name)
                            <a href="{{ route('community.categories.show', array_filter([$category, 'sort' => $sort === 'latest' ? null : $sort, 'label' => $key ?: null])) }}" @class([
                                'rounded-full px-3 py-1 font-medium ring-1 transition',
                                'bg-brand-100 text-brand-900 ring-brand-300' => ($key ?: null) === $label,
                                'bg-white text-gray-600 ring-gray-200 hover:bg-gray-50' => ($key ?: null) !== $label,
                            ]) @if (($key ?: null) === $label) aria-current="page" @endif>{{ $name }}</a>
                        @endforeach
                    </nav>
                @endif

                @if ($threads->isEmpty())
                    <div class="mt-4 rounded-3xl border border-dashed border-brand-300 bg-brand-100/40 px-6 py-12 text-center">
                        <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-600 to-accent text-white">@svg('lucide-messages-square', 'h-6 w-6', ['aria-hidden' => 'true'])</span>
                        <p class="mt-3 text-sm text-gray-600">{{ $sort === 'unanswered' ? __('community.none_unanswered') : __('community.be_first') }}</p>
                    </div>
                @else
                    <ul class="member-card mt-4 divide-y divide-gray-100">
                        @foreach ($threads as $thread)
                            @include('community._thread-row', ['thread' => $thread])
                        @endforeach
                    </ul>
                    <div class="mt-4">{{ $threads->links() }}</div>
                @endif
            </section>
        @endif
    </div>
</x-layouts.public>
