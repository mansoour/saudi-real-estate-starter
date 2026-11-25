<?php

namespace App\Http\Controllers\Admin;

use App\Branding\Branding;
use App\Http\Controllers\Controller;
use App\Models\TelegramChat;
use App\Services\Audit\AuditLogger;
use App\Services\Telegram\TelegramClient;
use App\Services\Telegram\TelegramError;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → Telegram → Channels & groups: the chats the bots were added to. Staff approve a
 * chat and choose what it receives, in which language, and whether each automatic post
 * waits for approval; they can send it a test, or stop posting there.
 */
class TelegramChatController extends Controller
{
    public function __construct(private readonly TelegramClient $telegram, private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.telegram.chats', [
            'chats' => TelegramChat::query()->with('bot')
                ->orderByRaw("case status when 'pending' then 0 when 'approved' then 1 else 2 end")
                ->orderBy('title')->get(),
        ]);
    }

    public function update(Request $request, TelegramChat $chat): RedirectResponse
    {
        $data = $request->validate([
            'events' => ['array'],
            'events.*' => [Rule::in(TelegramChat::EVENTS)],
            'language' => ['required', Rule::in(TelegramChat::LANGUAGES)],
            'requires_approval' => ['boolean'],
            'status' => ['required', Rule::in([TelegramChat::APPROVED, TelegramChat::PENDING])],
        ]);

        $approving = $data['status'] === TelegramChat::APPROVED && $chat->status !== TelegramChat::APPROVED;
        $chat->fill([
            'events' => array_values(array_unique($data['events'] ?? [])),
            'language' => $data['language'],
            'requires_approval' => $request->boolean('requires_approval'),
            'status' => $data['status'],
        ]);
        if ($approving) {
            $chat->fill(['approved_by' => $request->user()->id, 'approved_at' => now()]);
            $chat->member_count = $this->memberCount($chat) ?? $chat->member_count;
        }
        $chat->save();
        $this->audit->record('telegram.chat_updated', $chat, ['status' => $chat->status, 'events' => $chat->events]);

        return back()->with('status', $approving ? 'chat-approved' : 'chat-saved');
    }

    /** A short message, sent now, to check the bot can post there. */
    public function test(TelegramChat $chat): RedirectResponse
    {
        try {
            $this->telegram->sendMessage($chat->bot, $chat->chat_id, e(__('telegram.admin.chats.test_message', ['brand' => app(Branding::class)->name()])));
            $chat->update(['member_count' => $this->memberCount($chat) ?? $chat->member_count]);

            return back()->with('status', 'test-sent');
        } catch (TelegramError $error) {
            if ($error->lostTheChat()) {
                $chat->update(['status' => TelegramChat::REMOVED]);
            }

            return back()->with('status', 'test-failed')->with('telegram_error', $error->getMessage());
        }
    }

    /** Stops posting there and forgets the chat (it comes back if the bot is added again). */
    public function destroy(TelegramChat $chat): RedirectResponse
    {
        $this->audit->record('telegram.chat_removed', $chat, ['title' => $chat->title]);
        $chat->delete();

        return back()->with('status', 'chat-removed');
    }

    private function memberCount(TelegramChat $chat): ?int
    {
        try {
            return $this->telegram->memberCount($chat->bot, $chat->chat_id);
        } catch (TelegramError) {
            return null;
        }
    }
}
