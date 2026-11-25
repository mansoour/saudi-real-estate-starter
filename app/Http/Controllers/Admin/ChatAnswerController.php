<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\TelegramAutoReply;
use App\Services\Audit\AuditLogger;
use App\Services\Telegram\TelegramCommandMenu;
use App\Services\Telegram\TelegramConversation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → Chats → Auto-replies: the replies staff write (for a command of their own, or for
 * messages with given words), answered before the knowledge base (ADR-016). An answer flagged
 * in the inbox can start a new reply.
 */
class ChatAnswerController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly TelegramCommandMenu $menu) {}

    public function index(Request $request): View
    {
        // "Write a reply for this": the question asked before a flagged answer.
        $from = $request->integer('from') ? ChatMessage::query()->whereKey($request->integer('from'))->whereNotNull('flagged_at')->first() : null;
        $question = $from ? ChatMessage::query()->where('chat_contact_id', $from->chat_contact_id)->where('direction', ChatMessage::IN)
            ->where('id', '<', $from->id)->latest('id')->value('body') : null;

        return view('admin.chats.answers', [
            'replies' => TelegramAutoReply::query()->orderBy('sort_order')->orderBy('id')->get(),
            'suggested' => $question,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $reply = TelegramAutoReply::query()->create([...$this->validated($request), 'updated_by' => $request->user()->id]);
        $this->audit->record('telegram.auto_reply_created', $reply);
        $this->menu->publishAll();

        return redirect()->route('admin.chats.answers')->with('status', 'answer-saved');
    }

    public function update(Request $request, TelegramAutoReply $reply): RedirectResponse
    {
        $reply->update([...$this->validated($request, $reply), 'updated_by' => $request->user()->id]);
        $this->audit->record('telegram.auto_reply_updated', $reply);
        $this->menu->publishAll();

        return redirect()->route('admin.chats.answers')->with('status', 'answer-saved');
    }

    public function destroy(TelegramAutoReply $reply): RedirectResponse
    {
        $this->audit->record('telegram.auto_reply_removed', $reply);
        $reply->delete();
        $this->menu->publishAll();

        return redirect()->route('admin.chats.answers')->with('status', 'answer-removed');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?TelegramAutoReply $reply = null): array
    {
        $data = $request->validate([
            'command' => ['nullable', 'string', 'max:32', 'regex:/^[a-z0-9_]+$/', Rule::notIn(TelegramConversation::COMMANDS), Rule::unique('telegram_auto_replies', 'command')->ignore($reply?->id)],
            'description_ar' => ['nullable', 'string', 'max:60'],
            'description_en' => ['nullable', 'string', 'max:60'],
            'keywords' => ['nullable', 'string', 'max:1000', 'required_without:command'],
            'reply_ar' => ['required', 'string', 'max:3500'],
            'reply_en' => ['nullable', 'string', 'max:3500'],
            'button_url' => ['nullable', 'url:https', 'max:500'],
            'button_label_ar' => ['nullable', 'required_with:button_url', 'string', 'max:64'],
            'button_label_en' => ['nullable', 'string', 'max:64'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        // Keywords: one per line or separated by commas (Arabic or Latin).
        $keywords = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\n,،]+/u', (string) ($data['keywords'] ?? ''))))));

        return [
            ...$data,
            'command' => filled($data['command'] ?? null) ? $data['command'] : null,
            'keywords' => $keywords ?: null,
            'is_active' => $request->boolean('is_active'),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
    }
}
