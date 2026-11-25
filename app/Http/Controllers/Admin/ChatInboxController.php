<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\ChatContact;
use App\Models\ChatMessage;
use App\Services\Audit\AuditLogger;
use App\Services\Chats\ChatMedia;
use App\Services\Chats\ChatSender;
use App\Services\Chats\StaffReplies;
use App\Services\Knowledge\ConversationLearner;
use App\Services\Knowledge\KnowledgeSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Admin → Chats → Inbox: the chats on every channel (Telegram, WhatsApp), newest first, with
 * what is unread; figures on what people ask and how they were answered (command, auto-reply,
 * AI, staff). In a chat, staff reply on its channel, pause automatic answers, flag an answer
 * that was wrong and mute someone who spams (ADR-016). Not the support inbox.
 */
class ChatInboxController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $data = $request->validate(['show' => ['nullable', Rule::in(['flagged'])], 'channel' => ['nullable', Rule::in(ChatContact::CHANNELS)]]);
        $flagged = ($data['show'] ?? null) === 'flagged';
        $channel = $data['channel'] ?? null;
        $since = now()->subDays(13)->startOfDay();

        $daily = ChatMessage::query()->where('direction', ChatMessage::IN)->where('created_at', '>=', $since)
            ->selectRaw('date(created_at) as day, count(*) as total')->groupBy('day')->pluck('total', 'day');

        return view('admin.chats.inbox', [
            'flagged' => $flagged,
            'channel' => $channel,
            'people' => ChatContact::query()->with(['user:id,name,email', 'bot:id,name'])
                ->when($channel, fn (Builder $q) => $q->where('channel', $channel))
                ->whereHas('messages', fn (Builder $q) => $flagged ? $q->whereNotNull('flagged_at') : $q->where('direction', ChatMessage::IN))
                ->withMax(['messages as last_in_at' => fn (Builder $q) => $q->where('direction', ChatMessage::IN)], 'created_at')
                ->withCount(['messages as unread_count' => fn (Builder $q) => $q->where('direction', ChatMessage::IN)
                    ->where(fn (Builder $q) => $q->whereNull('chat_contacts.inbox_read_at')->orWhereColumn('chat_messages.created_at', '>', 'chat_contacts.inbox_read_at'))])
                ->orderByDesc('last_in_at')->paginate(30)->withQueryString(),
            'days' => collect(range(13, 0))->map(fn (int $ago) => now()->subDays($ago)->toDateString())
                ->mapWithKeys(fn (string $day) => [$day => (int) ($daily[$day] ?? 0)])->all(),
            // How people were answered over the last 30 days.
            'answers' => ChatMessage::query()->where('direction', ChatMessage::OUT)->where('created_at', '>=', now()->subDays(30))
                ->whereIn('kind', ['reply', 'auto', 'ai', 'verified', 'staff', 'notification'])
                ->selectRaw('kind, count(*) as total')->groupBy('kind')->pluck('total', 'kind')->all(),
            'aiToday' => ChatMessage::query()->where('kind', 'ai')
                ->where('created_at', '>=', Carbon::now(config('saas.business_timezone'))->startOfDay()->utc())->count(),
            'flaggedCount' => ChatMessage::query()->whereNotNull('flagged_at')->count(),
        ]);
    }

    /** A file someone sent (picture, audio, video or document), for staff who read chats (the route's permission). */
    public function media(ChatMessage $message, ChatMedia $media): mixed
    {
        return $media->response($message);
    }

    public function show(ChatContact $contact, ChatSender $sender): View
    {
        $contact->update(['inbox_read_at' => now()]);

        $lastIn = $contact->messages()->where('direction', ChatMessage::IN)->max('created_at');

        return view('admin.chats.contact', [
            'person' => $contact->load(['bot', 'user']),
            'canReply' => $sender->canReply($contact),
            // Staff who keep the knowledge base can learn from the answers staff wrote here.
            'canLearn' => auth()->user()->can(Permission::KnowledgeManage->value) && app(ConversationLearner::class)->hasStaffAnswers($contact),
            // Newest page first, shown oldest at the top like a chat.
            'messages' => $contact->messages()->with('staff:id,name')->latest('id')->paginate(50),
            // WhatsApp: free replies until 24 hours after their last message.
            'windowEndsAt' => $contact->channel === ChatContact::WHATSAPP && $lastIn ? Carbon::parse($lastIn)->addHours(ChatSender::WHATSAPP_WINDOW_HOURS) : null,
        ]);
    }

    /** A reply written by staff, sent on the chat's channel. */
    public function reply(Request $request, ChatContact $contact, StaffReplies $replies): RedirectResponse
    {
        $text = $request->validate(['text' => ['required', 'string', 'max:3500']])['text'];

        try {
            // Staff are talking with them: automatic answers wait for the pause set in Admin → Knowledge.
            $replies->send($contact, $request->user(), $text);
        } catch (RuntimeException $error) {
            return back()->withInput()->with('status', 'reply-failed')->with('chat_error', $error->getMessage());
        }

        return back()->with('status', 'reply-sent');
    }

    /** Pauses automatic answers in this chat for the set time, or lets them answer again now. */
    public function pause(ChatContact $contact): RedirectResponse
    {
        $paused = $contact->ai_paused_until?->isFuture();
        $hours = max(1, app(KnowledgeSettings::class)->get('pause_hours'));
        $contact->update(['ai_paused_until' => $paused ? null : now()->addHours($hours)]);
        $this->audit->record($paused ? 'chats.ai_resumed' : 'chats.ai_paused', $contact);

        return back()->with('status', $paused ? 'ai-resumed' : 'ai-paused');
    }

    /** Mute (nothing answers them) or unmute. */
    public function mute(ChatContact $contact): RedirectResponse
    {
        $contact->update(['muted_at' => $contact->muted_at ? null : now()]);
        $this->audit->record($contact->muted_at ? 'chats.contact_muted' : 'chats.contact_unmuted', $contact);

        return back()->with('status', $contact->muted_at ? 'muted' : 'unmuted');
    }

    /** One of the team, or no longer: their messages alert nobody and get no AI answer. */
    public function team(ChatContact $contact): RedirectResponse
    {
        $contact->update(['is_team' => ! $contact->is_team, 'inbox_read_at' => now()]);
        $this->audit->record($contact->is_team ? 'chats.contact_team' : 'chats.contact_not_team', $contact);

        return back()->with('status', $contact->is_team ? 'team' : 'not-team');
    }

    /** Marks an answer as wrong, or no longer. */
    public function flag(Request $request, ChatMessage $message): RedirectResponse
    {
        abort_unless($message->direction === ChatMessage::OUT, 404);
        $message->update($message->flagged_at ? ['flagged_at' => null, 'flagged_by' => null] : ['flagged_at' => now(), 'flagged_by' => $request->user()->id]);

        return back()->with('status', $message->flagged_at ? 'flagged' : 'unflagged');
    }
}
