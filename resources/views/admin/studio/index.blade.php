<x-layouts.admin :title="__('studio.title')">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-2xl text-sm text-gray-600">{{ __('studio.intro') }}</p>
        <div class="flex flex-wrap items-center gap-3">
        <a href="{{ route('admin.studio.templates') }}" class="inline-flex items-center gap-2 rounded-md bg-white px-4 py-2 text-sm font-medium text-brand-800 ring-1 ring-brand-200 hover:bg-brand-50" data-test="studio-templates">@svg('lucide-layout-template', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('studio.templates.title') }}</a>
        <form method="POST" action="{{ route('admin.studio.find') }}" x-data="{ busy: false }" @submit="busy = true">
            @csrf
            <button type="submit" :disabled="busy" class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-on-primary hover:bg-brand-700 disabled:opacity-70" data-test="studio-find">
                <span x-show="! busy">@svg('lucide-sparkles', 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                <span x-show="busy" x-cloak>@svg('lucide-loader-circle', 'h-4 w-4 animate-spin', ['aria-hidden' => 'true'])</span>
                <span x-text="busy ? @js(__('studio.finding')) : @js(__('studio.find'))">{{ __('studio.find') }}</span>
            </button>
            <div x-show="busy" x-cloak class="mt-1 h-1 overflow-hidden rounded-full bg-brand-100" role="progressbar" aria-label="{{ __('studio.finding') }}"><div class="studio-progress h-full w-1/3 rounded-full bg-brand-600"></div></div>
        </form>
        </div>
    </div>

    @if (session('status') && Lang::has('studio.status.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ trans_choice('studio.status.'.session('status'), (int) session('found', 0), ['count' => (int) session('found', 0)]) }}</p>
    @endif
    @unless ($aiAvailable)
        <p class="mt-4 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800">{{ __('studio.ai_off') }}</p>
    @endunless

    {{-- Where the ideas stand, each a filter. --}}
    <nav class="mt-6 flex flex-wrap gap-2 text-sm" aria-label="{{ __('studio.filter') }}" data-test="studio-statuses">
        <a href="{{ route('admin.studio.index', array_filter(['kind' => $filters['kind']])) }}" @class(['rounded-full px-3 py-1 font-medium', 'bg-brand-600 text-on-primary' => $filters['status'] === null, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $filters['status'] !== null])>{{ __('studio.to_do') }}</a>
        @foreach (\App\Models\SocialPost::STATUSES as $status)
            <a href="{{ route('admin.studio.index', array_filter(['status' => $status, 'kind' => $filters['kind']])) }}" @class(['rounded-full px-3 py-1 font-medium', 'bg-brand-600 text-on-primary' => $filters['status'] === $status, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $filters['status'] !== $status])>{{ __('studio.statuses.'.$status) }} <span class="tabular-nums opacity-70">{{ $counts[$status] ?? 0 }}</span></a>
        @endforeach
        <form method="GET" action="{{ route('admin.studio.index') }}" class="ms-auto">
            @if ($filters['status'])<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
            <label for="studio-kind" class="sr-only">{{ __('studio.kind') }}</label>
            <select id="studio-kind" name="kind" onchange="this.form.submit()" class="rounded-md border-gray-300 py-1 text-sm">
                <option value="">{{ __('studio.any_kind') }}</option>
                @foreach (\App\Models\SocialPost::KINDS as $kind)
                    <option value="{{ $kind }}" @selected($filters['kind'] === $kind)>{{ __('studio.kinds.'.$kind) }}</option>
                @endforeach
            </select>
        </form>
    </nav>

    {{-- An idea of staff's own. --}}
    <details class="mt-4 rounded-xl border border-gray-200 bg-white">
        <summary class="cursor-pointer px-4 py-3 text-sm font-semibold">@svg('lucide-plus', 'me-1 inline h-4 w-4', ['aria-hidden' => 'true']){{ __('studio.add') }}</summary>
        <form method="POST" action="{{ route('admin.studio.store') }}" class="grid gap-3 border-t border-gray-100 p-4 sm:grid-cols-2">
            @csrf
            <div>
                <x-input-label for="studio-label" :value="__('studio.label')" />
                <x-text-input id="studio-label" name="label" required maxlength="250" class="mt-1 block w-full" :value="old('label')" />
                <x-input-error :messages="$errors->get('label')" />
            </div>
            <div>
                <x-input-label for="studio-notes" :value="__('studio.notes')" />
                <x-text-input id="studio-notes" name="notes" maxlength="2000" class="mt-1 block w-full" :value="old('notes')" />
            </div>
            <div class="sm:col-span-2"><x-primary-button>{{ __('studio.add_button') }}</x-primary-button></div>
        </form>
    </details>

    @if ($ideas->isEmpty())
        <p class="mt-6 rounded-lg border border-dashed border-gray-300 bg-white p-6 text-sm text-gray-500">{{ __('studio.empty') }}</p>
    @else
        {{-- Several at once: the boxes on the ideas belong to this form. --}}
        <form id="studio-bulk" method="POST" action="{{ route('admin.studio.bulk') }}" x-data="{ selected: [], all: @js($ideas->pluck('id')) }"
              @change.window="if ($event.target.matches('[data-idea-box]')) selected = [...document.querySelectorAll('[data-idea-box]:checked')].map((box) => Number(box.value))"
              @submit="if ($event.submitter?.value === 'delete' && ! confirm(@js(__('studio.bulk.delete_confirm')))) $event.preventDefault()"
              class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-gray-200 bg-gray-50 px-4 py-2 text-sm" data-test="studio-bulk">
            @csrf
            <label class="flex items-center gap-2"><input type="checkbox" class="rounded border-gray-300" @change="document.querySelectorAll('[data-idea-box]').forEach((box) => box.checked = $event.target.checked); selected = $event.target.checked ? [...all] : []"> {{ __('studio.bulk.select_all') }}</label>
            <span x-show="selected.length" x-cloak class="text-gray-600" x-text="@js(__('studio.bulk.selected', ['count' => '__N__'])).replace('__N__', selected.length)"></span>
            <div class="ms-auto flex flex-wrap items-center gap-2" x-show="selected.length" x-cloak>
                <label for="studio-bulk-status" class="sr-only">{{ __('studio.bulk.status') }}</label>
                <select id="studio-bulk-status" name="status" class="rounded-md border-gray-300 py-1 text-sm" data-test="studio-bulk-status">
                    @foreach (array_diff(\App\Models\SocialPost::STATUSES, ['scheduled']) as $status)
                        <option value="{{ $status }}" @selected($status === 'archived')>{{ __('studio.statuses.'.$status) }}</option>
                    @endforeach
                </select>
                <button type="submit" name="action" value="status" class="inline-flex items-center gap-1.5 rounded-md bg-white px-3 py-1.5 font-medium text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50" data-test="studio-bulk-apply">@svg('lucide-tags', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('studio.bulk.apply') }}</button>
                <button type="submit" name="action" value="delete" class="inline-flex items-center gap-1.5 rounded-md bg-white px-3 py-1.5 font-medium text-red-700 ring-1 ring-red-200 hover:bg-red-50" data-test="studio-bulk-delete">@svg('lucide-trash-2', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('studio.bulk.delete') }}</button>
            </div>
        </form>
        <ul class="mt-4 space-y-4">
            @foreach ($ideas as $idea)
                <li class="rounded-xl border border-gray-200 bg-white p-4" data-test="studio-idea">
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <input type="checkbox" form="studio-bulk" name="ids[]" value="{{ $idea->id }}" data-idea-box class="rounded border-gray-300" aria-label="{{ __('studio.bulk.select', ['label' => $idea->label]) }}">
                        <span class="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-800">{{ __('studio.kinds.'.$idea->kind) }}</span>
                        <span class="font-semibold text-gray-900" dir="auto">{{ $idea->label }}</span>
                        @if ($page = $writer->link($idea, 'ar'))
                            <a href="{{ $page }}" target="_blank" rel="noopener" class="text-xs text-brand-700 underline">{{ __('studio.open_page') }}</a>
                        @endif
                        <span class="ms-auto rounded-full bg-gray-100 px-2 py-0.5 text-xs">{{ __('studio.statuses.'.$idea->status) }}</span>
                    </div>
                    @if ($idea->notes)<p class="mt-1 text-xs text-gray-500" dir="auto">{{ $idea->notes }}</p>@endif

                    <form method="POST" action="{{ route('admin.studio.update', $idea) }}" class="mt-3 grid gap-3 lg:grid-cols-2">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="notes" value="{{ $idea->notes }}">
                        @foreach (['ar', 'en'] as $locale)
                            <div x-data>
                                <label for="text-{{ $locale }}-{{ $idea->id }}" class="text-xs font-medium text-gray-600">{{ __('studio.text_'.$locale) }}</label>
                                <textarea id="text-{{ $locale }}-{{ $idea->id }}" name="text_{{ $locale }}" rows="4" maxlength="2000" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}" class="mt-1 block w-full rounded-md border-gray-300 text-sm" data-test="studio-text-{{ $locale }}" x-ref="text">{{ $locale === 'ar' ? $idea->text_ar : $idea->text_en }}</textarea>
                                @php($tags = implode(' ', $writer->hashtags($idea, $locale)))
                                <button type="button" class="mt-1 text-xs font-medium text-brand-700 hover:underline" @click="$refs.text.value = ($refs.text.value.trim() + '\n' + @js($tags)).trim()" title="{{ $tags }}" data-test="studio-add-tags">#&nbsp;{{ __('studio.design.add_tags') }}</button>
                                @if (filled($locale === 'ar' ? $idea->text_ar : $idea->text_en))
                                    {{-- Share by hand: the platform opens with the post and a link that shows its visits in Admin → Visits. --}}
                                    <div class="mt-2 flex flex-wrap items-center gap-1.5 text-xs" data-test="studio-share-{{ $locale }}">
                                        <button type="button" x-data="{ done: false }" @click="navigator.clipboard.writeText(@js(trim(($locale === 'ar' ? $idea->text_ar : $idea->text_en)."\n".$writer->link($idea, $locale, 'copy')))); done = true; setTimeout(() => done = false, 1500)" class="rounded-md bg-gray-100 px-2 py-1 font-medium hover:bg-gray-200"><span x-show="! done">{{ __('studio.copy') }}</span><span x-show="done" x-cloak>{{ __('studio.copied') }}</span></button>
                                        @foreach (\App\Models\SocialPost::PLATFORMS as $platform)
                                            @if ($share = $writer->shareUrl($idea, $locale, $platform))
                                                <a href="{{ $share }}" target="_blank" rel="noopener" class="rounded-md bg-gray-100 px-2 py-1 font-medium hover:bg-gray-200" data-test="studio-share-link">{{ __('studio.platforms.'.$platform) }}</a>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endforeach
                        <div class="flex flex-wrap items-end gap-3 lg:col-span-2">
                            <div>
                                <label for="status-{{ $idea->id }}" class="text-xs font-medium text-gray-600">{{ __('studio.status_label') }}</label>
                                <select id="status-{{ $idea->id }}" name="status" class="mt-1 block rounded-md border-gray-300 text-sm">
                                    @foreach (\App\Models\SocialPost::STATUSES as $status)
                                        @continue($status === 'scheduled' && $idea->status !== 'scheduled')
                                        <option value="{{ $status }}" @selected($idea->status === $status)>{{ __('studio.statuses.'.$status) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="template-{{ $idea->id }}" class="text-xs font-medium text-gray-600">{{ __('studio.template_label') }}</label>
                                <select id="template-{{ $idea->id }}" name="template" class="mt-1 block max-w-[16rem] rounded-md border-gray-300 text-sm" data-test="studio-template"
                                        onchange="const link = document.getElementById('design-{{ $idea->id }}'); link.href = link.dataset.base + (this.value ? '?template=' + encodeURIComponent(this.value) : '')">
                                    <option value="">{{ __('studio.template_default', ['name' => __('studio.templates.names.'.($defaultTemplate ?? \App\Services\Studio\Templates::FOR_KIND[$idea->kind] ?? 'classic'))]) }}</option>
                                    @foreach ($templateNames as $name)
                                        <option value="{{ $name }}" @selected($idea->template === $name)>{{ __('studio.templates.names.'.$name) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="min-w-[16rem] grow">
                                <label for="posted-{{ $idea->id }}" class="text-xs font-medium text-gray-600">{{ __('studio.posted_url') }}</label>
                                <input id="posted-{{ $idea->id }}" name="posted_url" type="url" dir="ltr" value="{{ $idea->posted_url }}" placeholder="https://x.com/…" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                            </div>
                            <x-primary-button>{{ __('studio.save') }}</x-primary-button>
                        </div>
                    </form>
                    @include('admin.studio._publish')
                    <div class="mt-2 flex flex-wrap items-center gap-4">
                    {{-- Opens with the template chosen above, saved or not. --}}
                    <a href="{{ route('admin.studio.design', $idea) }}" id="design-{{ $idea->id }}" data-base="{{ route('admin.studio.design', $idea) }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-brand-700 hover:underline" data-test="studio-design">@svg('lucide-image-plus', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('studio.design.open') }}@if ($idea->images)<span class="rounded-full bg-gray-100 px-1.5 text-xs text-gray-700">{{ count($idea->images) }}</span>@endif</a>
                    @if ($aiAvailable)
                        <form method="POST" action="{{ route('admin.studio.write', $idea) }}" x-data="{ busy: false }" @submit="busy = true">
                            @csrf
                            <button type="submit" :disabled="busy" class="inline-flex items-center gap-1.5 text-sm font-medium text-brand-700 hover:underline disabled:no-underline disabled:opacity-80" data-test="studio-write">
                                <span x-show="! busy">@svg('lucide-wand-sparkles', 'h-4 w-4', ['aria-hidden' => 'true'])</span>
                                <span x-show="busy" x-cloak>@svg('lucide-loader-circle', 'h-4 w-4 animate-spin', ['aria-hidden' => 'true'])</span>
                                <span x-text="busy ? @js(__('studio.writing')) : @js(filled($idea->text_ar) ? __('studio.rewrite') : __('studio.write'))">{{ filled($idea->text_ar) ? __('studio.rewrite') : __('studio.write') }}</span>
                            </button>
                            <div x-show="busy" x-cloak class="mt-1 h-1 w-48 overflow-hidden rounded-full bg-brand-100" role="progressbar" aria-label="{{ __('studio.writing') }}"><div class="studio-progress h-full w-1/3 rounded-full bg-brand-600"></div></div>
                        </form>
                    @endif
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $ideas->links() }}</div>
    @endif
</x-layouts.admin>
