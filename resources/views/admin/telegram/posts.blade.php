<x-layouts.admin :title="__('telegram.admin.nav.posts')">
    <x-admin.section-tabs section="telegram" />
    @include('admin.telegram._status')
    @php($zone = config('saas.business_timezone'))

    <p class="max-w-3xl text-sm text-gray-600">{{ __('telegram.admin.posts.intro') }}</p>

    <div class="mt-4 grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
        {{-- A post written by staff, for the channels and groups chosen, now or later. --}}
        <details @class(['rounded-lg border border-gray-200 bg-white', 'open' => $errors->any()]) @if ($errors->any()) open @endif data-test="telegram-post-form">
            <summary class="cursor-pointer px-4 py-3 text-sm font-semibold">@svg('lucide-plus', 'me-1 inline h-4 w-4', ['aria-hidden' => 'true']){{ __('telegram.admin.posts.manual.title') }}</summary>
            <form method="POST" action="{{ route('admin.telegram.posts.store') }}" enctype="multipart/form-data" class="space-y-4 border-t border-gray-100 p-4 text-sm" x-data="{ when: @js(old('when', 'slot')) }">
                @csrf
                @if ($chats->isEmpty())
                    <p class="text-amber-800">{{ __('telegram.admin.posts.manual.no_chats') }}</p>
                @else
                    <fieldset>
                        <legend class="text-xs font-medium text-gray-600">{{ __('telegram.admin.posts.manual.chats') }}</legend>
                        <div class="mt-1 grid gap-2 sm:grid-cols-2">
                            @foreach ($chats as $chat)
                                <label class="flex items-center gap-2 rounded-md border border-gray-200 px-3 py-2"><input type="checkbox" name="chats[]" value="{{ $chat->id }}" @checked(in_array($chat->id, (array) old('chats', $chats->pluck('id')->all()))) class="rounded border-gray-300"> <span dir="auto">{{ $chat->title }}</span> <span class="text-xs text-gray-500">{{ __('telegram.admin.chats.languages.'.$chat->language) }}</span></label>
                            @endforeach
                        </div>
                        <x-input-error :messages="$errors->get('chats')" class="mt-1" />
                    </fieldset>
                    <div>
                        <label for="post-text" class="text-xs font-medium text-gray-600">{{ __('telegram.admin.posts.manual.text') }}</label>
                        <textarea id="post-text" name="text" rows="6" maxlength="3500" required dir="auto" class="mt-1 block w-full rounded-md border-gray-300 text-sm">{{ old('text') }}</textarea>
                        <p class="mt-1 text-xs text-gray-500">{{ __('telegram.admin.posts.manual.text_hint') }}</p>
                        <x-input-error :messages="$errors->get('text')" class="mt-1" />
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="post-button-label" class="text-xs font-medium text-gray-600">{{ __('telegram.admin.posts.manual.button_label') }}</label>
                            <input id="post-button-label" name="button_label" maxlength="40" value="{{ old('button_label') }}" dir="auto" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                        </div>
                        <div>
                            <label for="post-button-url" class="text-xs font-medium text-gray-600">{{ __('telegram.admin.posts.manual.button_url') }}</label>
                            <input id="post-button-url" name="button_url" type="url" maxlength="500" value="{{ old('button_url') }}" dir="ltr" placeholder="https://example.com/…" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                        </div>
                        <x-input-error :messages="array_merge($errors->get('button_label'), $errors->get('button_url'))" class="sm:col-span-2" />
                    </div>
                    <div>
                        <label for="post-image" class="text-xs font-medium text-gray-600">{{ __('telegram.admin.posts.manual.image') }}</label>
                        <input id="post-image" name="image" type="file" accept="image/png,image/jpeg,image/webp" class="mt-1 block w-full text-xs">
                        <x-input-error :messages="$errors->get('image')" class="mt-1" />
                    </div>
                    <fieldset>
                        <legend class="text-xs font-medium text-gray-600">{{ __('telegram.admin.posts.manual.when') }}</legend>
                        <div class="mt-1 flex flex-wrap gap-4">
                            @foreach (['slot', 'now', 'at'] as $option)
                                <label class="flex items-center gap-2"><input type="radio" name="when" value="{{ $option }}" x-model="when" class="border-gray-300"> {{ __('telegram.admin.posts.manual.when_'.$option) }}</label>
                            @endforeach
                        </div>
                        <input type="datetime-local" name="at" value="{{ old('at') }}" x-show="when === 'at'" x-cloak :required="when === 'at'" dir="ltr" class="mt-2 rounded-md border-gray-300 text-sm" aria-label="{{ __('telegram.admin.posts.manual.when_at') }}">
                        <x-input-error :messages="$errors->get('at')" class="mt-1" />
                    </fieldset>
                    <x-primary-button>{{ __('telegram.admin.posts.manual.save') }}</x-primary-button>
                @endif
            </form>
        </details>

        {{-- How far apart posts to the same chat go. --}}
        @can(\App\Enums\Permission::SettingsManage->value)
            <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-4 rounded-lg border border-gray-200 bg-white p-4 text-sm" data-test="telegram-post-interval">
                @csrf
                @method('PUT')
                <input type="hidden" name="back" value="telegram-posts">
                @include('admin.settings._group', ['group' => 'telegram_posts'])
                <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
            </form>
        @endcan
    </div>

    <nav class="mt-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('telegram.admin.posts.filter') }}">
        <a href="{{ route('admin.telegram.posts') }}" @class(['rounded-full px-3 py-1 ring-1', 'bg-brand-50 font-medium text-brand-800 ring-brand-200' => $status === null, 'text-gray-600 ring-gray-200 hover:bg-gray-50' => $status !== null])>{{ __('telegram.admin.posts.all') }}</a>
        @foreach (\App\Models\TelegramPost::STATUSES as $option)
            <a href="{{ route('admin.telegram.posts', ['status' => $option]) }}" @class(['rounded-full px-3 py-1 ring-1', 'bg-brand-50 font-medium text-brand-800 ring-brand-200' => $status === $option, 'text-gray-600 ring-gray-200 hover:bg-gray-50' => $status !== $option])>
                {{ __('telegram.admin.posts.statuses.'.$option) }} <span class="text-xs">({{ $counts[$option] ?? 0 }})</span>
            </a>
        @endforeach
    </nav>

    {{-- Several at once: the boxes on the posts belong to this form. --}}
    <form id="telegram-posts-bulk" method="POST" action="{{ route('admin.telegram.posts.bulk') }}" x-data="{ selected: [], all: @js($posts->getCollection()->pluck('id')) }"
          @change.window="if ($event.target.matches('[data-post-box]')) selected = [...document.querySelectorAll('[data-post-box]:checked')].map((box) => Number(box.value))"
          @submit="if ($event.submitter?.value === 'reject' && ! confirm(@js(__('telegram.admin.posts.bulk.reject_confirm')))) $event.preventDefault()"
          class="mt-4 flex flex-wrap items-center gap-2 rounded-t-lg border border-b-0 border-gray-200 bg-gray-50 px-4 py-2 text-sm" data-test="telegram-posts-bulk">
        @csrf
        <label class="flex items-center gap-2"><input type="checkbox" class="rounded border-gray-300" @change="document.querySelectorAll('[data-post-box]').forEach((box) => box.checked = $event.target.checked); selected = $event.target.checked ? [...all] : []"> {{ __('telegram.admin.posts.bulk.select_all') }}</label>
        <span x-show="selected.length" x-cloak class="text-gray-600" x-text="@js(__('telegram.admin.posts.bulk.selected', ['count' => '__N__'])).replace('__N__', selected.length)"></span>
        <div class="ms-auto flex flex-wrap gap-2" x-show="selected.length" x-cloak>
            @foreach (['now' => ['lucide-send', 'bg-brand-600 text-on-primary hover:bg-brand-700'], 'send' => ['lucide-timer', 'bg-white text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50'], 'awaiting' => ['lucide-hourglass', 'bg-white text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50'], 'reject' => ['lucide-x', 'bg-white text-red-700 ring-1 ring-red-200 hover:bg-red-50']] as $decision => [$icon, $classes])
                <button type="submit" name="decision" value="{{ $decision }}" class="inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 font-medium {{ $classes }}" data-test="telegram-posts-bulk-{{ $decision }}">@svg($icon, 'h-4 w-4 rtl:-scale-x-100', ['aria-hidden' => 'true']) {{ __('telegram.admin.posts.bulk.'.$decision) }}</button>
            @endforeach
        </div>
    </form>
    <ul class="divide-y divide-gray-100 overflow-hidden rounded-b-lg border border-gray-200 bg-white">
        @forelse ($posts as $post)
            <li class="flex flex-wrap items-start justify-between gap-3 px-4 py-3" data-test="telegram-post">
                <input type="checkbox" form="telegram-posts-bulk" name="ids[]" value="{{ $post->id }}" data-post-box class="mt-1 rounded border-gray-300" aria-label="{{ __('telegram.admin.posts.bulk.select') }}">
                <div class="min-w-0 flex-1">
                    <p class="text-xs text-gray-500">
                        <span dir="ltr">{{ ($post->sent_at ?? $post->scheduled_at ?? $post->created_at)->setTimezone($zone)->format('Y-m-d H:i') }}</span>
                        · <span dir="auto">{{ $post->chat?->title }}</span>
                        · {{ __('telegram.admin.posts.events.'.$post->event) }}
                    </p>
                    <p class="mt-1 line-clamp-3 whitespace-pre-line text-sm text-gray-800" dir="auto">{{ strip_tags($post->text) }}</p>
                    @if ($post->error)
                        <p class="mt-1 text-xs text-red-700" dir="ltr">{{ $post->error }}</p>
                    @endif
                    {{-- Not sent yet: its words, button and (scheduled) time can still change. --}}
                    @if ($post->status !== 'queued')
                        <details class="mt-2" data-test="telegram-post-edit" @if ($errors->any() && old('post_id') == $post->id) open @endif>
                            <summary class="inline-flex cursor-pointer items-center gap-1 text-xs font-medium text-brand-700">@svg('lucide-pencil', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('telegram.admin.posts.edit.open') }}</summary>
                            <form method="POST" action="{{ route('admin.telegram.posts.update', $post) }}" class="mt-2 space-y-3 rounded-md border border-gray-200 bg-gray-50 p-3 text-sm">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="post_id" value="{{ $post->id }}">
                                <div>
                                    <label for="post-{{ $post->id }}-text" class="text-xs font-medium text-gray-600">{{ __('telegram.admin.posts.manual.text') }}</label>
                                    <textarea id="post-{{ $post->id }}-text" name="text" rows="8" maxlength="4000" required dir="auto" class="mt-1 block w-full rounded-md border-gray-300 font-mono text-xs">{{ old('post_id') == $post->id ? old('text') : $post->text }}</textarea>
                                    <p class="mt-1 text-xs text-gray-500">{{ __('telegram.admin.posts.edit.hint') }}</p>
                                </div>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <input name="button_label" maxlength="80" value="{{ $post->button_label }}" dir="auto" placeholder="{{ __('telegram.admin.posts.manual.button_label') }}" aria-label="{{ __('telegram.admin.posts.manual.button_label') }}" class="rounded-md border-gray-300 text-sm">
                                    <input name="button_url" type="url" maxlength="500" value="{{ $post->button_url }}" dir="ltr" placeholder="{{ __('telegram.admin.posts.manual.button_url') }}" aria-label="{{ __('telegram.admin.posts.manual.button_url') }}" class="rounded-md border-gray-300 text-sm">
                                </div>
                                <label class="block text-xs font-medium text-gray-600">{{ __($post->status === 'scheduled' ? 'telegram.admin.posts.edit.time' : 'telegram.admin.posts.edit.reschedule') }}
                                    <input type="datetime-local" name="scheduled_at" @required($post->status === 'scheduled') value="{{ $post->scheduled_at?->setTimezone($zone)->format('Y-m-d\TH:i') }}" dir="ltr" class="mt-1 block rounded-md border-gray-300 text-sm">
                                </label>
                                @if (old('post_id') == $post->id)<x-input-error :messages="$errors->all()" />@endif
                                <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
                            </form>
                        </details>
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span @class(['rounded-full px-2 py-0.5 font-medium',
                        'bg-green-50 text-green-700' => $post->status === 'sent',
                        'bg-amber-50 text-amber-800' => in_array($post->status, ['awaiting_approval', 'queued'], true),
                        'bg-accent/10 text-brand-800' => $post->status === 'scheduled',
                        'bg-red-50 text-red-700' => $post->status === 'failed',
                        'bg-gray-100 text-gray-600' => $post->status === 'rejected'])>{{ __('telegram.admin.posts.statuses.'.$post->status) }}</span>
                    @if ($link = $post->link())
                        <a href="{{ $link }}" target="_blank" rel="noopener" class="text-brand-700 underline">{{ __('telegram.admin.posts.open') }}</a>
                    @endif
                    @if (in_array($post->status, ['awaiting_approval', 'scheduled', 'failed', 'rejected', 'sent'], true))
                        <form method="POST" action="{{ route('admin.telegram.posts.decide', $post) }}">
                            @csrf
                            <button type="submit" name="decision" value="now" class="inline-flex items-center gap-1 rounded-md bg-brand-600 px-2 py-1 font-medium text-on-primary hover:bg-brand-700" data-test="telegram-post-now">@svg('lucide-send', 'h-3.5 w-3.5 rtl:-scale-x-100', ['aria-hidden' => 'true']){{ __($post->status === 'sent' ? 'telegram.admin.posts.send_again' : 'telegram.admin.posts.send_now') }}</button>
                        </form>
                    @endif
                    @if (in_array($post->status, ['scheduled', 'failed', 'rejected', 'sent'], true))
                        <form method="POST" action="{{ route('admin.telegram.posts.decide', $post) }}">
                            @csrf
                            <button type="submit" name="decision" value="awaiting" class="rounded-md px-2 py-1 text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50" data-test="telegram-post-awaiting">{{ __('telegram.admin.posts.to_awaiting') }}</button>
                        </form>
                    @endif
                    @if (in_array($post->status, ['awaiting_approval', 'failed'], true))
                        <form method="POST" action="{{ route('admin.telegram.posts.decide', $post) }}">
                            @csrf
                            <button type="submit" name="decision" value="send" class="rounded-md px-2 py-1 font-medium text-brand-800 ring-1 ring-brand-200 hover:bg-brand-50">{{ __($post->status === 'failed' ? 'telegram.admin.posts.retry' : 'telegram.admin.posts.approve') }}</button>
                        </form>
                    @endif
                    @if (in_array($post->status, ['awaiting_approval', 'scheduled'], true))
                        <form method="POST" action="{{ route('admin.telegram.posts.decide', $post) }}">
                            @csrf
                            <button type="submit" name="decision" value="reject" class="rounded-md px-2 py-1 text-red-700 ring-1 ring-gray-200 hover:bg-gray-50">{{ __($post->status === 'scheduled' ? 'telegram.admin.posts.cancel' : 'telegram.admin.posts.reject') }}</button>
                        </form>
                    @endif
                </div>
            </li>
        @empty
            <li class="px-4 py-6 text-sm text-gray-500">{{ __('telegram.admin.posts.empty') }}</li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $posts->links() }}</div>
</x-layouts.admin>
