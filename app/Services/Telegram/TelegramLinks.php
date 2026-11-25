<?php

namespace App\Services\Telegram;

use App\Models\ChatContact;
use App\Models\TelegramBot;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Links an account to a Telegram account without typing anything secret into
 * Telegram: the website gives a one-time link (ten minutes) that opens the members bot with
 * a code; the bot links whoever opens it. One Telegram account per account and bot.
 */
class TelegramLinks
{
    private const CACHE_PREFIX = 'saas.telegram.link.';

    private const MINUTES = 10;

    public function __construct(private readonly AuditLogger $audit) {}

    /** The t.me link that opens the bot with this member's one-time code. */
    public function startUrl(User $user, TelegramBot $bot): string
    {
        $code = Str::random(32);
        Cache::put(self::CACHE_PREFIX.$code, ['user_id' => $user->id, 'bot_id' => $bot->id], now()->addMinutes(self::MINUTES));

        return 'https://t.me/'.$bot->username.'?start=link_'.$code;
    }

    /** Links the person who opened the bot with a code; null when the code is unknown or used. */
    public function redeem(ChatContact $contact, string $code): ?User
    {
        $link = Cache::pull(self::CACHE_PREFIX.$code);
        if (! is_array($link) || $link['bot_id'] !== $contact->telegram_bot_id || ! ($user = User::query()->find($link['user_id']))) {
            return null;
        }

        // One Telegram account per account on this bot: an older link is replaced.
        ChatContact::query()->onTelegram($contact->bot)->where('user_id', $user->id)
            ->whereKeyNot($contact->id)->update(['user_id' => null, 'linked_at' => null]);
        $contact->update(['user_id' => $user->id, 'linked_at' => now(), 'blocked_at' => null]);
        $this->audit->record('telegram.account_linked', $contact, ['username' => $contact->username], actor: $user);

        return $user;
    }

    public function unlink(User $user): int
    {
        $unlinked = ChatContact::query()->onTelegram()->where('user_id', $user->id)->update(['user_id' => null, 'linked_at' => null]);
        if ($unlinked > 0) {
            $this->audit->record('telegram.account_unlinked', $user, actor: $user);
        }

        return $unlinked;
    }
}
