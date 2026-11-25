<x-layouts.admin :title="__('knowledge.admin.nav.test')">
    <x-admin.section-tabs section="knowledge" />
    @include('admin.knowledge._status')

    <p class="max-w-3xl text-sm text-gray-600">{{ __('knowledge.admin.test.intro') }}</p>
    @unless ($aiReady)
        <p class="mt-3 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('knowledge.admin.sources.ai_off') }}</p>
    @endunless

    <form method="GET" class="mt-4 space-y-3 rounded-lg border border-gray-200 bg-white p-4" data-test="knowledge-test-form">
        <div>
            <x-input-label for="question" :value="__('knowledge.admin.test.question')" />
            <textarea id="question" name="question" rows="2" dir="auto" required class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">{{ $input['question'] ?? '' }}</textarea>
        </div>
        <div class="flex flex-wrap items-end gap-3">
            <div>
                <x-input-label for="locale" :value="__('knowledge.admin.test.locale')" />
                <select id="locale" name="locale" class="mt-1 rounded-md border-gray-300 text-sm shadow-sm">
                    @foreach (['ar', 'en'] as $locale)
                        <option value="{{ $locale }}" @selected(($input['locale'] ?? 'ar') === $locale)>{{ __('telegram.admin.chats.languages.'.$locale) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <x-input-label for="member" :value="__('knowledge.admin.test.member')" />
                <x-text-input id="member" name="member" type="email" :value="$input['member'] ?? ''" dir="ltr" class="mt-1 block w-64 text-sm" />
            </div>
            <x-primary-button>{{ __('knowledge.admin.test.run') }}</x-primary-button>
        </div>
        <p class="text-xs text-gray-500">{{ __('knowledge.admin.test.hint') }}</p>
    </form>

    @if ($result)
        @php($answer = $result['answer'])
        <section class="mt-4 rounded-lg border border-gray-200 bg-white p-4" data-test="knowledge-test-answer" aria-labelledby="test-answer-title">
            <h2 id="test-answer-title" class="font-semibold">{{ __('knowledge.admin.test.answer') }}</h2>
            <p class="mt-1 text-xs text-gray-500">
                {{ __('knowledge.admin.test.kinds.'.$answer->kind) }}
                @if ($answer->confidence !== null) · {{ __('knowledge.admin.question.match', ['score' => number_format($answer->confidence, 2)]) }} @endif
                · {{ __('knowledge.admin.test.took', ['ms' => $answer->tookMs]) }}
                @if ($result['member']) · {{ $result['member']->email }} @endif
            </p>
            <p class="mt-2 whitespace-pre-line text-sm" dir="auto">{{ $answer->text }}</p>
            @foreach ($answer->sources as $source)
                <a href="{{ $source['url'] }}" target="_blank" rel="noopener" class="mt-1 block text-xs text-brand-700 underline">{{ $source['title'] }}</a>
            @endforeach
        </section>

        <section class="mt-4" aria-labelledby="test-hits-title">
            <h2 id="test-hits-title" class="font-semibold">{{ __('knowledge.admin.test.found') }}</h2>
            <p class="text-xs text-gray-500">{{ __('knowledge.admin.test.found_hint', ['threshold' => number_format($result['threshold'], 2)]) }}</p>
            <ol class="mt-2 space-y-2">
                @forelse ($result['hits'] as $hit)
                    <li @class(['rounded-lg border p-3 text-sm', 'border-gray-200 bg-white' => $hit['score'] >= $result['threshold'], 'border-dashed border-gray-200 bg-gray-50 text-gray-500' => $hit['score'] < $result['threshold']])>
                        <p class="text-xs"><span class="font-semibold tabular-nums">{{ number_format($hit['score'], 2) }}</span> · {{ __('knowledge.admin.sources.types.'.$hit['chunk']->source_type) }} · <span dir="auto">{{ $hit['chunk']->title }}</span></p>
                        <p class="mt-1 line-clamp-3 whitespace-pre-line" dir="auto">{{ $hit['chunk']->body }}</p>
                    </li>
                @empty
                    <li class="text-sm text-gray-500">{{ __('knowledge.admin.test.nothing') }}</li>
                @endforelse
            </ol>
        </section>
    @endif
</x-layouts.admin>
