<x-layouts.admin :title="__('telegram.admin.nav.title')">
    <x-admin.section-tabs section="telegram" />
    @include('admin.telegram._status')

    <p class="max-w-3xl text-sm text-gray-600">{{ __('telegram.admin.bots.intro') }}</p>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <section class="space-y-4 lg:col-span-2" aria-labelledby="bots-title">
            <h2 id="bots-title" class="font-semibold">{{ __('telegram.admin.bots.title') }}</h2>
            @forelse ($bots as $bot)
                <article class="rounded-lg border border-gray-200 bg-white p-4" data-test="telegram-bot">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-medium text-gray-900">{{ $bot->name }}
                                @if ($bot->username)
                                    <a href="https://t.me/{{ $bot->username }}" target="_blank" rel="noopener" class="ms-1 text-sm font-normal text-brand-700 hover:underline" dir="ltr">{{ '@'.$bot->username }}</a>
                                @endif
                            </p>
                            <p class="mt-0.5 text-xs text-gray-500" dir="ltr">{{ $bot->maskedToken() }}</p>
                            @if ($bot->serves_members)
                                <p class="mt-1 text-xs font-medium text-brand-700">{{ __('telegram.admin.bots.members_bot', ['count' => $bot->users_count, 'linked' => $bot->linked_users_count]) }}</p>
                            @endif
                            <p class="mt-1 text-xs text-gray-600">
                                {{ trans_choice('telegram.admin.bots.chats_approved', $bot->approved_chats_count, ['count' => $bot->approved_chats_count]) }}
                                @if ($bot->pending_chats_count)
                                    · <a href="{{ route('admin.telegram.chats') }}" class="font-medium text-amber-700 hover:underline">{{ trans_choice('telegram.admin.bots.chats_pending', $bot->pending_chats_count, ['count' => $bot->pending_chats_count]) }}</a>
                                @endif
                            </p>
                        </div>
                        <span @class(['rounded-full px-2 py-0.5 text-xs font-medium', 'bg-green-50 text-green-700' => $bot->is_active && ! $bot->last_error, 'bg-red-50 text-red-700' => $bot->is_active && $bot->last_error, 'bg-gray-100 text-gray-600' => ! $bot->is_active])>
                            {{ __('telegram.admin.bots.states.'.(! $bot->is_active ? 'off' : ($bot->last_error ? 'error' : 'on'))) }}
                        </span>
                    </div>
                    @if ($bot->last_error)
                        <p class="mt-2 rounded-md bg-red-50 px-3 py-2 text-xs text-red-800">{{ __('telegram.admin.bots.webhook_error') }} <span dir="ltr">{{ $bot->last_error }}</span></p>
                    @endif
                    <div class="mt-3 flex flex-wrap items-end gap-3 border-t border-gray-100 pt-3">
                        <form method="POST" action="{{ route('admin.telegram.bots.update', $bot) }}" class="flex flex-wrap items-end gap-3">
                            @csrf
                            @method('PUT')
                            <div>
                                <x-input-label :for="'bot-name-'.$bot->id" :value="__('telegram.admin.bots.name')" />
                                <x-text-input :id="'bot-name-'.$bot->id" name="name" :value="$bot->name" class="mt-1 block w-48 text-sm" required />
                            </div>
                            <label class="flex items-center gap-2 pb-2 text-sm">
                                <input type="hidden" name="is_active" value="0">
                                <input type="checkbox" name="is_active" value="1" @checked($bot->is_active) class="rounded border-gray-300">
                                {{ __('telegram.admin.bots.active') }}
                            </label>
                            <label class="flex items-center gap-2 pb-2 text-sm" title="{{ __('telegram.admin.bots.serves_members_hint') }}">
                                <input type="hidden" name="serves_members" value="0">
                                <input type="checkbox" name="serves_members" value="1" @checked($bot->serves_members) class="rounded border-gray-300">
                                {{ __('telegram.admin.bots.serves_members') }}
                            </label>
                            <x-secondary-button type="submit">{{ __('ui.actions.save') }}</x-secondary-button>
                        </form>
                        <form method="POST" action="{{ route('admin.telegram.bots.webhook', $bot) }}">
                            @csrf
                            <button type="submit" class="pb-2 text-sm text-brand-700 underline">{{ __('telegram.admin.bots.webhook_again') }}</button>
                        </form>
                        <form method="POST" action="{{ route('admin.telegram.bots.destroy', $bot) }}" onsubmit="return confirm(@js(__('telegram.admin.bots.remove_confirm')))" class="ms-auto">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="pb-2 text-sm text-red-700 underline">{{ __('telegram.admin.bots.remove') }}</button>
                        </form>
                    </div>
                </article>
            @empty
                <p class="rounded-lg border border-dashed border-gray-300 bg-white p-6 text-sm text-gray-500">{{ __('telegram.admin.bots.empty') }}</p>
            @endforelse
        </section>

        <section aria-labelledby="add-bot-title" class="space-y-3">
            <form method="POST" action="{{ route('admin.telegram.bots.store') }}" class="space-y-4 rounded-lg border border-gray-200 bg-white p-4" data-test="telegram-add-bot">
                @csrf
                <h2 id="add-bot-title" class="font-semibold">{{ __('telegram.admin.bots.add') }}</h2>
                <div>
                    <x-input-label for="name" :value="__('telegram.admin.bots.name')" />
                    <x-text-input id="name" name="name" :value="old('name')" class="mt-1 block w-full" required />
                    <x-input-error :messages="$errors->get('name')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="token" :value="__('telegram.admin.bots.token')" />
                    <x-text-input id="token" name="token" type="password" autocomplete="off" dir="ltr" class="mt-1 block w-full" required />
                    <p class="mt-1 text-xs text-gray-500">{{ __('telegram.admin.bots.token_hint') }}</p>
                    <x-input-error :messages="$errors->get('token')" class="mt-1" />
                </div>
                <x-primary-button>{{ __('telegram.admin.bots.add_submit') }}</x-primary-button>
            </form>
            <div class="rounded-lg bg-gray-50 p-4 text-xs leading-relaxed text-gray-600">
                <p class="font-medium text-gray-800">{{ __('telegram.admin.bots.howto_title') }}</p>
                <ol class="mt-2 list-decimal space-y-1 ps-4">
                    @foreach (__('telegram.admin.bots.howto') as $step)
                        <li>{{ $step }}</li>
                    @endforeach
                </ol>
            </div>
        </section>
    </div>
</x-layouts.admin>
