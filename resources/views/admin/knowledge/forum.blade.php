<x-layouts.admin :title="__('admin.forums.questions.title')">
    <x-admin.section-tabs section="knowledge" />
    <p class="text-sm text-gray-600">{{ __('admin.forums.questions.intro') }}</p>
    <p class="mt-2 text-xs text-gray-500" data-test="question-modes">
        {{ __('admin.forums.questions.modes', ['answered' => __('admin.settings.fields.community_telegram_answered.options.'.$modes['answered']), 'unanswered' => __('admin.settings.fields.community_telegram_unanswered.options.'.$modes['unanswered'])]) }}
        <a href="{{ route('admin.settings.edit') }}#community_telegram_answered" class="text-brand-700 underline">{{ __('admin.forums.questions.change_modes') }}</a>
        @if ($counts['waiting'])
            · {{ trans_choice('admin.forums.questions.waiting', $counts['waiting'], ['count' => $counts['waiting']]) }}
        @endif
    </p>

    <nav class="mt-4 flex gap-2 text-sm" aria-label="{{ __('admin.forums.questions.title') }}">
        @foreach (\App\Http\Controllers\Admin\KnowledgeForumController::TABS as $option)
            <a href="{{ route('admin.knowledge.forum', $option === 'review' ? [] : ['show' => $option]) }}" @class(['rounded-full px-3 py-1', 'bg-brand-600 text-on-primary' => $tab === $option, 'text-gray-600 hover:bg-gray-100' => $tab !== $option])>
                {{ __('admin.forums.questions.tabs.'.$option) }}@if ($option === 'review' && $counts['review']) ({{ $counts['review'] }})@endif
            </a>
        @endforeach
    </nav>

    @if (session('status'))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.forums.questions.done.'.session('status')) }}</p>
    @endif
    @if ($errors->any())
        <p role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ $errors->first() }}</p>
    @endif

    @if ($questions->isEmpty())
        <p class="mt-6 text-sm text-gray-500">{{ __('admin.forums.questions.empty') }}</p>
    @else
        <ul class="mt-6 space-y-4">
            @foreach ($questions as $item)
                <li class="rounded-lg border border-gray-200 bg-white p-4" data-test="telegram-question">
                    <p class="flex flex-wrap items-center gap-2 text-xs text-gray-500">
                        <span>{{ $item->created_at->timezone(config('saas.business_timezone'))->translatedFormat('j M Y, H:i') }}</span>
                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-gray-700">{{ __('admin.forums.questions.kinds.'.($item->forum_with_answer ? 'helpful' : 'unanswered')) }}</span>
                        @if ($item->forumCategory)
                            <span>{{ $item->forumCategory->parent ? $item->forumCategory->parent->localized('title').' › ' : '' }}{{ $item->forumCategory->localized('title') }}</span>
                        @endif
                    </p>

                    @if ($item->forum_status === \App\Services\Community\ChatQuestions::REVIEW)
                        <form method="POST" action="{{ route('admin.knowledge.forum.publish', $item) }}" class="mt-3 space-y-3" x-data="{ section: @js($item->forumCategory?->slug ?? \App\Services\Community\ChatQuestions::FALLBACK) }">
                            @csrf
                            <div>
                                <x-input-label :for="'title-'.$item->id" :value="__('admin.forums.questions.fields.title')" />
                                <x-text-input :id="'title-'.$item->id" name="title" :value="$item->forum_title ?: \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($item->forum_question), 120, '…')" required maxlength="150" dir="auto" class="mt-1 block w-full" />
                            </div>
                            <div>
                                <x-input-label :for="'question-'.$item->id" :value="__('admin.forums.questions.fields.question')" />
                                <textarea id="question-{{ $item->id }}" name="question" rows="3" required maxlength="2000" dir="auto" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">{{ $item->forum_question ?: $item->question }}</textarea>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <x-input-label :for="'section-'.$item->id" :value="__('admin.forums.questions.fields.section')" />
                                    <select id="section-{{ $item->id }}" name="category" x-model="section" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">
                                        @foreach ($sections as $section)
                                            <option value="{{ $section->slug }}">{{ $section->parent ? $section->parent->localized('title').' › ' : '' }}{{ $section->localized('title') }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                {{-- One label list per section; only the chosen section's is sent. --}}
                                @foreach ($sections as $section)
                                    @if ($section->prefix_type)
                                        <div x-show="section === @js($section->slug)" x-cloak>
                                            <x-input-label :for="'prefix-'.$item->id.'-'.$section->id" :value="__('admin.forums.questions.fields.label')" />
                                            <select id="prefix-{{ $item->id }}-{{ $section->id }}" name="prefix" :disabled="section !== @js($section->slug)" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">
                                                @unless ($section->prefix_required)<option value="">{{ __('admin.forums.questions.no_label') }}</option>@endunless
                                                @foreach ($section->prefixChoices() as $key => $name)
                                                    <option value="{{ $key }}" @selected($item->forum_prefix === (string) $key && $item->forum_category_id === $section->id)>{{ $name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                            @if (filled($item->forum_answer))
                                <div>
                                    <label class="inline-flex items-center gap-2 text-sm font-medium text-gray-700">
                                        <input type="hidden" name="with_answer" value="0">
                                        <input type="checkbox" name="with_answer" value="1" @checked($item->forum_with_answer) class="rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                                        {{ __('admin.forums.questions.fields.with_answer') }}
                                    </label>
                                    <textarea name="answer" rows="5" maxlength="6000" dir="auto" aria-label="{{ __('admin.forums.questions.fields.answer') }}" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">{{ $item->forum_answer }}</textarea>
                                </div>
                            @endif
                            <div class="flex flex-wrap items-center gap-3">
                                <x-primary-button>{{ __('admin.forums.questions.publish') }}</x-primary-button>
                                <button type="submit" form="discard-{{ $item->id }}" class="rounded-md px-3 py-1.5 text-sm font-medium text-red-700 ring-1 ring-red-200 hover:bg-red-50">{{ __('admin.forums.questions.discard') }}</button>
                            </div>
                        </form>
                        <form id="discard-{{ $item->id }}" method="POST" action="{{ route('admin.knowledge.forum.discard', $item) }}" class="hidden">@csrf</form>
                    @else
                        <p class="mt-2 font-medium text-gray-900" dir="auto">{{ $item->forum_title ?: \Illuminate\Support\Str::limit($item->forum_question, 120) }}</p>
                        <p class="mt-1 whitespace-pre-line break-words text-sm text-gray-600" dir="auto">{{ \Illuminate\Support\Str::limit($item->forum_question, 600) }}</p>
                        <p class="mt-2 text-xs text-gray-500">
                            {{ __('admin.forums.questions.statuses.'.$item->forum_status) }}
                            @if ($item->forumThread)
                                · <a href="{{ $item->forumThread->url() }}" target="_blank" rel="noopener" class="text-brand-700 underline">{{ __('admin.forums.questions.view_thread') }}</a>
                            @endif
                        </p>
                    @endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $questions->links() }}</div>
    @endif
</x-layouts.admin>
