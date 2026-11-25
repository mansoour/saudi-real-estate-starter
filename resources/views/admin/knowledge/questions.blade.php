<x-layouts.admin :title="__('knowledge.admin.nav.title')">
    <x-admin.section-tabs section="knowledge" />
    @include('admin.knowledge._status')
    @php($zone = config('saas.business_timezone'))
    @php($tones = ['unanswered' => 'bg-amber-50 text-amber-800', 'wrong' => 'bg-red-50 text-red-700', 'ai' => 'bg-accent/10 text-brand-700', 'verified' => 'bg-green-50 text-green-700', 'off_topic' => 'bg-gray-100 text-gray-600'])

    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-3xl text-sm text-gray-600">{{ __('knowledge.admin.questions.intro') }}</p>
        <form method="POST" action="{{ route('admin.knowledge.questions.reanswer') }}">
            @csrf
            <x-secondary-button type="submit" :title="__('knowledge.admin.questions.reanswer_hint', ['limit' => \App\Jobs\ReanswerKnowledgeQuestions::LIMIT])" data-test="knowledge-reanswer">{{ __('knowledge.admin.questions.reanswer') }}</x-secondary-button>
        </form>
    </div>

    <nav class="mt-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('knowledge.admin.questions.filter') }}">
        @foreach (\App\Http\Controllers\Admin\KnowledgeController::FILTERS as $option)
            @php($count = match ($option) { 'review' => ($counts['unanswered'] ?? 0) + ($counts['wrong'] ?? 0), 'all' => array_sum($counts), default => $counts[$option] ?? 0 })
            <a href="{{ route('admin.knowledge.questions', ['show' => $option]) }}" @class(['rounded-full px-3 py-1 ring-1', 'bg-brand-50 font-medium text-brand-800 ring-brand-200' => $filter === $option, 'text-gray-600 ring-gray-200 hover:bg-gray-50' => $filter !== $option])
               data-test="knowledge-filter-{{ $option }}">{{ __('knowledge.admin.questions.filters.'.$option) }} <span class="text-xs">({{ $count }})</span></a>
        @endforeach
    </nav>

    <form method="GET" class="mt-3 flex flex-wrap items-end gap-2">
        <input type="hidden" name="show" value="{{ $filter }}">
        <x-text-input name="q" :value="$search" :placeholder="__('knowledge.admin.questions.search')" class="block w-72 text-sm" />
        <x-secondary-button type="submit">{{ __('knowledge.admin.questions.apply') }}</x-secondary-button>
    </form>

    <ul class="mt-4 divide-y divide-gray-100 overflow-hidden rounded-lg border border-gray-200 bg-white">
        @forelse ($questions as $question)
            <li data-test="knowledge-question">
                <a href="{{ route('admin.knowledge.questions.show', $question) }}" class="flex flex-wrap items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                    <span class="min-w-0 flex-1">
                        <span class="block font-medium text-gray-900" dir="auto">{{ $question->question }}</span>
                        <span class="mt-0.5 block line-clamp-2 text-xs text-gray-500" dir="auto">{{ $question->status === 'verified' ? $question->verifiedAnswer(app()->getLocale()) : $question->last_answer }}</span>
                    </span>
                    <span class="flex flex-wrap items-center gap-2 text-xs text-gray-500">
                        <span>{{ trans_choice('knowledge.admin.questions.asked', $question->asked_count, ['count' => $question->asked_count]) }}</span>
                        @if ($question->down_votes)
                            <span class="inline-flex items-center gap-1 text-red-700">@svg('lucide-thumbs-down', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ $question->down_votes }}</span>
                        @endif
                        <span dir="ltr">{{ $question->last_asked_at?->setTimezone($zone)->format('Y-m-d H:i') }}</span>
                        <span class="rounded-full px-2 py-0.5 font-medium {{ $tones[$question->status] ?? '' }}">{{ __('knowledge.admin.questions.statuses.'.$question->status) }}</span>
                    </span>
                </a>
            </li>
        @empty
            <li class="px-4 py-6 text-sm text-gray-500">{{ __('knowledge.admin.questions.empty') }}</li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $questions->links() }}</div>
</x-layouts.admin>
