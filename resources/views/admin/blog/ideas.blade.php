{{-- Admin → Blog → Article ideas: topics, AI writing their articles, and when they go live. --}}
<x-layouts.admin :title="__('admin.blog.title')">
    @include('admin.blog._tabs')

    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-2xl text-sm text-gray-600">{{ __('blog_ideas.intro') }}</p>
        <form method="POST" action="{{ route('admin.blog.ideas.find') }}" x-data="{ busy: false }" @submit="busy = true">
            @csrf
            <button type="submit" :disabled="busy" class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-on-primary hover:bg-brand-700 disabled:opacity-70" data-test="ideas-find">
                <span x-show="! busy">@svg('lucide-sparkles', 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                <span x-show="busy" x-cloak>@svg('lucide-loader-circle', 'h-4 w-4 animate-spin', ['aria-hidden' => 'true'])</span>
                <span x-text="busy ? @js(__('blog_ideas.finding')) : @js(__('blog_ideas.find'))">{{ __('blog_ideas.find') }}</span>
            </button>
            <div x-show="busy" x-cloak class="mt-1 h-1 overflow-hidden rounded-full bg-brand-100" role="progressbar" aria-label="{{ __('blog_ideas.finding') }}"><div class="studio-progress h-full w-1/3 rounded-full bg-brand-600"></div></div>
        </form>
    </div>

    @if (session('status') && Lang::has('blog_ideas.status.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ trans_choice('blog_ideas.status.'.session('status'), (int) session('found', 0), ['count' => (int) session('found', 0)]) }}</p>
    @endif
    @unless ($aiAvailable)
        <p class="mt-4 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800">{{ __('blog_ideas.ai_off') }}</p>
    @endunless
    @if ($writing)
        {{-- While AI writes, the page looks again every 15 seconds. --}}
        <div x-data x-init="setTimeout(() => window.location.reload(), 15000)"></div>
    @endif

    <nav class="mt-6 flex flex-wrap gap-2 text-sm" aria-label="{{ __('blog_ideas.filter') }}" data-test="ideas-statuses">
        <a href="{{ route('admin.blog.ideas.index', array_filter(['kind' => $filters['kind']])) }}" @class(['rounded-full px-3 py-1 font-medium', 'bg-brand-600 text-on-primary' => $filters['status'] === null, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $filters['status'] !== null])>{{ __('blog_ideas.to_do') }}</a>
        @foreach (\App\Models\BlogIdea::STATUSES as $status)
            <a href="{{ route('admin.blog.ideas.index', array_filter(['status' => $status, 'kind' => $filters['kind']])) }}" @class(['rounded-full px-3 py-1 font-medium', 'bg-brand-600 text-on-primary' => $filters['status'] === $status, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $filters['status'] !== $status])>{{ __('blog_ideas.statuses.'.$status) }} <span class="tabular-nums opacity-70">{{ $counts[$status] ?? 0 }}</span></a>
        @endforeach
        <form method="GET" action="{{ route('admin.blog.ideas.index') }}" class="ms-auto">
            @if ($filters['status'])<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
            <label for="ideas-kind" class="sr-only">{{ __('blog_ideas.kind') }}</label>
            <select id="ideas-kind" name="kind" onchange="this.form.submit()" class="rounded-md border-gray-300 py-1 text-sm">
                <option value="">{{ __('blog_ideas.any_kind') }}</option>
                @foreach (\App\Models\BlogIdea::KINDS as $kind)
                    <option value="{{ $kind }}" @selected($filters['kind'] === $kind)>{{ __('blog_ideas.kinds.'.$kind) }}</option>
                @endforeach
            </select>
        </form>
    </nav>

    {{-- A topic of staff's own. --}}
    <details class="mt-4 rounded-xl border border-gray-200 bg-white">
        <summary class="cursor-pointer px-4 py-3 text-sm font-semibold">@svg('lucide-plus', 'me-1 inline h-4 w-4', ['aria-hidden' => 'true']){{ __('blog_ideas.add') }}</summary>
        <form method="POST" action="{{ route('admin.blog.ideas.store') }}" class="grid gap-3 border-t border-gray-100 p-4">
            @csrf
            <div>
                <x-input-label for="idea-label" :value="__('blog_ideas.label')" />
                <x-text-input id="idea-label" name="label" required maxlength="250" class="mt-1 block w-full" :value="old('label')" dir="auto" />
                <x-input-error :messages="$errors->get('label')" />
            </div>
            <div>
                <x-input-label for="idea-notes" :value="__('blog_ideas.notes')" />
                <textarea id="idea-notes" name="notes" rows="3" maxlength="2000" class="mt-1 block w-full rounded-md border-gray-300 text-sm" dir="auto" aria-describedby="idea-notes-hint">{{ old('notes') }}</textarea>
                <p id="idea-notes-hint" class="mt-1 text-xs text-gray-500">{{ __('blog_ideas.notes_hint') }}</p>
            </div>
            <div><x-primary-button>{{ __('blog_ideas.add_button') }}</x-primary-button></div>
        </form>
    </details>

    @if ($ideas->isEmpty())
        <p class="mt-6 rounded-lg border border-dashed border-gray-300 bg-white p-6 text-sm text-gray-500">{{ __('blog_ideas.empty') }}</p>
    @else
        {{-- Several at once: the boxes below belong to this form. --}}
        <form id="ideas-bulk" method="POST" action="{{ route('admin.blog.ideas.bulk') }}" x-data="{ selected: [], all: @js($ideas->pluck('id')) }"
              class="mt-4 flex flex-wrap items-center gap-2 rounded-t-lg border border-gray-200 bg-gray-50 px-4 py-2 text-sm" @change.window="if ($event.target.matches('[data-idea-box]')) selected = [...document.querySelectorAll('[data-idea-box]:checked')].map((box) => Number(box.value))">
            @csrf
            <label class="flex items-center gap-2"><input type="checkbox" class="rounded border-gray-300" @change="document.querySelectorAll('[data-idea-box]').forEach((box) => box.checked = $event.target.checked); selected = $event.target.checked ? [...all] : []"> {{ __('blog_ideas.select_all') }}</label>
            <span x-show="selected.length" x-cloak class="text-gray-600" x-text="@js(__('blog_ideas.selected', ['count' => '__N__'])).replace('__N__', selected.length)"></span>
            <div class="ms-auto flex flex-wrap gap-2" x-show="selected.length" x-cloak>
                @foreach (['write' => 'lucide-pen-line', 'dismiss' => 'lucide-archive', 'restore' => 'lucide-archive-restore'] as $action => $icon)
                    <button type="submit" name="action" value="{{ $action }}" class="inline-flex items-center gap-1.5 rounded-md bg-white px-3 py-1.5 font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50" data-test="ideas-bulk-{{ $action }}">@svg($icon, 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('blog_ideas.bulk.'.$action) }}</button>
                @endforeach
            </div>
        </form>
        <ul class="divide-y divide-gray-100 rounded-b-lg border border-t-0 border-gray-200 bg-white">
            @foreach ($ideas as $idea)
                <li class="px-4 py-3" data-test="blog-idea">
                    <div class="flex flex-wrap items-start gap-3">
                        <input type="checkbox" form="ideas-bulk" name="ids[]" value="{{ $idea->id }}" data-idea-box class="mt-1 rounded border-gray-300" aria-label="{{ __('blog_ideas.select', ['label' => $idea->label]) }}">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2 text-sm">
                                <span class="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-800">{{ __('blog_ideas.kinds.'.$idea->kind) }}</span>
                                <span class="font-semibold text-gray-900" dir="auto">{{ $idea->post?->title ?? $idea->label }}</span>
                            </div>
                            @if ($idea->notes)<p class="mt-1 text-xs text-gray-500" dir="auto">{{ $idea->notes }}</p>@endif
                            @if ($idea->error)
                                <p class="mt-1 text-xs text-red-700">{{ Lang::has('blog_ideas.errors.'.$idea->error) ? __('blog_ideas.errors.'.$idea->error) : $idea->error }}</p>
                            @endif
                            @if ($idea->status === 'scheduled' && $idea->scheduled_at)
                                <p class="mt-1 text-xs text-gray-600">{{ __($idea->isPublished() ? 'blog_ideas.published_on' : 'blog_ideas.scheduled_for', ['date' => $idea->scheduled_at->timezone(config('saas.business_timezone'))->locale(app()->getLocale())->translatedFormat('j F Y، H:i')]) }}</p>
                            @endif
                        </div>
                        <span @class(['rounded-full px-2 py-0.5 text-xs font-medium', 'bg-green-50 text-green-700' => $idea->status === 'scheduled', 'bg-amber-50 text-amber-800' => in_array($idea->status, ['writing', 'drafted'], true), 'bg-red-50 text-red-700' => $idea->status === 'failed', 'bg-gray-100 text-gray-700' => in_array($idea->status, ['idea', 'dismissed'], true)])>{{ __('blog_ideas.statuses.'.$idea->status) }}</span>
                    </div>

                    <div class="mt-3 flex flex-wrap items-center gap-2 text-xs ps-7">
                        @if ($idea->status === 'writing')
                            <span class="inline-flex items-center gap-1.5 text-amber-800">@svg('lucide-loader-circle', 'h-4 w-4 animate-spin', ['aria-hidden' => 'true']) {{ __('blog_ideas.writing') }}</span>
                        @endif
                        @if (in_array($idea->status, ['idea', 'failed', 'drafted'], true))
                            <form method="POST" action="{{ route('admin.blog.ideas.write', $idea) }}" x-data="{ busy: false }" @submit="busy = true">
                                @csrf
                                <button type="submit" :disabled="busy" @disabled(! $aiAvailable) class="inline-flex items-center gap-1.5 rounded-md bg-brand-600 px-2.5 py-1 font-medium text-on-primary hover:bg-brand-700 disabled:opacity-60" data-test="idea-write">
                                    <span x-show="! busy">@svg('lucide-sparkles', 'h-3.5 w-3.5', ['aria-hidden' => 'true'])</span>
                                    <span x-show="busy" x-cloak>@svg('lucide-loader-circle', 'h-3.5 w-3.5 animate-spin', ['aria-hidden' => 'true'])</span>
                                    {{ $idea->post_id ? __('blog_ideas.write_again') : __('blog_ideas.write') }}
                                </button>
                            </form>
                        @endif
                        @if ($idea->post)
                            <a href="{{ route('admin.blog.edit', $idea->post) }}" class="rounded-md px-2.5 py-1 text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('blog_ideas.review_original') }}</a>
                            @if ($idea->post->translation)
                                <a href="{{ route('admin.blog.edit', $idea->post->translation) }}" class="rounded-md px-2.5 py-1 text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('blog_ideas.review_translation') }}</a>
                            @endif
                            @if ($idea->isPublished())
                                <a href="{{ $idea->post->url() }}" target="_blank" rel="noopener" class="rounded-md px-2.5 py-1 text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __('blog_ideas.view') }}</a>
                            @endif
                            <form method="POST" action="{{ route('admin.studio.from-post', $idea->post) }}">
                                @csrf
                                <button type="submit" class="inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50" data-test="idea-studio">@svg('lucide-megaphone', 'h-3.5 w-3.5', ['aria-hidden' => 'true']) {{ __('blog_ideas.studio') }}</button>
                            </form>
                        @endif
                        @if ($idea->status === 'drafted')
                            <form method="POST" action="{{ route('admin.blog.ideas.schedule', $idea) }}" class="flex flex-wrap items-center gap-2">
                                @csrf
                                <label for="idea-at-{{ $idea->id }}" class="sr-only">{{ __('blog_ideas.publish_at') }}</label>
                                <input id="idea-at-{{ $idea->id }}" type="datetime-local" name="publish_at" title="{{ __('blog_ideas.publish_at') }}" class="rounded-md border-gray-300 py-1 text-xs">
                                <button type="submit" class="inline-flex items-center gap-1 rounded-md bg-green-600 px-2.5 py-1 font-medium text-white hover:bg-green-700" data-test="idea-schedule">@svg('lucide-calendar-clock', 'h-3.5 w-3.5', ['aria-hidden' => 'true']) {{ __('blog_ideas.schedule') }}</button>
                            </form>
                        @endif
                        @if ($idea->status === 'scheduled' && ! $idea->isPublished())
                            <form method="POST" action="{{ route('admin.blog.ideas.unschedule', $idea) }}">
                                @csrf
                                <button type="submit" class="inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50">@svg('lucide-undo-2', 'h-3.5 w-3.5', ['aria-hidden' => 'true']) {{ __('blog_ideas.unschedule') }}</button>
                            </form>
                        @endif
                        @if (in_array($idea->status, ['idea', 'failed', 'drafted', 'dismissed'], true))
                            <form method="POST" action="{{ route('admin.blog.ideas.update', $idea) }}" class="ms-auto">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="status" value="{{ $idea->status === 'dismissed' ? 'idea' : 'dismissed' }}">
                                <button type="submit" class="rounded-md px-2.5 py-1 text-gray-600 underline">{{ $idea->status === 'dismissed' ? __('blog_ideas.restore') : __('blog_ideas.dismiss') }}</button>
                            </form>
                        @endif
                    </div>
                    @if (in_array($idea->status, ['idea', 'failed'], true))
                        <details class="mt-2 ps-7 text-xs">
                            <summary class="cursor-pointer text-gray-600">{{ __('blog_ideas.notes') }}</summary>
                            <form method="POST" action="{{ route('admin.blog.ideas.update', $idea) }}" class="mt-2 flex flex-wrap items-start gap-2">
                                @csrf
                                @method('PUT')
                                <label for="idea-notes-{{ $idea->id }}" class="sr-only">{{ __('blog_ideas.notes') }}</label>
                                <textarea id="idea-notes-{{ $idea->id }}" name="notes" rows="2" maxlength="2000" class="block min-w-0 flex-1 rounded-md border-gray-300 text-xs" dir="auto">{{ $idea->notes }}</textarea>
                                <button type="submit" class="rounded-md bg-white px-2.5 py-1 font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50">{{ __('blog_ideas.save_notes') }}</button>
                            </form>
                        </details>
                    @endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $ideas->links() }}</div>
    @endif
</x-layouts.admin>
