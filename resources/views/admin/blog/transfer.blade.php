<x-layouts.admin :title="__('admin.blog.transfer.title')">
    @include('admin.blog._tabs')

    <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.blog.transfer.intro') }}</p>

    @if ($result = session('import_result'))
        <div role="status" class="mt-4 space-y-2 rounded-lg border border-green-200 bg-green-50 p-4 text-sm" data-test="import-result">
            <p class="font-semibold text-green-900">{{ __('admin.blog.transfer.result.summary', ['created' => count($result['created']), 'updated' => count($result['updated']), 'skipped' => count($result['skipped'])]) }}</p>
            @foreach (['created', 'updated', 'skipped'] as $group)
                @if ($result[$group])
                    <details @class(['rounded-md bg-white px-3 py-2 ring-1', 'ring-green-200' => $group !== 'skipped', 'ring-amber-200' => $group === 'skipped'])>
                        <summary class="cursor-pointer font-medium text-gray-800">{{ __('admin.blog.transfer.result.'.$group, ['count' => count($result[$group])]) }}</summary>
                        <ul class="mt-2 list-disc space-y-0.5 ps-5 text-gray-700">
                            @foreach ($result[$group] as $title)
                                <li>{{ $title }}</li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            @endforeach
        </div>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="rounded-lg border border-gray-200 bg-white p-5" aria-labelledby="export-title">
            <h2 id="export-title" class="flex items-center gap-2 font-semibold text-gray-900">@svg('lucide-download', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']) {{ __('admin.blog.transfer.export_title') }}</h2>
            <p class="mt-2 text-sm text-gray-600">{{ __('admin.blog.transfer.export_text') }}</p>
            <form method="POST" action="{{ route('admin.blog.transfer.export') }}" class="mt-4 flex flex-wrap items-end gap-3">
                @csrf
                <label class="text-sm">
                    <span class="block font-medium text-gray-700">{{ __('admin.blog.transfer.which') }}</span>
                    <select name="status" class="mt-1 rounded-md border-gray-300 text-sm">
                        <option value="all">{{ __('admin.blog.transfer.which_all', ['count' => $counts['published'] + $counts['draft']]) }}</option>
                        <option value="published">{{ __('admin.blog.transfer.which_published', ['count' => $counts['published']]) }}</option>
                        <option value="draft">{{ __('admin.blog.transfer.which_draft', ['count' => $counts['draft']]) }}</option>
                    </select>
                </label>
                <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-on-primary hover:bg-brand-700" data-test="export-all">{{ __('admin.blog.transfer.export_button') }}</button>
            </form>
            <p class="mt-3 text-xs text-gray-500">{{ __('admin.blog.transfer.export_hint') }}</p>
        </section>

        <section class="rounded-lg border border-gray-200 bg-white p-5" aria-labelledby="import-title">
            <h2 id="import-title" class="flex items-center gap-2 font-semibold text-gray-900">@svg('lucide-upload', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']) {{ __('admin.blog.transfer.import_title') }}</h2>
            <p class="mt-2 text-sm text-gray-600">{{ __('admin.blog.transfer.import_text') }}</p>
            <form method="POST" action="{{ route('admin.blog.transfer.import') }}" enctype="multipart/form-data" class="mt-4 space-y-3 text-sm">
                @csrf
                <div>
                    <label for="file" class="block font-medium text-gray-700">{{ __('admin.blog.transfer.file') }}</label>
                    <input id="file" name="file" type="file" accept=".zip,application/zip" required class="mt-1 block w-full text-sm">
                    <x-input-error class="mt-2" :messages="$errors->get('file')" />
                </div>
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="as_drafts" value="1" class="mt-0.5 rounded border-gray-300">
                    <span>{{ __('admin.blog.transfer.as_drafts') }}</span>
                </label>
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="update_drafts" value="1" class="mt-0.5 rounded border-gray-300">
                    <span>{{ __('admin.blog.transfer.update_drafts') }}</span>
                </label>
                <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 font-medium text-on-primary hover:bg-brand-700" data-test="import-submit">{{ __('admin.blog.transfer.import_button') }}</button>
            </form>
            <p class="mt-3 rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-900">{{ __('admin.blog.transfer.safe') }}</p>
        </section>
    </div>
</x-layouts.admin>
