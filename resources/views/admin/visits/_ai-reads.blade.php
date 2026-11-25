{{-- The pages AI assistants read in the period (App\Services\Analytics\AiReads). Expects $aiReads and $number. --}}
<section class="mt-6 rounded-xl border border-gray-200 bg-white p-4" aria-labelledby="ai-reads-title" data-test="ai-reads">
    <h2 id="ai-reads-title" class="flex items-center gap-2 text-sm font-semibold">@svg('lucide-sparkles', 'h-4 w-4 text-brand-600', ['aria-hidden' => 'true']){{ __('admin.visits.ai_reads.title') }}</h2>
    <p class="mt-1 text-xs text-gray-500">{{ __('admin.visits.ai_reads.intro') }}</p>

    @if ($aiReads['assistants'] === [])
        <p class="mt-3 text-sm text-gray-500">{{ __('admin.visits.ai_reads.none') }}</p>
    @else
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="text-xs text-gray-500">
                    <tr>
                        <th scope="col" class="py-1 pe-4 text-start font-medium">{{ __('admin.visits.ai_reads.assistant') }}</th>
                        @foreach (\App\Services\Analytics\AiReads::KINDS as $kind)
                            <th scope="col" class="px-2 py-1 text-end font-medium" title="{{ __('admin.visits.ai_reads.kinds_hint.'.$kind) }}">{{ __('admin.visits.ai_reads.kinds.'.$kind) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($aiReads['assistants'] as $assistant => $kinds)
                        <tr data-test="ai-reads-assistant">
                            <td class="py-1.5 pe-4 font-medium">{{ __('admin.visits.ai_reads.assistants.'.$assistant) }}</td>
                            @foreach (\App\Services\Analytics\AiReads::KINDS as $kind)
                                <td class="px-2 py-1.5 text-end tabular-nums text-gray-700">{{ isset($kinds[$kind]) ? $number($kinds[$kind]) : '—' }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($aiReads['pages'] !== [])
            <h3 class="mt-4 text-xs font-semibold text-gray-700">{{ __('admin.visits.ai_reads.pages') }}</h3>
            <ul class="mt-2 space-y-1.5">
                @foreach ($aiReads['pages'] as $page)
                    <li class="flex items-center justify-between gap-3 text-sm" data-test="ai-reads-page">
                        <x-admin.page-link :path="$page['path']" />
                        <span class="flex shrink-0 items-center gap-1.5 text-xs text-gray-600">
                            @foreach ($page['by'] as $assistant => $total)
                                <span class="rounded-full bg-gray-100 px-2 py-0.5">{{ __('admin.visits.ai_reads.assistants.'.$assistant) }} <span class="tabular-nums">{{ $number($total) }}</span></span>
                            @endforeach
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    @endif
</section>
