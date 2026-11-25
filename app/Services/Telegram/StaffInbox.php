<?php

namespace App\Services\Telegram;

use App\Models\ChatContact;
use App\Models\ChatMessage;
use App\Services\Chats\ChatMedia;
use App\Services\Chats\ChatSender;
use App\Services\Telegram\App\Screen;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * Admin → Chats in the staff bot: the conversations on every channel, newest first with what
 * is unread, and one conversation's messages both ways, page by page. Staff answer by
 * replying to a chat alert, or with the Reply button (the next message they write is sent).
 * Callbacks are si:l:{page}, si:v:{contact}.{page}, si:r:{contact} and si:x:{contact}. The
 * screens show other people's messages, so the staff member's chat log keeps their names only.
 */
class StaffInbox
{
    private const PER_PAGE = 8;

    private const MESSAGES_PER_PAGE = 12;

    /** Telegram allows 4,096 characters; room is kept for the header. */
    private const TEXT_BUDGET = 3400;

    private const PENDING_MINUTES = 30;

    public function __construct(private readonly ChatSender $sender) {}

    public function open(string $value, ChatContact $staff): Screen
    {
        [$action, $argument] = array_pad(explode(':', $value, 2), 2, '');
        [$id, $page] = array_pad(explode('.', $argument, 2), 2, '1');

        return match ($action) {
            'v' => $this->conversation((int) $id, max(1, (int) $page)),
            'r' => $this->prompt((int) $id, $staff),
            'x' => $this->cancel((int) $id, $staff),
            default => $this->list(max(1, (int) $id)),
        };
    }

    /**
     * The chat the staff member's message answers: the one the alert they replied to is about,
     * else the one they pressed Reply for.
     */
    public function target(ChatContact $staff, ?int $repliedTo): ?ChatContact
    {
        if ($repliedTo) {
            $alert = $staff->messages()->where('external_id', (string) $repliedTo)->whereNotNull('about_chat_contact_id')->first();
            if ($alert) {
                return $alert->about;
            }
        }
        $pending = Cache::get($this->pendingKey($staff));

        return $pending ? ChatContact::query()->find((int) $pending) : null;
    }

    /** A Telegram message the bot sent this staff member as a chat alert. */
    public function isAlert(ChatContact $staff, ?int $messageId): bool
    {
        return $messageId !== null && $staff->messages()->where('external_id', (string) $messageId)->whereNotNull('about_chat_contact_id')->exists();
    }

    public function forgetPending(ChatContact $staff): void
    {
        Cache::forget($this->pendingKey($staff));
    }

    /** After a reply went: where it went, and back to the conversation. */
    public function sent(ChatContact $contact): Screen
    {
        return new Screen(e(__('telegram.staff.reply.sent', ['name' => $contact->displayName(), 'channel' => $this->channel($contact)])), [
            [[__('telegram.staff.buttons.read'), 'si:v:'.$contact->id]],
            [[__('telegram.staff.buttons.all'), 'si:l:1']],
        ], __('telegram.staff.reply.sent_log'));
    }

    public function failed(ChatContact $contact, string $reason): Screen
    {
        return new Screen(e(__('telegram.staff.reply.failed', ['reason' => $reason])), [
            [[__('telegram.staff.buttons.read'), 'si:v:'.$contact->id]],
        ], __('telegram.staff.reply.failed_log'));
    }

    private function list(int $page): Screen
    {
        $people = ChatContact::query()
            ->whereHas('messages', fn (Builder $q) => $q->where('direction', ChatMessage::IN))
            ->withMax(['messages as last_in_at' => fn (Builder $q) => $q->where('direction', ChatMessage::IN)], 'created_at')
            ->withCount(['messages as unread_count' => fn (Builder $q) => $q->where('direction', ChatMessage::IN)
                ->where(fn (Builder $q) => $q->whereNull('chat_contacts.inbox_read_at')->orWhereColumn('chat_messages.created_at', '>', 'chat_contacts.inbox_read_at'))])
            ->orderByDesc('last_in_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['*'], 'page', $page);

        $lines = ['<b>'.e(__('telegram.staff.inbox.title')).'</b>', ''];
        $buttons = [];
        foreach ($people as $person) {
            $unread = (int) $person->unread_count;
            $lines[] = '• <b>'.e($person->displayName()).'</b> · '.e($this->channel($person)).' · '.e($this->time($person->last_in_at))
                .($unread > 0 ? ' · '.e(__('telegram.staff.inbox.new', ['count' => $unread])) : '');
            $buttons[] = [[Str::limit($person->displayName(), 30).($unread > 0 ? " ({$unread})" : ''), 'si:v:'.$person->id]];
        }
        if ($people->isEmpty()) {
            $lines[] = e(__('telegram.staff.inbox.empty'));
        }

        $pages = array_values(array_filter([
            $people->currentPage() > 1 ? [__('telegram.staff.buttons.newer'), 'si:l:'.($people->currentPage() - 1)] : null,
            $people->hasMorePages() ? [__('telegram.staff.buttons.older'), 'si:l:'.($people->currentPage() + 1)] : null,
        ]));

        return new Screen(implode("\n", $lines), [
            ...$buttons,
            ...($pages ? [$pages] : []),
            [[__('telegram.staff.buttons.website'), route('admin.chats.inbox')]],
        ], __('telegram.staff.inbox.title'));
    }

    private function conversation(int $id, int $page): Screen
    {
        $contact = ChatContact::query()->with(['user:id,name', 'bot:id,name'])->find($id);
        if (! $contact) {
            return $this->list(1);
        }
        $contact->update(['inbox_read_at' => now()]);

        $messages = $contact->messages()->with('staff:id,name')->latest('id')
            ->paginate(self::MESSAGES_PER_PAGE, ['*'], 'page', $page);

        $header = ['<b>'.e($contact->displayName()).'</b> · '.e($this->channel($contact))];
        if ($contact->user) {
            $header[] = e(__('telegram.staff.conversation.member', ['name' => $contact->user->name]));
        }
        if ($contact->muted_at) {
            $header[] = e(__('telegram.staff.conversation.muted'));
        }
        if ($contact->ai_paused_until?->isFuture()) {
            $header[] = e(__('telegram.staff.conversation.paused', ['time' => $this->time($contact->ai_paused_until)]));
        }
        if ($contact->channel === ChatContact::WHATSAPP && ! $this->sender->withinWindow($contact)) {
            $header[] = e(__('chats.admin.inbox.outside_window'));
        }

        // Newest first until the screen is full, then shown oldest at the top like a chat.
        $blocks = [];
        $files = [];
        $used = 0;
        foreach ($messages as $message) {
            $block = $this->message($contact, $message);
            if ($used + mb_strlen($block) > self::TEXT_BUDGET) {
                break;
            }
            $used += mb_strlen($block);
            $blocks[] = $block;
            if ($message->media_path) {
                $files[] = $message;
            }
        }
        // Numbered as they read on the screen, oldest first.
        $fileButtons = array_chunk(array_map(
            fn (ChatMessage $file, int $index) => [__('telegram.staff.buttons.media.'.(app(ChatMedia::class)->kind($file->media_path) ?? 'document'), ['number' => $index + 1]), 'si:i:'.$file->id],
            array_reverse($files),
            array_keys($files),
        ), 3);
        if ($messages->isEmpty()) {
            $blocks[] = e(__('telegram.staff.conversation.none'));
        }

        $pages = array_values(array_filter([
            $messages->hasMorePages() ? [__('telegram.staff.buttons.older'), 'si:v:'.$contact->id.'.'.($messages->currentPage() + 1)] : null,
            $messages->currentPage() > 1 ? [__('telegram.staff.buttons.newer'), 'si:v:'.$contact->id.'.'.($messages->currentPage() - 1)] : null,
        ]));

        return new Screen(implode("\n", $header)."\n\n".implode("\n\n", array_reverse($blocks)), [
            ...$fileButtons,
            [[__('telegram.staff.buttons.reply'), 'si:r:'.$contact->id]],
            ...($pages ? [$pages] : []),
            [[__('telegram.staff.buttons.website'), route('admin.chats.show', $contact)]],
            [[__('telegram.staff.buttons.all'), 'si:l:1']],
        ], __('telegram.staff.conversation.log', ['name' => $contact->displayName()]));
    }

    /** One message: who wrote it (them, staff by name, or the site's kind of answer), when, and what. */
    private function message(ChatContact $contact, ChatMessage $message): string
    {
        if ($message->direction === ChatMessage::IN) {
            $who = $contact->displayName();
        } elseif ($message->kind === 'staff') {
            $who = __('telegram.staff.conversation.staff', ['name' => $message->staff?->name ?? '—']);
        } else {
            $kind = Lang::has('chats.admin.contacts.kinds.'.$message->kind) ? __('chats.admin.contacts.kinds.'.$message->kind) : $message->kind;
            $who = __('telegram.staff.conversation.site', ['kind' => $kind]);
        }
        $prefix = $message->direction === ChatMessage::IN ? '⬅️' : '➡️';

        $body = $message->media_path
            ? trim(__('telegram.staff.conversation.media.'.(app(ChatMedia::class)->kind($message->media_path) ?? 'document')).' '.(ChatMedia::placeholderKind($message->body) ? '' : (string) $message->body))
            : (string) $message->body;

        return $prefix.' <b>'.e($who).'</b> · <i>'.e($this->time($message->created_at)).'</i>'."\n".e(Str::limit($body, 600));
    }

    /** Reply: the next message the staff member writes goes to this chat. */
    private function prompt(int $id, ChatContact $staff): Screen
    {
        $contact = ChatContact::query()->with('bot')->find($id);
        if (! $contact) {
            return $this->list(1);
        }
        if (! $this->sender->canReply($contact)) {
            $reason = $contact->channel === ChatContact::WHATSAPP ? __('chats.admin.inbox.outside_window') : __('telegram.staff.reply.unreachable');

            return new Screen(e(__('telegram.staff.reply.cannot', ['reason' => $reason])), [[[__('telegram.staff.buttons.read'), 'si:v:'.$contact->id]]], __('telegram.staff.reply.cannot_log'));
        }

        Cache::put($this->pendingKey($staff), $contact->id, now()->addMinutes(self::PENDING_MINUTES));

        return new Screen(e(__('telegram.staff.reply.prompt', ['name' => $contact->displayName(), 'channel' => $this->channel($contact)])), [
            [[__('telegram.staff.buttons.cancel'), 'si:x:'.$contact->id]],
        ], __('telegram.staff.reply.prompt_log'));
    }

    private function cancel(int $id, ChatContact $staff): Screen
    {
        $this->forgetPending($staff);

        return $this->conversation($id, 1);
    }

    private function pendingKey(ChatContact $staff): string
    {
        return 'saas.telegram.staff_reply.'.$staff->id;
    }

    private function channel(ChatContact $contact): string
    {
        return (string) __('chats.admin.channels.names.'.$contact->channel);
    }

    private function time(mixed $moment): string
    {
        return $moment ? Carbon::parse($moment)->timezone(config('saas.business_timezone'))->locale(App::getLocale())->translatedFormat('j M H:i') : '—';
    }
}
