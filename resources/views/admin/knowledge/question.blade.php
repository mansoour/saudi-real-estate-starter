<x-layouts.admin :title="__('knowledge.admin.question.title')">
    <x-admin.section-tabs section="knowledge" />
    @include('admin.knowledge._status')
    @php($zone = config('saas.business_timezone'))

    <a href="{{ route('admin.knowledge.questions') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>

    <section class="mt-4 rounded-lg border border-gray-200 bg-white p-4" aria-labelledby="question-title">
        <h2 id="question-title" class="font-semibold text-gray-900" dir="auto">{{ $question->question }}</h2>
        <p class="mt-1 text-xs text-gray-500">
            {{ __('knowledge.admin.questions.statuses.'.$question->status) }}
            · {{ trans_choice('knowledge.admin.questions.asked', $question->asked_count, ['count' => $question->asked_count]) }}
            · <span dir="ltr">{{ $question->last_asked_at?->setTimezone($zone)->format('Y-m-d H:i') }}</span>
            @if ($question->down_votes) · {{ __('knowledge.admin.question.down_votes', ['count' => $question->down_votes]) }} @endif
            @if ($question->verifier) · {{ __('knowledge.admin.question.verified_by', ['name' => $question->verifier->name, 'date' => $question->verified_at?->setTimezone($zone)->format('Y-m-d')]) }} @endif
        </p>
        @if ($question->last_answer && $question->status !== 'verified')
            <div class="mt-3 rounded-md bg-gray-50 p-3 text-sm">
                <p class="text-xs font-medium text-gray-500">{{ __('knowledge.admin.question.last_answer') }}</p>
                <p class="mt-1 whitespace-pre-line" dir="auto">{{ $question->last_answer }}</p>
            </div>
        @endif
    </section>

    <form method="POST" action="{{ route('admin.knowledge.questions.verify', $question) }}" class="mt-4 space-y-3 rounded-lg border border-gray-200 bg-white p-4" data-test="knowledge-verify">
        @csrf
        <h3 class="font-semibold">{{ __('knowledge.admin.question.answer_title') }}</h3>
        <p class="text-xs text-gray-500">{{ __('knowledge.admin.question.answer_hint') }}</p>
        <div class="grid gap-4 lg:grid-cols-2">
            @foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $direction)
                <div lang="{{ $locale }}">
                    <x-input-label :for="'answer_'.$locale" :value="__('knowledge.admin.question.answer_in.'.$locale)" />
                    <textarea id="answer_{{ $locale }}" name="answer_{{ $locale }}" rows="6" dir="{{ $direction }}" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">{{ old('answer_'.$locale, $question->{'answer_'.$locale} ?? ($question->locale === $locale && $question->status !== 'unanswered' ? $question->last_answer : '')) }}</textarea>
                </div>
            @endforeach
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <x-primary-button>{{ __('knowledge.admin.question.verify') }}</x-primary-button>
        </div>
    </form>

    <div class="mt-3 flex flex-wrap gap-3 text-sm">
        @foreach ([\App\Models\KnowledgeQuestion::WRONG, \App\Models\KnowledgeQuestion::OFF_TOPIC, \App\Models\KnowledgeQuestion::AI] as $status)
            @if ($question->status !== $status)
                <form method="POST" action="{{ route('admin.knowledge.questions.status', $question) }}">
                    @csrf
                    <button type="submit" name="status" value="{{ $status }}" class="rounded-md px-3 py-1.5 ring-1 ring-gray-300 hover:bg-gray-50">{{ __('knowledge.admin.question.set.'.$status) }}</button>
                </form>
            @endif
        @endforeach
        <form method="POST" action="{{ route('admin.knowledge.questions.destroy', $question) }}" onsubmit="return confirm(@js(__('knowledge.admin.question.remove_confirm')))" class="ms-auto">
            @csrf
            @method('DELETE')
            <button type="submit" class="px-1 py-1.5 text-red-700 underline">{{ __('knowledge.admin.question.remove') }}</button>
        </form>
    </div>

    <section class="mt-6" aria-labelledby="asks-title">
        <h3 id="asks-title" class="font-semibold">{{ __('knowledge.admin.question.asks') }}</h3>
        <ol class="mt-3 space-y-3">
            @forelse ($answers as $answer)
                <li class="rounded-lg border border-gray-200 bg-white p-3 text-sm" data-test="knowledge-ask">
                    <p class="text-xs text-gray-500">
                        {{ __('knowledge.admin.question.channels.'.($answer->contact?->channel ?? 'telegram')) }} ·
                        @if ($answer->contact && auth()->user()->can(\App\Enums\Permission::ChatsInbox->value))
                            <a href="{{ route('admin.chats.show', $answer->contact) }}" class="text-brand-700 underline" dir="auto">{{ $answer->contact->displayName() }}</a>
                        @else
                            <span dir="auto">{{ $answer->contact?->displayName() }}</span>
                        @endif
                        · <span dir="ltr">{{ $answer->created_at->setTimezone($zone)->format('Y-m-d H:i') }}</span>
                        @if ($answer->confidence !== null) · {{ __('knowledge.admin.question.match', ['score' => number_format((float) $answer->confidence, 2)]) }} @endif
                        @if ($answer->feedback) · {{ __('knowledge.admin.question.feedback.'.($answer->feedback === 'up' ? 'up' : 'down')) }} @endif
                    </p>
                    @if ($asked[$answer->id] ?? null)
                        <p class="mt-1 text-gray-700" dir="auto"><span class="text-gray-500">{{ __('knowledge.admin.question.asked_as') }}</span> {{ $asked[$answer->id] }}</p>
                    @endif
                    <p class="mt-1 whitespace-pre-line text-gray-900" dir="auto">{{ $answer->body }}</p>
                    @if ($answer->sources)
                        <p class="mt-1 text-xs text-gray-500">
                            {{ __('knowledge.admin.question.sources') }}
                            @foreach ($answer->sources as $source)
                                <a href="{{ $source['url'] }}" target="_blank" rel="noopener" class="text-brand-700 underline">{{ $source['title'] }}</a>@if (! $loop->last), @endif
                            @endforeach
                        </p>
                    @endif
                </li>
            @empty
                <li class="text-sm text-gray-500">{{ __('knowledge.admin.question.no_asks') }}</li>
            @endforelse
        </ol>
    </section>
</x-layouts.admin>
