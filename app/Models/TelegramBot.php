<?php

namespace App\Models;

use App\Services\Chats\ChatMedia;
use App\Settings\SettingsService;
use Database\Factories\TelegramBotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A Telegram bot staff added with its @BotFather token (ADR-015). The token is encrypted
 * with APP_KEY and only ever shown masked; Telegram reaches the bot at its own webhook
 * address, proving itself with the bot's secret. One active bot serves members: their
 * accounts link to it and their notifications come from it.
 */
#[Fillable(['name', 'username', 'telegram_id', 'token', 'webhook_secret', 'is_active', 'serves_members', 'webhook_set_at', 'last_error', 'created_by'])]
#[Hidden(['token', 'webhook_secret'])]
class TelegramBot extends Model
{
    /** @use HasFactory<TelegramBotFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'is_active' => 'boolean', 'serves_members' => 'boolean', 'webhook_set_at' => 'datetime', 'telegram_id' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (TelegramBot $bot): void {
            $bot->webhook_secret ??= Str::random(48);
        });
        // Its chats go with it in the database, so their files are removed here.
        static::deleting(function (TelegramBot $bot): void {
            ChatMessage::query()->whereNotNull('media_path')->whereIn('chat_contact_id', $bot->users()->select('id'))
                ->pluck('media_path')->each(fn (string $path) => app(ChatMedia::class)->delete($path));
        });
    }

    /** @return HasMany<TelegramChat, $this> */
    public function chats(): HasMany
    {
        return $this->hasMany(TelegramChat::class);
    }

    /** @return HasMany<ChatContact, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(ChatContact::class);
    }

    /** The active bot members link their account to, if staff chose one. */
    public static function forMembers(): ?self
    {
        return self::query()->where('is_active', true)->where('serves_members', true)->whereNotNull('username')->orderBy('id')->first();
    }

    /**
     * The bot staff alerts come from (Admin → Staff alerts): the one chosen there while it is active,
     * else the members bot.
     */
    public static function forStaff(): ?self
    {
        $chosen = app(SettingsService::class)->get('staff_alerts.telegram_bot');
        $bot = $chosen ? self::query()->where('is_active', true)->whereNotNull('username')->find((int) $chosen) : null;

        return $bot ?? self::forMembers();
    }

    /** "123456:AB…yz": enough to tell tokens apart, never enough to use one. */
    public function maskedToken(): string
    {
        $token = (string) $this->token;

        return Str::before($token, ':').':'.Str::mask(Str::after($token, ':'), '•', 2, -2);
    }

    public function webhookUrl(): string
    {
        return route('webhooks.telegram', $this);
    }
}
