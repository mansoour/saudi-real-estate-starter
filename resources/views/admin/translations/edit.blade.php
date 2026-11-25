<x-layouts.admin :title="__('admin.translations.editor_title', ['language' => $locale->native_name])">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">
            {{ __('admin.translations.editor_intro') }}
            <span class="tabular-nums">{{ __('admin.translations.completion_summary', ['translated' => $completion['translated'], 'total' => $completion['total']]) }}</span>
        </p>
        <a href="{{ route('admin.translations.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.translations.back') }}</a>
    </div>

    @if (session('status'))
        <p role="status" class="mt-4 rounded-md bg-gray-100 px-3 py-2 text-sm text-gray-800">
            {{ __('admin.translations.status.'.session('status'), [
                'count' => session('saved_count', 0),
                'version' => session('published_version'),
                'entry' => session('blocked_entry'),
            ]) }}
        </p>
    @endif

    @if (session('import_problems'))
        <div role="alert" class="mt-4 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">
            <p class="font-medium">{{ __('admin.translations.import_rejected') }}</p>
            <ul class="mt-1 list-disc ps-5">
                @foreach (session('import_problems') as $entry => $message)
                    <li><code dir="ltr">{{ \Illuminate\Support\Str::after($entry, 'drafts.') }}</code>: {{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Publish / import / export --}}
    <div class="mt-6 flex flex-wrap items-end gap-4">
        @can(\App\Enums\Permission::TranslationsPublish->value)
            <form method="POST" action="{{ route('admin.translations.publish', $locale) }}">
                @csrf
                <x-primary-button :disabled="$draftCount === 0">{{ trans_choice('admin.translations.publish', $draftCount, ['count' => $draftCount]) }}</x-primary-button>
            </form>
        @else
            <p class="text-sm text-gray-600">{{ trans_choice('admin.translations.drafts_waiting', $draftCount, ['count' => $draftCount]) }}</p>
        @endcan

        <a href="{{ route('admin.translations.export', $locale) }}" class="text-sm font-medium text-brand-700 underline">{{ __('admin.translations.export') }}</a>

        <form method="POST" action="{{ route('admin.translations.import', $locale) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-2">
            @csrf
            <div>
                <x-input-label for="file" :value="__('admin.translations.import')" />
                <input id="file" name="file" type="file" accept="application/json,.json" class="mt-1 block text-sm" required>
                <x-input-error :messages="$errors->get('file')" class="mt-1" />
            </div>
            <x-secondary-button type="submit">{{ __('admin.translations.import_submit') }}</x-secondary-button>
        </form>
    </div>

    {{-- Filters --}}
    <form method="GET" action="{{ route('admin.translations.edit', $locale) }}" class="mt-6 flex flex-wrap items-end gap-3">
        <div>
            <x-input-label for="group" :value="__('admin.translations.group')" />
            <select id="group" name="group" class="mt-1 block rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500">
                <option value="">{{ __('admin.audit.any') }}</option>
                @foreach ($groups as $group)
                    <option value="{{ $group }}" @selected(($filters['group'] ?? '') === $group)>{{ $group }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label for="status" :value="__('admin.translations.show')" />
            <select id="status" name="status" class="mt-1 block rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500">
                @foreach (['all', 'missing', 'drafts'] as $status)
                    <option value="{{ $status }}" @selected(($filters['status'] ?? 'all') === $status)>{{ __("admin.translations.filters.{$status}") }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <x-input-label for="search" :value="__('admin.translations.search')" />
            <x-text-input id="search" name="search" type="search" :value="$filters['search'] ?? ''" class="mt-1 block w-56" />
        </div>
        <x-secondary-button type="submit">{{ __('admin.audit.apply') }}</x-secondary-button>
    </form>

    {{-- Rows --}}
    @if ($rows->isEmpty())
        <p class="mt-6 text-sm text-gray-500">{{ __('admin.translations.no_rows') }}</p>
    @else
        <form method="POST" action="{{ route('admin.translations.drafts', $locale) }}" class="mt-6">
            @csrf
            <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-xs font-medium uppercase text-gray-500">
                        <tr>
                            <th scope="col" class="w-1/4 px-3 py-2 text-start">{{ __('admin.translations.key') }}</th>
                            <th scope="col" class="w-1/3 px-3 py-2 text-start">{{ __('admin.translations.english') }}</th>
                            <th scope="col" class="px-3 py-2 text-start">{{ $locale->native_name }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 align-top">
                        @foreach ($rows as $row)
                            @php($field = "drafts[{$row['group']}][{$row['key']}]")
                            @php($errorKey = "drafts.{$row['group']}.{$row['key']}")
                            <tr data-test="row-{{ $row['group'] }}.{{ $row['key'] }}">
                                <td class="px-3 py-2 font-mono text-xs text-gray-600" dir="ltr">{{ $row['group'] }}.{{ $row['key'] }}</td>
                                <td class="px-3 py-2 text-gray-800" lang="en" dir="ltr">{{ $row['english'] }}</td>
                                <td class="px-3 py-2">
                                    <textarea name="{{ $field }}" rows="2" lang="{{ $locale->code }}" dir="{{ $locale->direction }}"
                                              aria-label="{{ $row['group'] }}.{{ $row['key'] }}"
                                              @class([
                                                  'block w-full rounded-md text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500',
                                                  'border-amber-400 bg-amber-50' => $row['draft'] !== null,
                                                  'border-gray-300' => $row['draft'] === null,
                                              ])>{{ old("drafts.{$row['group']}.{$row['key']}", $row['draft'] ?? $row['live']) }}</textarea>
                                    @if ($row['draft'] !== null)
                                        <p class="mt-1 text-xs text-amber-700">{{ __('admin.translations.unpublished') }}</p>
                                    @elseif ($row['live'] === null)
                                        <p class="mt-1 text-xs text-gray-500">{{ __('admin.translations.missing') }}</p>
                                    @endif
                                    @foreach ($errors->get($errorKey) as $message)
                                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                                    @endforeach
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                <x-primary-button>{{ __('admin.translations.save_drafts') }}</x-primary-button>
                <div>{{ $rows->links() }}</div>
            </div>
            <p class="mt-2 text-xs text-gray-500">{{ __('admin.translations.save_hint') }}</p>
        </form>
    @endif

    {{-- History --}}
    <section class="mt-10">
        <h2 class="text-base font-semibold">{{ __('admin.translations.history') }}</h2>
        @if ($publications->isEmpty())
            <p class="mt-2 text-sm text-gray-500">{{ __('admin.translations.no_history') }}</p>
        @else
            <ul class="mt-2 divide-y divide-gray-100 rounded-lg border border-gray-200 bg-white text-sm">
                @foreach ($publications as $publication)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-3 py-2" data-test="version-{{ $publication->version }}">
                        <span>
                            <span class="font-medium">{{ __('admin.translations.version_label', ['version' => $publication->version]) }}</span>
                            · {{ $publication->created_at->timezone(config('saas.business_timezone'))->translatedFormat('j M Y, H:i') }}
                            · {{ $publication->publisher?->name ?? __('admin.audit.system') }}
                            · @if ($publication->restored_from_version)
                                {{ __('admin.translations.restored_from', ['version' => $publication->restored_from_version]) }}
                            @else
                                {{ trans_choice('admin.translations.changes', $publication->change_count, ['count' => $publication->change_count]) }}
                            @endif
                            @if ($loop->first)
                                <span class="ms-2 rounded-full bg-green-100 px-2 py-0.5 text-xs text-green-800">{{ __('admin.translations.live') }}</span>
                            @endif
                        </span>
                        @can(\App\Enums\Permission::TranslationsPublish->value)
                            @unless ($loop->first)
                                <form method="POST" action="{{ route('admin.translations.restore', [$locale, $publication->version]) }}">
                                    @csrf
                                    <button type="submit" class="text-brand-700 underline">{{ __('admin.translations.restore') }}</button>
                                </form>
                            @endunless
                        @endcan
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.admin>
