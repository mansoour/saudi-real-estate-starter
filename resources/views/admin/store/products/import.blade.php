<x-layouts.admin :title="__('store.admin.import.title')">
    <x-admin.section-tabs section="catalog" />
    <a href="{{ route('admin.store.products.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>

    @error('file')<p role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800" data-test="import-error">{{ $message }}</p>@enderror

    @if ($preview === null)
        <section class="mt-4 max-w-3xl space-y-4 rounded-xl border border-gray-200 bg-white p-5 text-sm" data-test="import-upload">
            <p class="text-gray-700">{{ __('store.admin.import.intro', ['max' => \App\Store\Catalog\ProductImport::MAX_ROWS]) }}</p>
            <a href="{{ route('admin.store.products.import.template') }}" class="inline-flex items-center gap-2 font-medium text-brand-700 underline">@svg('lucide-file-spreadsheet', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('store.admin.import.template') }}</a>
            <dl class="grid gap-x-4 gap-y-1 sm:grid-cols-[10rem_1fr]">
                @foreach ($columns as $column)
                    <dt class="font-mono text-xs text-gray-800" dir="ltr">{{ $column }}</dt>
                    <dd class="text-xs text-gray-600">{{ __('store.admin.import.columns.'.$column) }}</dd>
                @endforeach
            </dl>
            <form method="POST" action="{{ route('admin.store.products.import.preview') }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-3 border-t border-gray-100 pt-4">
                @csrf
                <label for="import-file" class="sr-only">{{ __('store.admin.import.file') }}</label>
                <input id="import-file" type="file" name="file" accept=".csv,text/csv" required class="text-sm">
                <x-primary-button>{{ __('store.admin.import.check') }}</x-primary-button>
            </form>
        </section>
    @else
        @php
            $rows = collect($preview['rows']);
            $ready = $rows->where('errors', []);
        @endphp
        <section class="mt-4 space-y-4" data-test="import-preview">
            <p class="text-sm text-gray-700">{{ __('store.admin.import.summary', ['create' => $ready->where('action', 'create')->count(), 'update' => $ready->where('action', 'update')->count(), 'problems' => $rows->count() - $ready->count()]) }}</p>
            @if ($preview['ignored'] !== [])
                <p class="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('store.admin.import.ignored', ['columns' => implode(', ', $preview['ignored'])]) }}</p>
            @endif
            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-start text-xs text-gray-600">
                        <tr><th class="px-3 py-2 text-start">{{ __('store.admin.import.line') }}</th><th class="px-3 py-2 text-start">{{ __('store.admin.import.product') }}</th><th class="px-3 py-2 text-start">{{ __('store.admin.import.action') }}</th><th class="px-3 py-2 text-start">{{ __('store.admin.import.problems') }}</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($rows as $row)
                            <tr @class(['bg-red-50/50' => $row['errors'] !== []]) data-test="import-row">
                                <td class="px-3 py-2 tabular-nums text-gray-500">{{ $row['line'] }}</td>
                                <td class="px-3 py-2"><span class="font-medium">{{ $row['label'] }}</span>@if (filled($row['values']['sku'] ?? null))<span class="ms-2 font-mono text-xs text-gray-500" dir="ltr">{{ $row['values']['sku'] }}</span>@endif</td>
                                <td class="px-3 py-2">{{ __('store.admin.import.actions.'.$row['action']) }}</td>
                                <td class="px-3 py-2 text-red-700">{{ implode(' ', $row['errors']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                @if ($ready->isNotEmpty())
                    <form method="POST" action="{{ route('admin.store.products.import.run') }}">
                        @csrf
                        <input type="hidden" name="token" value="{{ $preview['token'] }}">
                        <x-primary-button data-test="import-run">{{ __('store.admin.import.run', ['count' => $ready->count()]) }}</x-primary-button>
                    </form>
                @endif
                <a href="{{ route('admin.store.products.import') }}" class="text-sm text-gray-700 underline">{{ __('store.admin.import.again') }}</a>
            </div>
        </section>
    @endif
</x-layouts.admin>
