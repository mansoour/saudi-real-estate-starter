<?php

namespace App\Http\Controllers;

use App\Models\TelegramBot;
use App\Models\TelegramChat;
use App\Services\Telegram\TelegramConversation;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * What Telegram tells a bot (ADR-015). Telegram proves itself with the bot's secret in the
 * X-Telegram-Bot-Api-Secret-Token header; anything else is refused. A bot added to a channel
 * or group puts that chat in Admin → Telegram, waiting for approval; removed, the chat is
 * marked removed. A private chat goes to the conversation (commands, buttons). Telegram
 * always gets a 200, so it does not retry.
 */
class TelegramWebhookController extends Controller
{
    private const CHAT_TYPES = ['channel', 'group', 'supergroup'];

    public function __invoke(Request $request, TelegramBot $bot, TelegramConversation $conversation): Response
    {
        abort_unless($bot->is_active && hash_equals($bot->webhook_secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 404);

        // Telegram sends an update again when it got no answer in time: handled once.
        $updateId = $request->integer('update_id');
        if ($updateId > 0 && ! Cache::add("saas.telegram.update.{$bot->id}.{$updateId}", true, now()->addDay())) {
            return response()->noContent();
        }

        // A private chat: someone talking to the bot (commands, buttons, stopping it).
        if ($this->isPrivate($request)) {
            try {
                $conversation->handle($bot, $request->all());
            } catch (Throwable $exception) {
                // Telegram must still get its 200, or it sends the same update again and again.
                report($exception);
            }

            return response()->noContent();
        }

        if ($member = $request->input('my_chat_member')) {
            $this->membershipChanged($bot, (array) $member);
        }

        // A group that became a supergroup has a new id.
        $message = (array) $request->input('message', []);
        if (isset($message['migrate_to_chat_id'], $message['chat']['id'])) {
            TelegramChat::query()->where('telegram_bot_id', $bot->id)->where('chat_id', (int) $message['chat']['id'])
                ->update(['chat_id' => (int) $message['migrate_to_chat_id'], 'type' => 'supergroup']);
        }

        return response()->noContent();
    }

    private function isPrivate(Request $request): bool
    {
        return $request->has('callback_query')
            || $request->input('message.chat.type') === 'private'
            || $request->input('my_chat_member.chat.type') === 'private';
    }

    /**
     * @param  array<string, mixed>  $member
     */
    private function membershipChanged(TelegramBot $bot, array $member): void
    {
        $chat = (array) ($member['chat'] ?? []);
        if (! in_array($chat['type'] ?? null, self::CHAT_TYPES, true) || ! isset($chat['id'])) {
            return;
        }

        $present = in_array($member['new_chat_member']['status'] ?? null, ['administrator', 'member', 'creator'], true);
        $record = TelegramChat::query()->firstOrNew(['telegram_bot_id' => $bot->id, 'chat_id' => (int) $chat['id']]);
        $record->fill(['type' => $chat['type'], 'title' => $chat['title'] ?? $record->title, 'username' => $chat['username'] ?? null]);

        if (! $present) {
            $record->status = TelegramChat::REMOVED;
        } elseif (! $record->exists || $record->status === TelegramChat::REMOVED) {
            // Back in a chat it had left: approved again by staff before it gets anything.
            $record->status = TelegramChat::PENDING;
        }

        if ($record->exists || $present) {
            $record->save();
        }
    }
}
