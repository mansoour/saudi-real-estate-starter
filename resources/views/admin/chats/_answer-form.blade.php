{{-- One auto-reply: its command and/or keywords, its text in Arabic and English, an optional button.
     Errors show under the new reply's form (an edited one keeps its values on the page). --}}
@php($key = $reply->exists ? $reply->id : 'new')
<form method="POST" action="{{ $reply->exists ? route('admin.chats.answers.update', $reply) : route('admin.chats.answers.store') }}" class="space-y-3 text-sm">
    @csrf
    @if ($reply->exists) @method('PUT') @endif
    <div class="grid gap-3 sm:grid-cols-3">
        <div>
            <x-input-label :for="'command-'.$key" :value="__('chats.admin.answers.command')" />
            <div class="mt-1 flex items-center gap-1" dir="ltr"><span class="text-gray-500">/</span>
                <x-text-input :id="'command-'.$key" name="command" :value="$reply->command" pattern="[a-z0-9_]+" class="block w-full text-sm" />
            </div>
            <p class="mt-1 text-xs text-gray-500">{{ __('chats.admin.answers.command_hint') }}</p>
            @unless ($reply->exists)<x-input-error :messages="$errors->get('command')" class="mt-1" />@endunless
        </div>
        <div class="sm:col-span-2">
            <x-input-label :for="'keywords-'.$key" :value="__('chats.admin.answers.keywords')" />
            <textarea id="keywords-{{ $key }}" name="keywords" rows="2" dir="auto" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">{{ implode("\n", $reply->keywords ?? []) }}</textarea>
            <p class="mt-1 text-xs text-gray-500">{{ __('chats.admin.answers.keywords_hint') }}</p>
            @unless ($reply->exists)<x-input-error :messages="$errors->get('keywords')" class="mt-1" />@endunless
        </div>
    </div>
    <div class="grid gap-3 lg:grid-cols-2">
        @foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $direction)
            <div lang="{{ $locale }}">
                <x-input-label :for="'reply-'.$locale.'-'.$key" :value="__('chats.admin.answers.reply_in.'.$locale)" />
                <textarea id="reply-{{ $locale }}-{{ $key }}" name="reply_{{ $locale }}" rows="4" dir="{{ $direction }}" @if ($locale === 'ar') required @endif
                          class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">{{ $reply->{'reply_'.$locale} }}</textarea>
                @unless ($reply->exists)<x-input-error :messages="$errors->get('reply_'.$locale)" class="mt-1" />@endunless
                <x-input-label :for="'description-'.$locale.'-'.$key" :value="__('chats.admin.answers.description_in.'.$locale)" class="mt-2" />
                <x-text-input :id="'description-'.$locale.'-'.$key" :name="'description_'.$locale" :value="$reply->{'description_'.$locale}" maxlength="60" :dir="$direction" class="mt-1 block w-full text-sm" />
                <p class="mt-1 text-xs text-gray-500">{{ __('chats.admin.answers.description_hint') }}</p>
                <x-input-label :for="'button-'.$locale.'-'.$key" :value="__('telegram.admin.broadcasts.button_in.'.$locale)" class="mt-2" />
                <x-text-input :id="'button-'.$locale.'-'.$key" :name="'button_label_'.$locale" :value="$reply->{'button_label_'.$locale}" :dir="$direction" class="mt-1 block w-full text-sm" />
            </div>
        @endforeach
    </div>
    <div class="flex flex-wrap items-end gap-3">
        <div class="min-w-64 flex-1">
            <x-input-label :for="'url-'.$key" :value="__('telegram.admin.broadcasts.button_url')" />
            <x-text-input :id="'url-'.$key" name="button_url" type="url" :value="$reply->button_url" dir="ltr" placeholder="https://" class="mt-1 block w-full text-sm" />
        </div>
        <div>
            <x-input-label :for="'order-'.$key" :value="__('chats.admin.answers.order')" />
            <x-text-input :id="'order-'.$key" name="sort_order" type="number" min="0" :value="$reply->sort_order ?? 0" dir="ltr" class="mt-1 block w-20 text-sm" />
        </div>
        <label class="flex items-center gap-2 pb-2">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked($reply->is_active) class="rounded border-gray-300">
            {{ __('chats.admin.answers.on') }}
        </label>
        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
    </div>
    <p class="text-xs text-gray-500">{{ __('telegram.admin.broadcasts.format_hint') }}</p>
</form>
