<x-layouts.admin :title="__('admin.support.title')">
    @php
        $tz = config('saas.business_timezone');
        $date = fn ($value) => $value?->timezone($tz)->translatedFormat('j M Y, H:i');
        $short = fn ($value) => $value?->timezone($tz)->isToday() ? $value->timezone($tz)->format('H:i') : $value?->timezone($tz)->translatedFormat('j M');
        $keep = array_filter(['box' => $box !== 'open' ? $box : null, 'topic' => $topic, 'channel' => $channel, 'search' => $search !== '' ? $search : null]);
        // A received message's own words, and what it quotes (folded away).
        $split = fn (string $text) => preg_split('/\R(?=(On .{5,200}wrote:|في .{3,200}كتب:|-{3,} ?Original Message|>))/u', rtrim($text), 2) + [1 => null];
        $boxIcons = ['open' => 'inbox', 'waiting' => 'hourglass', 'resolved' => 'circle-check', 'mine' => 'user-check', 'unassigned' => 'user-x', 'spam' => 'shield-alert', 'all' => 'layers'];
    @endphp

    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.support.intro', ['address' => $address]) }}</p>
        <a href="{{ route('admin.support.index', ['compose' => 1]) }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-800 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-900" data-test="support-compose">@svg('lucide-square-pen', 'h-4 w-4 text-accent', ['aria-hidden' => 'true']){{ __('admin.support.new_email') }}</a>
    </div>

    <x-admin.stats class="mt-4" :items="[
        ['label' => __('admin.support.counts.open'), 'value' => $counts['open'], 'icon' => 'inbox', 'tone' => 'brand'],
        ['label' => __('admin.support.counts.unread'), 'value' => $counts['unread'], 'icon' => 'mail', 'tone' => 'accent'],
        ['label' => __('admin.support.counts.waiting'), 'value' => $counts['waiting'], 'icon' => 'hourglass', 'tone' => 'amber'],
        ['label' => __('admin.support.counts.mine'), 'value' => $counts['mine'], 'icon' => 'user-check', 'tone' => 'brand'],
    ]" />

    @if (session('status') && Lang::has('admin.support.flash.'.session('status')))
        <p role="status" @class(['mt-4 rounded-lg p-3 text-sm', 'bg-red-50 text-red-800' => session('status') === 'reply-failed', 'bg-green-50 text-green-800' => session('status') !== 'reply-failed'])>{{ __('admin.support.flash.'.session('status')) }}</p>
    @endif

    <div class="mt-5 grid items-start gap-4 lg:grid-cols-[21rem_minmax(0,1fr)]">
        {{-- Conversations --}}
        <aside class="overflow-hidden rounded-2xl border border-gray-200 bg-white" data-test="support-list">
            <nav class="admin-tabs flex gap-1 overflow-x-auto border-b border-gray-100 p-2 text-xs font-medium" aria-label="{{ __('admin.support.title') }}">
                @foreach (\App\Http\Controllers\Admin\SupportInboxController::BOXES as $option)
                    <a href="{{ route('admin.support.index', ['box' => $option] + array_diff_key($keep, ['box' => 1])) }}" @class(['inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded-lg px-2.5 py-1.5', 'bg-brand-800 text-white' => $box === $option, 'text-gray-600 hover:bg-gray-50' => $box !== $option]) @if ($box === $option) aria-current="page" @endif data-test="box-{{ $option }}">
                        @svg('lucide-'.$boxIcons[$option], 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __("admin.support.boxes.{$option}") }}@if (($counts[$option] ?? 0) > 0)<span @class(['rounded-full px-1.5 tabular-nums', 'bg-white/20' => $box === $option, 'bg-gray-100' => $box !== $option])>{{ $counts[$option] }}</span>@endif
                    </a>
                @endforeach
            </nav>
            <form method="GET" action="{{ route('admin.support.index') }}" role="search" class="grid grid-cols-2 gap-2 border-b border-gray-100 p-3">
                <input type="hidden" name="box" value="{{ $box }}">
                <label for="support-search" class="sr-only">{{ __('admin.support.search') }}</label>
                <input id="support-search" name="search" type="search" value="{{ $search }}" placeholder="{{ __('admin.support.search') }}" class="col-span-2 rounded-lg border-gray-300 text-sm">
                <select name="topic" aria-label="{{ __('admin.support.topic') }}" class="rounded-lg border-gray-300 text-xs" onchange="this.form.submit()">
                    <option value="">{{ __('admin.support.all_topics') }}</option>
                    @foreach (\App\Models\SupportConversation::TOPICS as $option)
                        <option value="{{ $option }}" @selected($topic === $option)>{{ __("public.contact.topics.{$option}") }}</option>
                    @endforeach
                </select>
                <select name="channel" aria-label="{{ __('admin.support.channel') }}" class="rounded-lg border-gray-300 text-xs" onchange="this.form.submit()">
                    <option value="">{{ __('admin.support.all_channels') }}</option>
                    @foreach (['form', 'email'] as $option)
                        <option value="{{ $option }}" @selected($channel === $option)>{{ __("admin.support.channels.{$option}") }}</option>
                    @endforeach
                </select>
            </form>

            @if ($conversations->isEmpty())
                <p class="px-4 py-10 text-center text-sm text-gray-500">{{ __('admin.support.empty') }}</p>
            @else
                <ul class="max-h-[70vh] divide-y divide-gray-100 overflow-y-auto admin-scrollbar">
                    @foreach ($conversations as $conversation)
                        @php
                            $current = $selected?->is($conversation);
                        @endphp
                        <li>
                            <a href="{{ route('admin.support.index', ['conversation' => $conversation->id] + $keep) }}" @class(['block px-4 py-3 transition', 'bg-brand-50' => $current, 'hover:bg-gray-50' => ! $current]) data-test="conversation-row">
                                <div class="flex items-center gap-2">
                                    @if ($conversation->is_unread)<span class="h-2 w-2 shrink-0 rounded-full bg-brand-500" aria-label="{{ __('admin.support.unread') }}"></span>@endif
                                    <span @class(['min-w-0 flex-1 truncate text-sm', 'font-bold text-gray-900' => $conversation->is_unread, 'font-medium text-gray-800' => ! $conversation->is_unread]) dir="auto">{{ $conversation->name ?: $conversation->email }}</span>
                                    <span class="shrink-0 text-xs text-gray-500">{{ $short($conversation->last_message_at) }}</span>
                                </div>
                                <p class="mt-0.5 truncate text-sm text-gray-700" dir="auto">{{ $conversation->subject }}</p>
                                <p class="mt-0.5 truncate text-xs text-gray-500" dir="auto">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', (string) $conversation->latestMessage?->body_text), 90) }}</p>
                                <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[11px]">
                                    <span class="inline-flex items-center gap-1 rounded-md bg-gray-100 px-1.5 py-0.5 text-gray-600">@svg('lucide-'.($conversation->channel === 'email' ? 'mail' : 'file-text'), 'h-3 w-3', ['aria-hidden' => 'true']){{ __("admin.support.channels.{$conversation->channel}") }}</span>
                                    @if ($conversation->is_priority)<span class="rounded-md bg-amber-100 px-1.5 py-0.5 font-semibold text-amber-800" data-test="priority-badge">{{ __('admin.support.priority') }}</span>@endif
                                    @if ($conversation->user)<span class="rounded-md bg-brand-100 px-1.5 py-0.5 text-brand-900">{{ __('admin.support.member') }}</span>@endif
                                    @if ($conversation->assignee)<span class="rounded-md bg-brand-100/50 px-1.5 py-0.5 text-brand-800">{{ $conversation->assignee->name }}</span>@endif
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>
                @if ($conversations->hasPages())<div class="border-t border-gray-100 p-3">{{ $conversations->links() }}</div>@endif
            @endif
        </aside>

        {{-- A new email to anyone --}}
        @if ($compose)
            <section class="rounded-2xl border border-gray-200 bg-white p-5" data-test="support-compose-form">
                <h2 class="flex items-center gap-2 font-display text-lg font-bold text-gray-900">@svg('lucide-square-pen', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']){{ __('admin.support.new_email') }}</h2>
                <form method="POST" action="{{ route('admin.support.compose') }}" enctype="multipart/form-data" class="mt-4 space-y-4">
                    @csrf
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><x-input-label for="compose-email" :value="__('admin.support.fields.to')" /><x-text-input id="compose-email" name="email" type="email" :value="old('email', request('to'))" required dir="ltr" class="mt-1 block w-full" /><x-input-error :messages="$errors->get('email')" class="mt-1" /></div>
                        <div><x-input-label for="compose-name" :value="__('admin.support.fields.name')" /><x-text-input id="compose-name" name="name" :value="old('name')" class="mt-1 block w-full" /></div>
                    </div>
                    <div><x-input-label for="compose-subject" :value="__('admin.support.fields.subject')" /><x-text-input id="compose-subject" name="subject" :value="old('subject')" required maxlength="200" class="mt-1 block w-full" /><x-input-error :messages="$errors->get('subject')" class="mt-1" /></div>
                    <x-admin.markdown-editor name="body" :value="old('body')" :rows="10" required :label="__('admin.support.fields.message')" />
                    <div><x-input-label for="compose-files" :value="__('admin.support.fields.files')" /><input id="compose-files" name="files[]" type="file" multiple class="mt-1 block text-sm"><x-input-error :messages="array_merge($errors->get('files'), $errors->get('files.*') ? array_merge(...array_values($errors->get('files.*'))) : [])" class="mt-1" /></div>
                    <p class="text-xs text-gray-500">{{ __('admin.support.from_hint', ['address' => $address]) }}</p>
                    <x-primary-button>@svg('lucide-send', 'me-1.5 h-4 w-4', ['aria-hidden' => 'true']){{ __('admin.support.send') }}</x-primary-button>
                </form>
            </section>
        @elseif ($selected)
            <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_18rem]">
                <section class="min-w-0 overflow-hidden rounded-2xl border border-gray-200 bg-white" data-test="support-conversation">
                    {{-- Header and actions --}}
                    <header class="border-b border-gray-100 p-5">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h2 class="font-display text-lg font-bold text-gray-900" dir="auto">{{ $selected->subject }}</h2>
                                <p class="mt-1 flex flex-wrap items-center gap-2 text-xs text-gray-500">
                                    <span class="font-mono">{{ $selected->reference() }}</span>
                                    <span @class(['rounded-full px-2 py-0.5 font-semibold', 'bg-brand-100 text-brand-900' => $selected->status === 'open', 'bg-amber-100 text-amber-800' => $selected->status === 'waiting', 'bg-gray-100 text-gray-700' => $selected->status === 'resolved'])>{{ __("admin.support.statuses.{$selected->status}") }}</span>
                                    @if ($selected->topic)<span>{{ __("public.contact.topics.{$selected->topic}") }}</span>@endif
                                    @if ($selected->mailbox)<span dir="ltr">> {{ $selected->mailbox }}</span>@endif
                                    @if ($selected->is_spam)<span class="rounded-full bg-red-100 px-2 py-0.5 font-semibold text-red-800">{{ __('admin.support.spam') }}</span>@endif
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                @foreach (['open' => 'inbox', 'waiting' => 'hourglass', 'resolved' => 'circle-check'] as $status => $icon)
                                    @if ($selected->status !== $status)
                                        <form method="POST" action="{{ route('admin.support.status', $selected) }}">@csrf<input type="hidden" name="status" value="{{ $status }}">
                                            <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold ring-1 ring-gray-200 hover:bg-gray-50" data-test="status-{{ $status }}">@svg('lucide-'.$icon, 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __("admin.support.mark.{$status}") }}</button>
                                        </form>
                                    @endif
                                @endforeach
                                <form method="POST" action="{{ route('admin.support.spam', $selected) }}">@csrf
                                    <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-red-700 ring-1 ring-red-100 hover:bg-red-50">@svg('lucide-shield-alert', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ $selected->is_spam ? __('admin.support.not_spam') : __('admin.support.mark_spam') }}</button>
                                </form>
                            </div>
                        </div>
                        <div class="mt-3 flex flex-wrap items-center gap-3 text-xs">
                            <form method="POST" action="{{ route('admin.support.assign', $selected) }}" class="flex items-center gap-2">@csrf
                                <label for="assign" class="text-gray-500">{{ __('admin.support.assigned_to') }}</label>
                                <select id="assign" name="assigned_to" class="rounded-lg border-gray-300 py-1 text-xs" onchange="this.form.submit()">
                                    <option value="">{{ __('admin.support.nobody') }}</option>
                                    @foreach ($staff as $member)
                                        <option value="{{ $member->id }}" @selected($selected->assigned_to === $member->id)>{{ $member->name }}</option>
                                    @endforeach
                                </select>
                            </form>
                            <details class="relative">
                                <summary class="cursor-pointer list-none rounded-lg px-2 py-1 font-medium text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50">@svg('lucide-merge', 'me-1 inline h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('admin.support.merge') }}</summary>
                                <form method="POST" action="{{ route('admin.support.merge', $selected) }}" class="absolute z-10 mt-2 w-72 space-y-2 rounded-xl border border-gray-200 bg-white p-3 shadow-lg" onsubmit="return confirm(@js(__('admin.support.merge_confirm')))">@csrf
                                    <label for="merge-into" class="block text-gray-600">{{ __('admin.support.merge_into') }}</label>
                                    <select id="merge-into" name="into" required class="w-full rounded-lg border-gray-300 text-xs">
                                        @foreach ($history as $other)
                                            <option value="{{ $other->id }}">{{ $other->reference() }} · {{ \Illuminate\Support\Str::limit($other->subject, 40) }}</option>
                                        @endforeach
                                    </select>
                                    <p class="text-gray-500">{{ __('admin.support.merge_hint') }}</p>
                                    <button type="submit" @disabled($history->isEmpty()) class="w-full rounded-lg bg-brand-800 px-3 py-1.5 font-semibold text-white disabled:opacity-50">{{ __('admin.support.merge') }}</button>
                                </form>
                            </details>
                        </div>
                    </header>

                    {{-- The thread --}}
                    <ol class="space-y-4 bg-gray-50 p-5" data-test="support-thread">
                        @foreach ($selected->messages as $message)
                            @php
                                [$own, $quoted] = $split($message->body_text);
                            @endphp
                            <li @class([
                                'rounded-2xl border p-4 shadow-sm',
                                'me-8 border-gray-200 bg-white' => $message->direction === 'in',
                                'ms-8 border-brand-200 bg-brand-50' => $message->direction === 'out',
                                'border-amber-200 bg-amber-50' => $message->direction === 'note',
                            ]) data-test="message-{{ $message->direction }}">
                                <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                    <p class="flex items-center gap-2">
                                        <span @class(['flex h-7 w-7 items-center justify-center rounded-full font-bold', 'bg-gray-200 text-gray-700' => $message->direction === 'in', 'bg-brand-800 text-accent' => $message->direction === 'out', 'bg-amber-200 text-amber-900' => $message->direction === 'note']) aria-hidden="true">@svg('lucide-'.['in' => 'arrow-down-left', 'out' => 'arrow-up-right', 'note' => 'sticky-note'][$message->direction], 'h-3.5 w-3.5')</span>
                                        <span class="font-semibold text-gray-900" dir="auto">{{ $message->direction === 'in' ? ($message->from_name ?: $message->from_email) : ($message->author?->name ?? $message->from_name) }}</span>
                                        <span class="text-gray-500">{{ __("admin.support.directions.{$message->direction}") }}</span>
                                    </p>
                                    <span class="text-gray-500">{{ $date($message->created_at) }}</span>
                                </div>
                                @if ($message->direction !== 'note' && ($message->to || $message->cc))
                                    <p class="mt-1 text-[11px] text-gray-500" dir="ltr">{{ $message->direction === 'in' ? $message->from_email.' > ' : '> ' }}{{ implode(', ', (array) $message->to) }}@if ($message->cc) · cc {{ implode(', ', $message->cc) }}@endif</p>
                                @endif
                                @if ($message->failedAuthentication())
                                    <p class="mt-2 rounded-lg bg-red-50 px-3 py-1.5 text-xs text-red-800">@svg('lucide-shield-alert', 'me-1 inline h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('admin.support.auth_failed') }}</p>
                                @endif
                                <div class="mt-3 whitespace-pre-line break-words text-sm leading-relaxed text-gray-800" dir="auto">{{ $own }}</div>
                                @if ($quoted)
                                    <details class="mt-2 text-xs text-gray-500"><summary class="cursor-pointer">{{ __('admin.support.show_quoted') }}</summary><div class="mt-2 whitespace-pre-line border-s-2 border-gray-200 ps-3" dir="auto">{{ $quoted }}</div></details>
                                @endif
                                @if ($message->direction === 'in' && $message->body_html)
                                    <details class="mt-2 text-xs" x-data="{ images: false }">
                                        <summary class="cursor-pointer font-medium text-brand-700">{{ __('admin.support.show_original') }}</summary>
                                        <button type="button" class="mt-2 text-brand-700 underline" @click="images = true" x-show="! images">{{ __('admin.support.load_images') }}</button>
                                        {{-- The sender's own design, sandboxed: no scripts, and remote pictures only when asked. --}}
                                        <iframe sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" loading="lazy" title="{{ __('admin.support.show_original') }}"
                                                :src="images ? @js(route('admin.support.messages.html', [$message, 'images' => 1])) : @js(route('admin.support.messages.html', $message))"
                                                class="mt-2 h-96 w-full rounded-lg border border-gray-200 bg-white"></iframe>
                                    </details>
                                @endif
                                @if ($message->attachments->isNotEmpty())
                                    <ul class="mt-3 flex flex-wrap gap-2">
                                        @foreach ($message->attachments as $file)
                                            <li><a href="{{ route('admin.support.attachments.show', $file) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-lg bg-white px-2.5 py-1 text-xs text-gray-700 ring-1 ring-gray-200 hover:bg-gray-50">@svg('lucide-'.($file->isImage() ? 'image' : 'paperclip'), 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ $file->filename }} <span class="text-gray-400">{{ \Illuminate\Support\Number::fileSize($file->size) }}</span></a></li>
                                        @endforeach
                                    </ul>
                                @endif
                                @if ($message->direction === 'out')
                                    <p class="mt-2 text-end text-[11px] text-gray-500">@svg('lucide-check-check', 'me-1 inline h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('admin.support.delivery.'.($message->emailLog?->status ?? 'sent')) }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ol>

                    {{-- Reply or note --}}
                    <div class="border-t border-gray-100 p-5" x-data="{ mode: @js(old('mode', 'reply')) }" data-test="support-composer">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex gap-1 rounded-xl bg-gray-100 p-1 text-sm" role="tablist">
                                <button type="button" role="tab" @click="mode = 'reply'" :aria-selected="(mode === 'reply').toString()" :class="mode === 'reply' ? 'bg-white text-brand-800 shadow-sm' : 'text-gray-600'" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1 font-medium">@svg('lucide-reply', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('admin.support.reply') }}</button>
                                <button type="button" role="tab" @click="mode = 'note'" :aria-selected="(mode === 'note').toString()" :class="mode === 'note' ? 'bg-white text-amber-800 shadow-sm' : 'text-gray-600'" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1 font-medium">@svg('lucide-sticky-note', 'h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('admin.support.note') }}</button>
                            </div>
                            @if ($savedReplies->isNotEmpty())
                                <select aria-label="{{ __('admin.support.saved_replies') }}" class="rounded-lg border-gray-300 text-xs"
                                        @change="const area = $root.querySelector('textarea[name=body]'); if ($event.target.value) { area.value = (area.value ? area.value + '\n\n' : '') + $event.target.value; area.dispatchEvent(new Event('input')); } $event.target.value = ''">
                                    <option value="">{{ __('admin.support.insert_saved') }}</option>
                                    @foreach ($savedReplies as $saved)
                                        <option value="{{ $saved->body }}">{{ $saved->title }}</option>
                                    @endforeach
                                </select>
                            @endif
                        </div>
                        <form method="POST" :action="mode === 'reply' ? @js(route('admin.support.reply', $selected)) : @js(route('admin.support.note', $selected))" enctype="multipart/form-data" class="mt-3 space-y-3">
                            @csrf
                            <input type="hidden" name="mode" :value="mode">
                            <x-admin.markdown-editor name="body" :value="old('body')" :rows="7" required />
                            <p x-show="mode === 'reply'" class="text-xs text-gray-500">{{ __('admin.support.reply_hint', ['email' => $selected->email]) }}</p>
                            <p x-show="mode === 'note'" x-cloak class="text-xs text-amber-700">{{ __('admin.support.note_hint') }}</p>
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <input name="files[]" type="file" multiple aria-label="{{ __('admin.support.fields.files') }}" class="text-xs">
                                <div class="flex gap-2">
                                    <template x-if="mode === 'reply'">
                                        <button type="submit" name="resolve" value="1" class="inline-flex items-center gap-1.5 rounded-xl px-3 py-2 text-sm font-semibold text-brand-800 ring-1 ring-brand-200 hover:bg-brand-50">@svg('lucide-circle-check', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('admin.support.send_resolve') }}</button>
                                    </template>
                                    <button type="submit" class="inline-flex items-center gap-1.5 rounded-xl bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-900" data-test="support-send">@svg('lucide-send', 'h-4 w-4 text-accent', ['aria-hidden' => 'true'])<span x-text="mode === 'reply' ? @js(__('admin.support.send')) : @js(__('admin.support.add_note'))"></span></button>
                                </div>
                            </div>
                            <x-input-error :messages="array_merge($errors->get('files'), $errors->get('files.*') ? array_merge(...array_values($errors->get('files.*'))) : [])" />
                        </form>
                    </div>
                </section>

                {{-- The person --}}
                <aside class="space-y-4" data-test="support-contact">
                    <section class="rounded-2xl border border-gray-200 bg-white p-4">
                        <div class="flex items-center gap-3">
                            @if ($photo = $selected->user?->avatarUrl())
                                <img src="{{ $photo }}" alt="" class="h-11 w-11 rounded-2xl object-cover">
                            @else
                                <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-brand-800 font-bold text-accent" aria-hidden="true">{{ mb_strtoupper(mb_substr($selected->name ?: $selected->email, 0, 1)) }}</span>
                            @endif
                            <div class="min-w-0">
                                <p class="truncate font-semibold text-gray-900" dir="auto">{{ $selected->name ?: '—' }}</p>
                                <a href="{{ route('admin.support.index', ['compose' => 1, 'to' => $selected->email]) }}" class="block truncate text-xs text-brand-700 underline" dir="ltr">{{ $selected->email }}</a>
                            </div>
                        </div>
                        @if ($selected->user)
                            <dl class="mt-4 space-y-1.5 text-xs">
                                <div class="flex justify-between gap-2"><dt class="text-gray-500">{{ __('admin.support.member') }}</dt><dd><a href="{{ route('admin.members.show', $selected->user) }}" class="font-medium text-brand-700 underline">{{ $selected->user->name }}</a></dd></div>
                                <div class="flex justify-between gap-2"><dt class="text-gray-500">{{ __('admin.support.member_since') }}</dt><dd>{{ $selected->user->created_at->timezone($tz)->translatedFormat('j M Y') }}</dd></div>
                                @if ($selected->user->email !== $selected->email)<div class="flex justify-between gap-2"><dt class="text-gray-500">{{ __('admin.support.account_email') }}</dt><dd class="truncate" dir="ltr">{{ $selected->user->email }}</dd></div>@endif
                            </dl>
                            {{-- Received email cannot be checked for its real sender: the link is by address only. --}}
                            @if ($selected->messages->contains(fn ($message) => $message->direction === 'in' && $message->resend_id !== null))
                                <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900" data-test="email-sender-unverified">@svg('lucide-shield-alert', 'me-1 inline h-3.5 w-3.5', ['aria-hidden' => 'true']){{ __('admin.support.email_sender_unverified') }}</p>
                            @endif
                        @else
                            <p class="mt-3 text-xs text-gray-500">{{ __('admin.support.no_member') }}</p>
                            <form method="POST" action="{{ route('admin.support.link', $selected) }}" class="mt-2 flex gap-2">@csrf
                                <x-text-input name="member_email" type="email" required dir="ltr" :placeholder="__('admin.support.link_placeholder')" class="block w-full !py-1 text-xs" />
                                <button type="submit" class="shrink-0 rounded-lg bg-brand-800 px-2.5 text-xs font-semibold text-white">{{ __('admin.support.link') }}</button>
                            </form>
                            <x-input-error :messages="$errors->get('member_email')" class="mt-1" />
                        @endif
                    </section>
                    <section class="rounded-2xl border border-gray-200 bg-white p-4">
                        <h3 class="flex items-center gap-2 text-sm font-semibold text-gray-900">@svg('lucide-history', 'h-4 w-4 text-brand-700', ['aria-hidden' => 'true']){{ __('admin.support.history') }}</h3>
                        @if ($history->isEmpty())
                            <p class="mt-2 text-xs text-gray-500">{{ __('admin.support.no_history') }}</p>
                        @else
                            <ul class="mt-2 space-y-1.5 text-xs">
                                @foreach ($history as $other)
                                    <li><a href="{{ route('admin.support.index', ['conversation' => $other->id, 'box' => 'all']) }}" class="flex items-center justify-between gap-2 rounded-lg px-2 py-1.5 hover:bg-gray-50"><span class="truncate" dir="auto">{{ $other->subject }}</span><span class="shrink-0 text-gray-500">{{ __("admin.support.statuses.{$other->status}") }}</span></a></li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                    <details class="rounded-2xl border border-gray-200 bg-white p-4 text-sm">
                        <summary class="flex cursor-pointer items-center gap-2 font-semibold text-gray-900">@svg('lucide-bookmark', 'h-4 w-4 text-brand-700', ['aria-hidden' => 'true']){{ __('admin.support.saved_replies') }}</summary>
                        <ul class="mt-3 space-y-1.5 text-xs">
                            @foreach ($savedReplies as $saved)
                                <li class="flex items-center justify-between gap-2"><span class="truncate">{{ $saved->title }}</span>
                                    <form method="POST" action="{{ route('admin.support.saved-replies.destroy', $saved) }}">@csrf @method('DELETE')<button type="submit" class="text-red-700" aria-label="{{ __('admin.support.delete') }}">@svg('lucide-trash-2', 'h-3.5 w-3.5', ['aria-hidden' => 'true'])</button></form>
                                </li>
                            @endforeach
                        </ul>
                        <form method="POST" action="{{ route('admin.support.saved-replies.store') }}" class="mt-3 space-y-2">@csrf
                            <x-text-input name="title" required maxlength="120" :placeholder="__('admin.support.saved_title')" class="block w-full text-xs" />
                            <textarea name="body" rows="3" required maxlength="5000" dir="auto" placeholder="{{ __('admin.support.saved_body') }}" class="block w-full rounded-md border-gray-300 text-xs"></textarea>
                            <button type="submit" class="rounded-lg bg-brand-800 px-3 py-1.5 text-xs font-semibold text-white">{{ __('admin.support.save_reply') }}</button>
                        </form>
                    </details>
                </aside>
            </div>
        @else
            <div class="rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-16 text-center text-sm text-gray-500">{{ __('admin.support.pick') }}</div>
        @endif
    </div>
</x-layouts.admin>
