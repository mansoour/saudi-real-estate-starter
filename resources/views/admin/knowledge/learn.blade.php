<x-layouts.admin :title="__('knowledge.admin.learn.title')">
    <x-admin.section-tabs section="knowledge" />
    @include('admin.knowledge._status')

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="max-w-3xl">
            <h1 class="text-lg font-semibold text-gray-900">{{ __('knowledge.admin.learn.title') }}</h1>
            <p class="mt-1 text-sm text-gray-600">{{ __('knowledge.admin.learn.intro') }}</p>
            @if ($contact)
                <a href="{{ route('admin.chats.show', $contact) }}" class="mt-1 inline-block text-sm text-brand-700 underline" dir="auto">{{ __('knowledge.admin.learn.from', ['name' => $contact->displayName()]) }}</a>
            @endif
        </div>
    </div>

    @if ($pairs === [])
        <p class="mt-4 rounded-lg border border-gray-200 bg-white px-4 py-6 text-sm text-gray-500" data-test="knowledge-learn-empty">{{ __('knowledge.admin.learn.empty') }}</p>
        <form method="POST" action="{{ route('admin.knowledge.learn.discard') }}" class="mt-3">
            @csrf
            @method('DELETE')
            <x-secondary-button type="submit">{{ __('knowledge.admin.learn.back') }}</x-secondary-button>
        </form>
    @else
        <form method="POST" action="{{ route('admin.knowledge.learn.keep') }}" class="mt-4 space-y-3" data-test="knowledge-learn-form">
            @csrf
            @foreach ($pairs as $i => $pair)
                <fieldset class="space-y-2 rounded-lg border border-gray-200 bg-white p-4" data-test="knowledge-learn-pair">
                    @php($match = $pair['match'] ?? null)
                    <input type="hidden" name="pairs[{{ $i }}][language]" value="{{ $pair['language'] }}">
                    <label class="flex items-center gap-2 text-sm font-medium text-gray-900">
                        <input type="checkbox" name="pairs[{{ $i }}][keep]" value="1" @checked(! ($match['same'] ?? false)) class="rounded border-gray-300 text-brand-700">
                        {{ __('knowledge.admin.learn.keep') }} <span class="text-xs font-normal text-gray-500">({{ __('telegram.admin.chats.languages.'.$pair['language']) }})</span>
                    </label>
                    <div>
                        <x-input-label :for="'question-'.$i" :value="__('knowledge.admin.learn.question')" />
                        <textarea id="question-{{ $i }}" name="pairs[{{ $i }}][question]" rows="2" dir="auto" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">{{ old('pairs.'.$i.'.question', $pair['question']) }}</textarea>
                    </div>
                    <div>
                        <x-input-label :for="'answer-'.$i" :value="__('knowledge.admin.learn.answer')" />
                        <textarea id="answer-{{ $i }}" name="pairs[{{ $i }}][answer]" rows="4" dir="auto" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">{{ old('pairs.'.$i.'.answer', $pair['answer']) }}</textarea>
                    </div>
                    @if ($match)
                        <div class="rounded-md bg-amber-50 p-3 text-sm text-amber-900" data-test="knowledge-learn-match">
                            <input type="hidden" name="pairs[{{ $i }}][match]" value="{{ $match['id'] }}">
                            <p class="font-medium">
                                {{ $match['same'] ? __('knowledge.admin.learn.match_same') : __('knowledge.admin.learn.match', ['score' => number_format($match['score'], 2)]) }}
                                · {{ __('knowledge.admin.questions.statuses.'.$match['status']) }}
                            </p>
                            <a href="{{ route('admin.knowledge.questions.show', $match['id']) }}" target="_blank" class="mt-1 block underline" dir="auto">{{ $match['question'] }}</a>
                            @if (filled($match['answer']))
                                <p class="mt-1 line-clamp-4 whitespace-pre-line text-xs" dir="auto">{{ $match['answer'] }}</p>
                            @endif
                            <div class="mt-2 flex flex-wrap gap-4">
                                <label class="flex items-center gap-1.5"><input type="radio" name="pairs[{{ $i }}][action]" value="update" checked class="border-gray-300 text-brand-700"> {{ __('knowledge.admin.learn.update') }}</label>
                                <label class="flex items-center gap-1.5"><input type="radio" name="pairs[{{ $i }}][action]" value="new" class="border-gray-300 text-brand-700"> {{ __('knowledge.admin.learn.add_new') }}</label>
                            </div>
                        </div>
                    @endif
                </fieldset>
            @endforeach
            <div class="flex flex-wrap items-center gap-3">
                <x-primary-button>{{ __('knowledge.admin.learn.save') }}</x-primary-button>
                <button type="submit" form="learn-discard" class="text-sm text-gray-600 underline">{{ __('knowledge.admin.learn.discard') }}</button>
            </div>
            <p class="text-xs text-gray-500">{{ __('knowledge.admin.learn.hint') }}</p>
        </form>
        <form id="learn-discard" method="POST" action="{{ route('admin.knowledge.learn.discard') }}">
            @csrf
            @method('DELETE')
        </form>
    @endif
</x-layouts.admin>
