<x-layouts.admin :title="__('knowledge.admin.nav.chat')">
    <x-admin.section-tabs section="knowledge" />
    @include('admin.knowledge._status')

    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-3xl text-sm text-gray-600">{{ __('knowledge.admin.chat.intro') }}</p>
        @if ($messages)
            <form method="POST" action="{{ route('admin.knowledge.chat.clear') }}">
                @csrf
                @method('DELETE')
                <x-secondary-button type="submit" data-test="knowledge-chat-clear">{{ __('knowledge.admin.chat.clear') }}</x-secondary-button>
            </form>
        @endif
    </div>
    @unless ($aiReady)
        <p class="mt-3 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('knowledge.admin.sources.ai_off') }}</p>
    @endunless

    <section class="mt-4 flex max-w-3xl flex-col overflow-hidden rounded-lg border border-gray-200 bg-white" aria-label="{{ __('knowledge.admin.nav.chat') }}">
        <ol class="max-h-[60vh] min-h-48 space-y-3 overflow-y-auto bg-gray-50 p-4" x-data x-init="$el.scrollTop = $el.scrollHeight" data-test="knowledge-chat-messages">
            @forelse ($messages as $message)
                @if ($message['from'] === 'me')
                    <li class="flex justify-end">
                        <div class="max-w-[85%] rounded-2xl rounded-ee-sm bg-brand-700 px-3 py-2 text-sm text-white">
                            <p class="sr-only">{{ __('knowledge.admin.chat.you') }}</p>
                            <p class="whitespace-pre-line" dir="auto">{{ $message['text'] }}</p>
                        </div>
                    </li>
                @else
                    <li class="flex justify-start" data-test="knowledge-chat-reply">
                        <div class="max-w-[85%] rounded-2xl rounded-es-sm bg-white px-3 py-2 text-sm text-gray-900 ring-1 ring-gray-200">
                            <p class="sr-only">{{ __('knowledge.admin.chat.assistant') }}</p>
                            <p class="whitespace-pre-line" dir="auto">{{ $message['text'] }}</p>
                            @foreach ($message['sources'] ?? [] as $source)
                                <a href="{{ $source['url'] }}" target="_blank" rel="noopener" class="mt-1 block text-xs text-brand-700 underline">{{ $source['title'] }}</a>
                            @endforeach
                            <p class="mt-1 text-[11px] text-gray-500">{{ __('knowledge.admin.test.kinds.'.$message['kind']) }} · {{ __('knowledge.admin.test.took', ['ms' => $message['ms']]) }}</p>
                        </div>
                    </li>
                @endif
            @empty
                <li class="py-8 text-center text-sm text-gray-500">{{ __('knowledge.admin.chat.empty') }}</li>
            @endforelse
        </ol>

        <form method="POST" action="{{ route('admin.knowledge.chat.say') }}" class="space-y-2 border-t border-gray-200 p-3" data-test="knowledge-chat-form">
            @csrf
            <div class="flex items-end gap-2">
                <label for="chat-message" class="sr-only">{{ __('knowledge.admin.chat.placeholder') }}</label>
                <textarea id="chat-message" name="message" rows="2" dir="auto" required maxlength="1000" autofocus
                          placeholder="{{ __('knowledge.admin.chat.placeholder') }}"
                          @keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $el.form.requestSubmit() }"
                          class="block w-full rounded-md border-gray-300 text-sm shadow-sm">{{ old('message') }}</textarea>
                <x-primary-button>{{ __('knowledge.admin.chat.send') }}</x-primary-button>
            </div>
            <div class="flex flex-wrap items-end gap-3 text-sm">
                <div>
                    <x-input-label for="chat-locale" :value="__('knowledge.admin.test.locale')" />
                    <select id="chat-locale" name="locale" class="mt-1 rounded-md border-gray-300 text-sm shadow-sm">
                        @foreach (['ar', 'en'] as $locale)
                            <option value="{{ $locale }}" @selected(old('locale', $options['locale']) === $locale)>{{ __('telegram.admin.chats.languages.'.$locale) }}</option>
                        @endforeach
                    </select>
                </div>
                @can(\App\Enums\Permission::UsersView->value)
                    <div>
                        <x-input-label for="chat-member" :value="__('knowledge.admin.test.member')" />
                        <x-text-input id="chat-member" name="member" type="email" :value="old('member', $options['member'])" dir="ltr" class="mt-1 block w-64 text-sm" />
                    </div>
                @endcan
            </div>
            <p class="text-xs text-gray-500">{{ __('knowledge.admin.chat.one_by_one') }}</p>
        </form>
    </section>
</x-layouts.admin>
