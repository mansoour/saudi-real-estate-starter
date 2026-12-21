<x-layouts.admin :title="__('admin.blog.title')">
    @include('admin.blog._tabs')

    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-2xl text-sm text-gray-600">{{ __('admin.blog.intro') }}</p>
        <a href="{{ route('admin.blog.create') }}" class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-on-primary hover:bg-brand-700">@svg('lucide-plus', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('admin.blog.new') }}</a>
    </div>

    @if (session('status') && Lang::has('admin.blog.status.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.blog.status.'.session('status'), ['count' => session('count', 0)]) }}</p>
    @endif

    {{-- Publishing the drafted articles a few a day (Settings → Blog). --}}
    <div @class(['mt-4 flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border px-4 py-3 text-sm', 'border-green-200 bg-green-50 text-green-900' => $autoPublish['enabled'], 'border-gray-200 bg-white text-gray-700' => ! $autoPublish['enabled']]) data-test="auto-publish">
        <span class="flex items-center gap-2 font-medium">@svg($autoPublish['enabled'] ? 'lucide-calendar-check' : 'lucide-calendar-off', 'h-4 w-4', ['aria-hidden' => 'true']) {{ $autoPublish['enabled'] ? __('admin.blog.auto_publish.on', ['per_day' => $autoPublish['per_day']]) : __('admin.blog.auto_publish.off') }}</span>
        <span>{{ __('admin.blog.auto_publish.waiting', ['count' => $autoPublish['waiting'], 'today' => $autoPublish['today']]) }}</span>
        <a href="{{ route('admin.settings.edit') }}#settings-blog" class="ms-auto text-brand-700 underline">{{ __('admin.blog.auto_publish.settings') }}</a>
    </div>

    <form method="GET" class="mt-4 flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 bg-white p-3 text-sm">
        <div>
            <x-input-label for="q" :value="__('admin.blog.filters.search')" />
            <x-text-input id="q" name="q" :value="$filters['q'] ?? ''" class="mt-1 block w-56" />
        </div>
        <div>
            <x-input-label for="status" :value="__('admin.blog.fields.status')" />
            <select id="status" name="status" class="mt-1 block rounded-md border-gray-300 text-sm shadow-sm">
                <option value="">{{ __('admin.blog.filters.all') }}</option>
                @foreach (\App\Models\Post::STATUSES as $option)
                    <option value="{{ $option }}" @selected(($filters['status'] ?? null) === $option)>{{ __("admin.blog.statuses.{$option}") }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label for="category" :value="__('admin.blog.fields.category')" />
            <select id="category" name="category" class="mt-1 block rounded-md border-gray-300 text-sm shadow-sm">
                <option value="">{{ __('admin.blog.filters.all') }}</option>
                @foreach ($categories as $option)
                    <option value="{{ $option->id }}" @selected((int) ($filters['category'] ?? 0) === $option->id)>{{ $option->localized('name') }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label for="source" :value="__('admin.blog.fields.source')" />
            <select id="source" name="source" class="mt-1 block rounded-md border-gray-300 text-sm shadow-sm">
                <option value="">{{ __('admin.blog.filters.all') }}</option>
                @foreach (\App\Models\Post::SOURCES as $option)
                    <option value="{{ $option }}" @selected(($filters['source'] ?? null) === $option)>{{ __("admin.blog.sources.{$option}") }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="rounded-md bg-primary px-3 py-2 font-medium text-on-primary">{{ __('admin.blog.filters.apply') }}</button>
    </form>

    @if ($posts->isEmpty())
        <p class="mt-6 rounded-lg border border-dashed border-gray-300 bg-white p-6 text-sm text-gray-500">{{ __('admin.blog.empty') }}</p>
    @else
        <form method="POST" action="{{ route('admin.blog.bulk') }}" class="mt-6" x-data="{ selected: [], all: @js($posts->pluck('id')->all()) }"
              @submit="if ($event.submitter?.value === 'delete' && ! confirm(@js(__('admin.blog.bulk.delete_confirm')))) { $event.preventDefault(); }">
            @csrf
            <div class="flex flex-wrap items-center gap-3 rounded-t-lg border border-b-0 border-gray-200 bg-gray-50 px-4 py-2 text-sm">
                <label class="flex items-center gap-2 font-medium text-gray-700">
                    <input type="checkbox" class="rounded border-gray-300" :checked="selected.length === all.length" :indeterminate="selected.length > 0 && selected.length < all.length"
                           @change="selected = $event.target.checked ? [...all] : []" data-test="select-all">
                    {{ __('admin.blog.bulk.select_all') }}
                </label>
                <span class="text-gray-500" x-show="selected.length" x-cloak x-text="@js(__('admin.blog.bulk.selected')).replace(':count', selected.length)"></span>
                <div class="ms-auto flex flex-wrap gap-2" x-show="selected.length" x-cloak>
                    <button type="submit" name="action" value="publish" class="rounded-md bg-green-600 px-3 py-1.5 font-medium text-white hover:bg-green-700">{{ __('admin.blog.bulk.publish') }}</button>
                    <button type="submit" name="action" value="draft" class="rounded-md bg-white px-3 py-1.5 font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">{{ __('admin.blog.bulk.draft') }}</button>
                    <button type="submit" name="action" value="delete" class="rounded-md bg-white px-3 py-1.5 font-medium text-red-700 ring-1 ring-gray-300 hover:bg-red-50">{{ __('admin.blog.bulk.delete') }}</button>
                    <button type="submit" formaction="{{ route('admin.blog.transfer.export') }}" class="inline-flex items-center gap-1.5 rounded-md bg-white px-3 py-1.5 font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50" data-test="bulk-export">@svg('lucide-download', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('admin.blog.bulk.export') }}</button>
                </div>
            </div>
            <ul class="divide-y divide-gray-100 overflow-hidden rounded-b-lg border border-gray-200 bg-white">
                @foreach ($posts as $post)
                    <li class="flex flex-wrap items-start gap-3 px-4 py-3" data-test="post-row">
                        <input type="checkbox" name="ids[]" value="{{ $post->id }}" x-model.number="selected" class="mt-1 rounded border-gray-300" aria-label="{{ __('admin.blog.bulk.select', ['title' => $post->title]) }}">
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('admin.blog.edit', $post) }}" class="font-medium text-gray-900 hover:text-brand-700" dir="auto">{{ $post->title }}</a>
                            <p class="mt-0.5 text-xs text-gray-500">
                                {{ $post->category?->localized('name') ?? __('admin.blog.no_category') }} · {{ __('admin.blog.sources.'.$post->source) }} · {{ strtoupper($post->locale) }}
                                @if ($post->focus_keyword)
                                    · <span dir="auto">{{ $post->focus_keyword }}</span>
                                @endif
                                · {{ __('admin.blog.views', ['count' => $post->views]) }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span @class(['rounded-full px-2 py-0.5 font-medium', 'bg-green-50 text-green-700' => $post->isPublished(), 'bg-amber-50 text-amber-800' => ! $post->isPublished()])>{{ $post->isPublished() ? __('admin.blog.statuses.published') : ($post->status === 'published' ? __('admin.blog.scheduled') : __('admin.blog.statuses.draft')) }}</span>
                            <a href="{{ $post->url() }}" target="_blank" rel="noopener" class="rounded-md px-2 py-1 text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('admin.blog.view') }}</a>
                            <a href="{{ route('admin.blog.edit', $post) }}" class="rounded-md px-2 py-1 text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('admin.common.edit') }}</a>
                            <button type="submit" form="studio-post-{{ $post->id }}" class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50" data-test="post-studio">@svg('lucide-megaphone', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('admin.blog.studio') }}</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        </form>
        {{-- Each post's "social media post" button sends one of these (forms cannot sit inside the bulk form). --}}
        @foreach ($posts as $post)
            <form id="studio-post-{{ $post->id }}" method="POST" action="{{ route('admin.studio.from-post', $post) }}" class="hidden">@csrf</form>
        @endforeach
        <div class="mt-4">{{ $posts->links() }}</div>
    @endif
</x-layouts.admin>
