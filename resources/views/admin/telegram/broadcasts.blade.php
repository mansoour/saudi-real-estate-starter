<x-layouts.admin :title="__('telegram.admin.nav.broadcasts')">
    <x-admin.section-tabs section="telegram" />
    @include('admin.telegram._status')
    @php($zone = config('saas.business_timezone'))

    <div class="grid gap-6 xl:grid-cols-5">
        <form method="POST" action="{{ route('admin.telegram.broadcasts.store') }}" class="space-y-4 rounded-lg border border-gray-200 bg-white p-5 xl:col-span-3" data-test="telegram-broadcast-form">
            @csrf
            <h2 class="font-semibold">{{ __('telegram.admin.broadcasts.new') }}</h2>
            <p class="text-xs text-gray-500">{{ __('telegram.admin.broadcasts.intro') }}</p>

            @if ($chats->isEmpty())
                <p class="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800">{{ __('telegram.admin.broadcasts.no_chats') }}</p>
            @else
                <fieldset>
                    <legend class="text-sm font-medium text-gray-700">{{ __('telegram.admin.broadcasts.chats') }}</legend>
                    <div class="mt-2 grid gap-2 sm:grid-cols-2">
                        @foreach ($chats as $chat)
                            <label class="flex items-start gap-2 text-sm">
                                <input type="checkbox" name="chat_ids[]" value="{{ $chat->id }}" @checked(in_array($chat->id, old('chat_ids', []))) class="mt-0.5 rounded border-gray-300">
                                <span><span dir="auto">{{ $chat->title }}</span><span class="block text-xs text-gray-500">{{ __('telegram.admin.chats.languages.'.$chat->language) }} · {{ $chat->bot->name }}</span></span>
                            </label>
                        @endforeach
                    </div>
                    <x-input-error :messages="$errors->get('chat_ids')" class="mt-1" />
                </fieldset>
            @endif

            <div class="grid gap-4 lg:grid-cols-2">
                @foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $direction)
                    <div lang="{{ $locale }}">
                        <x-input-label :for="'text_'.$locale" :value="__('telegram.admin.broadcasts.text_in.'.$locale)" />
                        <textarea id="text_{{ $locale }}" name="text_{{ $locale }}" rows="7" dir="{{ $direction }}" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">{{ old('text_'.$locale) }}</textarea>
                        <x-input-error :messages="$errors->get('text_'.$locale)" class="mt-1" />
                        <x-input-label :for="'button_label_'.$locale" :value="__('telegram.admin.broadcasts.button_in.'.$locale)" class="mt-2" />
                        <x-text-input :id="'button_label_'.$locale" :name="'button_label_'.$locale" :value="old('button_label_'.$locale)" :dir="$direction" class="mt-1 block w-full text-sm" />
                        <x-input-error :messages="$errors->get('button_label_'.$locale)" class="mt-1" />
                    </div>
                @endforeach
            </div>
            <p class="text-xs text-gray-500">{{ __('telegram.admin.broadcasts.format_hint') }}</p>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="button_url" :value="__('telegram.admin.broadcasts.button_url')" />
                    <x-text-input id="button_url" name="button_url" type="url" :value="old('button_url')" dir="ltr" placeholder="https://" class="mt-1 block w-full text-sm" />
                    <x-input-error :messages="$errors->get('button_url')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="send_at" :value="__('telegram.admin.broadcasts.send_at')" />
                    <x-text-input id="send_at" name="send_at" type="datetime-local" :value="old('send_at')" dir="ltr" class="mt-1 block w-full text-sm" />
                    <p class="mt-1 text-xs text-gray-500">{{ __('telegram.admin.broadcasts.send_at_hint', ['zone' => $zone]) }}</p>
                    <x-input-error :messages="$errors->get('send_at')" class="mt-1" />
                </div>
            </div>
            <x-primary-button :disabled="$chats->isEmpty()">{{ __('telegram.admin.broadcasts.submit') }}</x-primary-button>
        </form>

        <section class="xl:col-span-2" aria-labelledby="broadcasts-title">
            <h2 id="broadcasts-title" class="font-semibold">{{ __('telegram.admin.broadcasts.recent') }}</h2>
            <ul class="mt-3 divide-y divide-gray-100 overflow-hidden rounded-lg border border-gray-200 bg-white">
                @forelse ($broadcasts as $broadcast)
                    <li class="px-4 py-3 text-sm" data-test="telegram-broadcast">
                        <p class="line-clamp-2 text-gray-800" dir="auto">{{ strip_tags($broadcast->text_ar ?: $broadcast->text_en) }}</p>
                        <p class="mt-1 flex flex-wrap items-center gap-2 text-xs text-gray-500">
                            <span dir="ltr">{{ ($broadcast->sent_at ?? $broadcast->send_at)?->setTimezone($zone)->format('Y-m-d H:i') }}</span>
                            @if ($broadcast->status === 'scheduled')
                                <span class="rounded-full bg-amber-50 px-2 py-0.5 font-medium text-amber-800">{{ __('telegram.admin.broadcasts.scheduled') }}</span>
                                <form method="POST" action="{{ route('admin.telegram.broadcasts.destroy', $broadcast) }}" onsubmit="return confirm(@js(__('telegram.admin.broadcasts.cancel_confirm')))">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-700 underline">{{ __('telegram.admin.broadcasts.cancel') }}</button>
                                </form>
                            @else
                                <span>{{ trans_choice('telegram.admin.broadcasts.delivered', $broadcast->sent_count, ['count' => $broadcast->sent_count]) }}</span>
                                @if ($broadcast->failed_count)
                                    <a href="{{ route('admin.telegram.posts', ['status' => 'failed']) }}" class="text-red-700 underline">{{ trans_choice('telegram.admin.broadcasts.failed', $broadcast->failed_count, ['count' => $broadcast->failed_count]) }}</a>
                                @endif
                            @endif
                        </p>
                    </li>
                @empty
                    <li class="px-4 py-6 text-sm text-gray-500">{{ __('telegram.admin.broadcasts.empty') }}</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-layouts.admin>
