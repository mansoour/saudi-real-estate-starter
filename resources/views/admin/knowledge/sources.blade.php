<x-layouts.admin :title="__('knowledge.admin.nav.sources')">
    <x-admin.section-tabs section="knowledge" />
    @include('admin.knowledge._status')
    @php($zone = config('saas.business_timezone'))

    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-3xl text-sm text-gray-600">{{ __('knowledge.admin.sources.intro') }}</p>
        <form method="POST" action="{{ route('admin.knowledge.sources.reindex') }}">
            @csrf
            <x-secondary-button type="submit" data-test="knowledge-reindex">{{ __('knowledge.admin.sources.reindex') }}</x-secondary-button>
        </form>
    </div>
    @unless ($aiReady)
        <p class="mt-3 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('knowledge.admin.sources.ai_off') }}</p>
    @endunless

    <div class="mt-4 overflow-x-auto rounded-lg border border-gray-200 bg-white">
        <table class="min-w-full divide-y divide-gray-100 text-sm">
            <thead class="bg-gray-50 text-xs text-gray-500">
                <tr>
                    <th scope="col" class="px-4 py-2 text-start font-medium">{{ __('knowledge.admin.sources.source') }}</th>
                    <th scope="col" class="px-4 py-2 text-end font-medium">{{ __('knowledge.admin.sources.items') }}</th>
                    <th scope="col" class="px-4 py-2 text-end font-medium">{{ __('knowledge.admin.sources.chunks') }}</th>
                    <th scope="col" class="px-4 py-2 text-end font-medium">{{ __('knowledge.admin.sources.pending') }}</th>
                    <th scope="col" class="px-4 py-2 text-start font-medium">{{ __('knowledge.admin.sources.updated') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach (\App\Models\KnowledgeChunk::SOURCES as $source)
                    @php($row = $stats[$source] ?? null)
                    <tr data-test="knowledge-source-{{ $source }}">
                        <td class="px-4 py-2"><a href="{{ route('admin.knowledge.sources', ['type' => $source]) }}" class="text-brand-700 hover:underline">{{ __('knowledge.admin.sources.types.'.$source) }}</a></td>
                        <td class="px-4 py-2 text-end tabular-nums">{{ (int) ($row->sources ?? 0) }}</td>
                        <td class="px-4 py-2 text-end tabular-nums">{{ (int) ($row->chunks ?? 0) }}</td>
                        <td @class(['px-4 py-2 text-end tabular-nums', 'text-amber-700' => ($row->pending ?? 0) > 0])>{{ (int) ($row->pending ?? 0) }}</td>
                        <td class="px-4 py-2 text-xs text-gray-500" dir="ltr">{{ $row?->updated ? \Illuminate\Support\Carbon::parse($row->updated)->setTimezone($zone)->format('Y-m-d H:i') : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <form method="GET" class="mt-6 flex flex-wrap items-end gap-2">
        @if ($type)<input type="hidden" name="type" value="{{ $type }}">@endif
        <x-text-input name="q" :value="$search" :placeholder="__('knowledge.admin.sources.search')" class="block w-72 text-sm" />
        <x-secondary-button type="submit">{{ __('knowledge.admin.questions.apply') }}</x-secondary-button>
    </form>

    @if ($chunks)
        <ul class="mt-3 space-y-2">
            @forelse ($chunks as $chunk)
                <li class="rounded-lg border border-gray-200 bg-white p-3 text-sm" data-test="knowledge-chunk">
                    <p class="text-xs text-gray-500">
                        {{ __('knowledge.admin.sources.types.'.$chunk->source_type) }} · {{ __('telegram.admin.chats.languages.'.$chunk->locale) }}
                        · {{ $chunk->embedded_at ? __('knowledge.admin.sources.embedded') : __('knowledge.admin.sources.not_embedded') }}
                        @if ($chunk->url) · <a href="{{ $chunk->url }}" target="_blank" rel="noopener" class="text-brand-700 underline">{{ __('knowledge.admin.sources.open') }}</a>@endif
                    </p>
                    <p class="mt-1 font-medium" dir="auto">{{ $chunk->title }}</p>
                    <p class="mt-1 line-clamp-4 whitespace-pre-line text-gray-700" dir="auto">{{ $chunk->body }}</p>
                </li>
            @empty
                <li class="text-sm text-gray-500">{{ __('knowledge.admin.sources.none') }}</li>
            @endforelse
        </ul>
        <div class="mt-4">{{ $chunks->links() }}</div>
    @endif
</x-layouts.admin>
