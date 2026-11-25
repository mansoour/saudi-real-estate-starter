{{-- One chat, laid out like a messenger: the person's messages on the start side, the bot's and staff's on the end side, oldest at the top with a day between days, the reply box at the bottom; who they are and what staff can do beside it. --}}
<x-layouts.admin :title="$person->displayName()">
    <x-admin.section-tabs section="chats" />
    @include('admin.chats._status')
    @php
        $zone = config('saas.business_timezone');
        $manages = auth()->user()->can(\App\Enums\Permission::TelegramManage->value);
        $paused = $person->ai_paused_until?->isFuture();
        // The page holds the newest 50 (or an older 50): shown oldest first, a day at a time.
        $days = $messages->getCollection()->reverse()->groupBy(fn ($message) => $message->created_at->setTimezone($zone)->toDateString());
        $kind = fn (string $kind) => \Illuminate\Support\Facades\Lang::has('chats.admin.contacts.kinds.'.$kind) ? __('chats.admin.contacts.kinds.'.$kind) : $kind;
        // WhatsApp keeps its own marks (*bold*, _italic_): shown as such, on text escaped first.
        $text = fn (?string $body) => $person->channel === 'whatsapp'
            ? preg_replace(['/(?<![\w*])\*(?!\s)([^*\n]+?)(?<!\s)\*(?![\w*])/u', '/(?<![\w_])_(?!\s)([^_\n]+?)(?<!\s)_(?![\w_])/u'], ['<strong>$1</strong>', '<em>$1</em>'], e((string) $body))
            : e((string) $body);
    @endphp

    <div class="grid min-w-0 grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_18rem]">
        <section class="flex h-[calc(100vh-11rem)] min-h-[30rem] min-w-0 flex-col overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm" aria-labelledby="chat-title">
            {{-- Who the chat is with. --}}
            <header class="flex items-center gap-3 border-b border-gray-200 px-4 py-3">
                <a href="{{ route('admin.chats.inbox') }}" class="rounded-full p-1.5 text-gray-500 hover:bg-gray-100" aria-label="{{ __('admin.common.back') }}">
                    @svg('lucide-arrow-left', 'h-5 w-5 rtl:rotate-180', ['aria-hidden' => 'true'])
                </a>
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-100 font-semibold text-brand-800" aria-hidden="true">{{ mb_strtoupper(mb_substr($person->displayName(), 0, 1)) }}</span>
                <div class="min-w-0 flex-1">
                    <h1 id="chat-title" class="truncate font-semibold text-gray-900" dir="auto">{{ $person->displayName() }}</h1>
                    <p class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-gray-500">
                        @include('admin.chats._channel', ['channel' => $person->channel])
                        @if ($person->phone)<span dir="ltr">{{ $person->phone }}</span>@endif
                        @if ($person->username)<a href="https://t.me/{{ $person->username }}" target="_blank" rel="noopener" class="text-brand-700 hover:underline" dir="ltr">{{ '@'.$person->username }}</a>@endif
                        @if ($person->muted_at)<span class="rounded-full bg-amber-100 px-2 py-0.5 text-amber-800">{{ __('chats.admin.inbox.muted') }}</span>@endif
                        @if ($paused)<span class="rounded-full bg-amber-100 px-2 py-0.5 text-amber-800">{{ __('chats.admin.inbox.paused_until', ['date' => $person->ai_paused_until->setTimezone($zone)->format('Y-m-d H:i')]) }}</span>@endif
                        @if ($person->blocked_at)<span class="rounded-full bg-red-100 px-2 py-0.5 text-red-800">{{ __('chats.admin.contacts.blocked_since', ['date' => $person->blocked_at->setTimezone($zone)->format('Y-m-d')]) }}</span>@endif
                    </p>
                </div>
            </header>

            {{-- The conversation, scrolled to the latest message. --}}
            <div class="flex-1 overflow-y-auto bg-gray-50 px-3 py-4 sm:px-6" x-data="{ image: null }" x-init="$el.scrollTop = $el.scrollHeight" data-test="chat-thread">
                {{-- A picture opened from the chat, over the page. --}}
                <template x-teleport="body">
                    <div x-show="image" x-cloak x-transition.opacity x-effect="image && $nextTick(() => $refs.closeImage.focus())" role="dialog" aria-modal="true" aria-label="{{ __('chats.admin.inbox.image') }}" class="fixed inset-0 z-[70] flex items-center justify-center bg-black/80 p-4 sm:p-8" @click.self="image = null" @keydown.escape.window="image = null" data-test="chat-image-overlay">
                        <button type="button" x-ref="closeImage" class="absolute end-4 top-4 flex h-11 w-11 items-center justify-center rounded-full bg-white/15 text-white hover:bg-white/25 focus-visible:outline focus-visible:outline-2 focus-visible:outline-white" aria-label="{{ __('chats.admin.inbox.image_close') }}" @click="image = null">@svg('lucide-x', 'h-5 w-5', ['aria-hidden' => 'true'])</button>
                        <img x-bind:src="image" alt="{{ __('chats.admin.inbox.image') }}" class="max-h-full max-w-full rounded-xl object-contain">
                    </div>
                </template>

                @if ($messages->nextPageUrl())
                    <p class="mb-4 text-center"><a href="{{ $messages->nextPageUrl() }}" class="rounded-full bg-white px-3 py-1 text-xs font-medium text-brand-700 shadow-sm ring-1 ring-gray-200 hover:bg-gray-50">{{ __('chats.admin.contacts.older') }}</a></p>
                @endif

                @forelse ($days as $day => $dayMessages)
                    @php
                        $date = \Illuminate\Support\Carbon::parse($day, $zone);
                    @endphp
                    <p class="my-4 text-center"><span class="rounded-full bg-gray-200/70 px-3 py-1 text-[11px] font-medium text-gray-600">{{ $date->isToday() ? __('chats.admin.contacts.today') : ($date->isYesterday() ? __('chats.admin.contacts.yesterday') : $date->translatedFormat('j F Y')) }}</span></p>
                    <ol class="space-y-2">
                        @foreach ($dayMessages as $message)
                            @php
                                $in = $message->direction === 'in';
                                $byStaff = $message->kind === 'staff';
                            @endphp
                            <li @class(['flex', 'justify-start' => $in, 'justify-end' => ! $in]) data-test="telegram-message">
                                <div @class([
                                    'max-w-[85%] rounded-2xl px-3.5 py-2 text-sm shadow-sm sm:max-w-[70%]',
                                    'rounded-ss-sm bg-white text-gray-900 ring-1 ring-gray-200' => $in,
                                    'rounded-se-sm bg-brand-700 text-white' => ! $in && $byStaff && ! $message->flagged_at,
                                    'rounded-se-sm bg-brand-50 text-gray-900 ring-1 ring-brand-100' => ! $in && ! $byStaff && ! $message->flagged_at,
                                    'rounded-se-sm bg-red-50 text-gray-900 ring-2 ring-red-300' => ! $in && $message->flagged_at,
                                ])>
                                    @php($mediaKind = $message->media_path ? app(\App\Services\Chats\ChatMedia::class)->kind($message->media_path) : null)
                                    @unless (($in && $message->kind === 'text') || $message->media_path)
                                        <p @class(['mb-0.5 text-[11px] font-medium', 'text-white/80' => $byStaff && ! $message->flagged_at, 'text-gray-500' => ! $byStaff || $message->flagged_at])>
                                            {{ $kind($message->kind) }}@if ($message->staff) · {{ $message->staff->name }}@endif
                                        </p>
                                    @endunless
                                    @if ($mediaKind === 'image')
                                        <a href="{{ route('admin.chats.media', $message) }}" target="_blank" rel="noopener" class="block cursor-zoom-in" @click.prevent="image = $el.href" data-test="chat-image">
                                            <img src="{{ route('admin.chats.media', $message) }}" alt="{{ __('chats.admin.inbox.image') }}" loading="lazy" class="max-h-72 max-w-full rounded-xl object-contain">
                                        </a>
                                    @elseif ($mediaKind === 'audio')
                                        <audio controls preload="none" src="{{ route('admin.chats.media', $message) }}" class="w-64 max-w-full" aria-label="{{ __('chats.admin.inbox.media.audio') }}" data-test="chat-audio"></audio>
                                    @elseif ($mediaKind === 'video')
                                        <video controls preload="metadata" src="{{ route('admin.chats.media', $message) }}" class="max-h-72 max-w-full rounded-xl bg-black" aria-label="{{ __('chats.admin.inbox.media.video') }}" data-test="chat-video"></video>
                                    @elseif ($mediaKind === 'document')
                                        <a href="{{ route('admin.chats.media', $message) }}" class="inline-flex items-center gap-2 rounded-xl bg-gray-100 px-3 py-2 font-medium text-brand-700 hover:bg-gray-200" data-test="chat-document">
                                            @svg('lucide-file-down', 'h-4 w-4 shrink-0', ['aria-hidden' => 'true']){{ __('chats.admin.inbox.media.download') }}
                                        </a>
                                    @endif
                                    @unless ($mediaKind && \App\Services\Chats\ChatMedia::placeholderKind($message->body))
                                        <p @class(['whitespace-pre-line break-words', 'mt-1.5' => $mediaKind]) dir="auto">{!! $text($message->body) !!}</p>
                                    @endunless

                                    @if (! $in && ! empty($message->sources))
                                        <ul class="mt-1.5 space-y-0.5 border-t border-gray-200/70 pt-1.5 text-xs">
                                            @foreach (array_slice($message->sources, 0, 3) as $source)
                                                <li><a href="{{ $source['url'] }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-brand-700 hover:underline" dir="auto">@svg('lucide-file-text', 'h-3 w-3 shrink-0', ['aria-hidden' => 'true']){{ $source['title'] }}</a></li>
                                            @endforeach
                                        </ul>
                                    @endif

                                    <p @class(['mt-1 flex flex-wrap items-center justify-end gap-x-2 text-[11px]', 'text-white/70' => $byStaff && ! $message->flagged_at, 'text-gray-400' => ! $byStaff || $message->flagged_at])>
                                        @if ($message->feedback)
                                            <span title="{{ __('chats.admin.contacts.feedback.'.$message->feedback) }}">@svg($message->feedback === 'up' ? 'lucide-thumbs-up' : 'lucide-thumbs-down', 'inline h-3.5 w-3.5', ['aria-hidden' => 'true'])<span class="sr-only">{{ __('chats.admin.contacts.feedback.'.$message->feedback) }}</span></span>
                                        @endif
                                        @if (! $in && in_array($message->kind, ['ai', 'auto', 'reply', 'verified'], true))
                                            <form method="POST" action="{{ route('admin.chats.flag', $message) }}" class="inline">
                                                @csrf
                                                <button type="submit" @class(['inline-flex items-center gap-0.5 hover:underline', 'font-medium text-red-700' => $message->flagged_at]) data-test="telegram-flag">
                                                    @svg('lucide-flag', 'h-3 w-3', ['aria-hidden' => 'true']){{ __($message->flagged_at ? 'chats.admin.inbox.unflag' : 'chats.admin.inbox.flag') }}
                                                </button>
                                            </form>
                                            @if ($message->flagged_at && $manages)
                                                <a href="{{ route('admin.chats.answers', ['from' => $message->id]) }}" class="font-medium text-brand-700 hover:underline">{{ __('chats.admin.inbox.write_reply') }}</a>
                                            @endif
                                        @endif
                                        <time datetime="{{ $message->created_at->toIso8601String() }}" dir="ltr">{{ $message->created_at->setTimezone($zone)->format('H:i') }}</time>
                                    </p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @empty
                    <p class="py-16 text-center text-sm text-gray-500">{{ __('chats.admin.contacts.no_messages') }}</p>
                @endforelse

                @if ($messages->previousPageUrl())
                    <p class="mt-4 text-center"><a href="{{ $messages->previousPageUrl() }}" class="rounded-full bg-white px-3 py-1 text-xs font-medium text-brand-700 shadow-sm ring-1 ring-gray-200 hover:bg-gray-50">{{ __('chats.admin.contacts.newer') }}</a></p>
                @endif
            </div>

            {{-- The reply box. --}}
            @if ($canReply)
                {{-- Enter sends; Shift+Enter starts a new line (not while a keyboard is still composing a word). --}}
                <form method="POST" action="{{ route('admin.chats.reply', $person) }}" class="border-t border-gray-200 bg-white p-3" data-test="chat-reply"
                      x-data @keydown.enter="if (! $event.shiftKey && ! $event.isComposing) { $event.preventDefault(); $el.requestSubmit() }">
                    @csrf
                    <div class="flex items-end gap-2">
                        <label for="text" class="sr-only">{{ __('chats.admin.inbox.reply') }}</label>
                        <textarea id="text" name="text" rows="1" dir="auto" required maxlength="3500" placeholder="{{ __('chats.admin.contacts.placeholder') }}"
                                  x-init="$el.style.height = Math.min($el.scrollHeight, 160) + 'px'"
                                  @input="$el.style.height = 'auto'; $el.style.height = Math.min($el.scrollHeight, 160) + 'px'"
                                  class="block max-h-40 min-h-[2.5rem] w-full resize-none rounded-2xl border-gray-300 px-4 py-2 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">{{ old('text') }}</textarea>
                        <button type="submit" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-600 text-on-primary shadow-sm hover:bg-brand-700" aria-label="{{ __('chats.admin.inbox.send') }}">
                            @svg('lucide-send', 'h-4 w-4 rtl:-scale-x-100', ['aria-hidden' => 'true'])
                        </button>
                    </div>
                    <x-input-error :messages="$errors->get('text')" class="mt-1" />
                    <p class="mt-1.5 px-1 text-[11px] text-gray-500">
                        {{ __('chats.admin.inbox.reply_hint') }} {{ __('chats.admin.contacts.send_hint') }}
                        @if ($windowEndsAt)
                            <span class="block text-amber-700" data-test="whatsapp-window">{{ __('chats.admin.contacts.window_until', ['time' => $windowEndsAt->setTimezone($zone)->format('Y-m-d H:i')]) }}</span>
                        @endif
                    </p>
                </form>
            @else
                <p class="border-t border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-600">
                    {{ __($person->blocked_at ? 'chats.admin.inbox.cannot_reply_blocked' : ($person->channel === 'whatsapp' ? 'chats.admin.inbox.outside_window' : 'chats.admin.inbox.cannot_reply')) }}
                </p>
            @endif
        </section>

        {{-- Who they are, and what staff can do. --}}
        <aside class="space-y-4" aria-label="{{ __('chats.admin.contacts.details') }}">
            <section class="rounded-xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
                <h2 class="font-semibold text-gray-900">{{ __('chats.admin.contacts.details') }}</h2>
                <dl class="mt-3 space-y-2 text-xs">
                    <div>
                        <dt class="text-gray-500">{{ __('chats.admin.contacts.account') }}</dt>
                        <dd class="mt-0.5 text-gray-900">
                            @if ($person->user)
                                <a href="{{ route('admin.members.show', $person->user) }}" class="font-medium text-brand-700 hover:underline">{{ $person->user->name }}</a>
                                <span class="block text-gray-500" dir="ltr">{{ $person->user->email }}</span>
                            @else
                                {{ __('chats.admin.contacts.not_linked') }}
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">{{ __('chats.admin.contacts.channel') }}</dt>
                        <dd class="mt-0.5 text-gray-900">
                            @include('admin.chats._channel', ['channel' => $person->channel])
                            @if ($person->bot) <span class="block">{{ __('telegram.admin.chats.via', ['bot' => $person->bot->name]) }}</span>@endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">{{ __('chats.admin.contacts.language') }}</dt>
                        <dd class="mt-0.5 text-gray-900">{{ __('telegram.admin.chats.languages.'.$person->speaks()) }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">{{ __('chats.admin.contacts.messages') }}</dt>
                        <dd class="mt-0.5 text-gray-900">{{ number_format($messages->total()) }} · {{ __('chats.admin.contacts.since', ['date' => $person->created_at->setTimezone($zone)->format('Y-m-d')]) }}</dd>
                    </div>
                </dl>
            </section>

            <section class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <form method="POST" action="{{ route('admin.chats.pause', $person) }}">
                    @csrf
                    <button type="submit" class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-sm ring-1 ring-gray-300 hover:bg-gray-50" data-test="telegram-pause">
                        @svg($paused ? 'lucide-play' : 'lucide-pause', 'h-4 w-4 text-gray-500', ['aria-hidden' => 'true']){{ __($paused ? 'chats.admin.inbox.resume_ai' : 'chats.admin.inbox.pause_ai') }}
                    </button>
                </form>
                <form method="POST" action="{{ route('admin.chats.mute', $person) }}" @unless ($person->muted_at) onsubmit="return confirm(@js(__('chats.admin.inbox.mute_confirm')))" @endunless>
                    @csrf
                    <button type="submit" class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-sm ring-1 ring-gray-300 hover:bg-gray-50" data-test="telegram-mute">
                        @svg($person->muted_at ? 'lucide-bell' : 'lucide-bell-off', 'h-4 w-4 text-gray-500', ['aria-hidden' => 'true']){{ __($person->muted_at ? 'chats.admin.inbox.unmute' : 'chats.admin.inbox.mute') }}
                    </button>
                </form>
                <form method="POST" action="{{ route('admin.chats.team', $person) }}">
                    @csrf
                    <button type="submit" class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-sm ring-1 ring-gray-300 hover:bg-gray-50" data-test="chat-team" title="{{ __('chats.admin.inbox.team_hint') }}">
                        @svg($person->isTeam() ? 'lucide-user-round-x' : 'lucide-shield-check', 'h-4 w-4 text-gray-500', ['aria-hidden' => 'true']){{ __($person->is_team ? 'chats.admin.inbox.not_team' : 'chats.admin.inbox.team') }}
                    </button>
                    @if ($person->isTeam())
                        <p class="mt-1 px-1 text-xs text-gray-500" data-test="chat-team-note">{{ __('chats.admin.inbox.team_note') }}</p>
                    @endif
                </form>
                @if ($canLearn)
                    <form method="POST" action="{{ route('admin.knowledge.learn.suggest', $person) }}">
                        @csrf
                        <button type="submit" class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-sm ring-1 ring-gray-300 hover:bg-gray-50" data-test="chat-learn" title="{{ __('chats.admin.inbox.learn_hint') }}">
                            @svg('lucide-graduation-cap', 'h-4 w-4 text-gray-500', ['aria-hidden' => 'true']){{ __('chats.admin.inbox.learn') }}
                        </button>
                    </form>
                @endif
                <p class="pt-1 text-xs text-gray-500">{{ __('chats.admin.contacts.retention', ['days' => \App\Models\ChatMessage::RETENTION_DAYS]) }}</p>
            </section>
        </aside>
    </div>
</x-layouts.admin>
