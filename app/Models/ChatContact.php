<?php

namespace App\Models;

use App\Enums\Permission;
use App\Localization\LocaleRegistry;
use App\Notifications\StaffAlerts;
use Database\Factories\ChatContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Someone who wrote to the site on a chat channel (ADR-016): on Telegram, a person who started a
 * bot (their Telegram id, through that bot); on WhatsApp, a phone number. Their name and
 * language, the language they chose, and their account once they link it. Blocked when
 * they stop the bot; muted by staff (spam), nothing answers them. After a staff reply,
 * automatic answers (auto-replies and AI) wait for the pause staff set.
 */
#[Fillable(['channel', 'telegram_bot_id', 'external_id', 'username', 'first_name', 'last_name', 'phone', 'language_code', 'locale', 'user_id', 'linked_at', 'blocked_at', 'muted_at', 'is_team', 'inbox_read_at', 'ai_paused_until', 'last_seen_at', 'bot_flow', 'guest_answers'])]
class ChatContact extends Model
{
    /** @use HasFactory<ChatContactFactory> */
    use HasFactory;

    public const TELEGRAM = 'telegram';

    public const WHATSAPP = 'whatsapp';

    /** Chat channels, in the order staff see them. */
    public const CHANNELS = [self::TELEGRAM, self::WHATSAPP];

    protected $attributes = ['channel' => self::TELEGRAM];

    /** The file their very first message carries, for the new conversation alert (not stored here). */
    public ?string $firstMedia = null;

    protected static function booted(): void
    {
        // The owner's or a staff member's own WhatsApp (the number on their account) is one of the team from the start.
        static::creating(function (ChatContact $contact): void {
            $contact->is_team = $contact->is_team || self::isStaffPhone($contact->phone);
        });
        // Someone writes for the first time (Telegram or WhatsApp): a new conversation. Never for the team.
        static::created(function (ChatContact $contact): void {
            if ($contact->is_team) {
                return;
            }
            StaffAlerts::send('staff_chat_started', ['name' => $contact->displayName(), 'channel' => ucfirst($contact->channel), 'chat_contact_id' => $contact->id, ...($contact->firstMedia ? ['media' => $contact->firstMedia] : [])], route('admin.chats.show', $contact));
        });
        // Linked to an account (by the one-time code from their account page); staff linking their own, never.
        static::updated(function (ChatContact $contact): void {
            if ($contact->wasChanged('user_id') && $contact->user_id !== null && ($member = User::query()->find($contact->user_id)) && ! $member->can(Permission::AdminAccess->value)) {
                StaffAlerts::send('staff_chat_linked', ['name' => $member->name, 'channel' => ucfirst($contact->channel), 'contact' => $contact->displayName(), 'chat_contact_id' => $contact->id], route('admin.chats.show', $contact), except: $member);
            }
        });
    }

    protected function casts(): array
    {
        return ['is_team' => 'boolean', 'linked_at' => 'datetime', 'blocked_at' => 'datetime', 'muted_at' => 'datetime', 'inbox_read_at' => 'datetime', 'ai_paused_until' => 'datetime', 'last_seen_at' => 'datetime',
            // The form part way through in a Telegram chat, and the start-journey answers before an account is linked.
            'bot_flow' => 'encrypted:array', 'guest_answers' => 'array'];
    }

    /** The Telegram bot they wrote to (Telegram only). @return BelongsTo<TelegramBot, $this> */
    public function bot(): BelongsTo
    {
        return $this->belongsTo(TelegramBot::class, 'telegram_bot_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ChatMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    /**
     * Linked to an account and not blocked: notifications can reach them (on Telegram, through
     * an active bot).
     *
     * @param  Builder<ChatContact>  $query
     */
    public function scopeReachable(Builder $query): void
    {
        $query->whereNotNull('user_id')->whereNull('blocked_at')
            ->where(fn (Builder $q) => $q->where('channel', '!=', self::TELEGRAM)->orWhereHas('bot', fn (Builder $bot) => $bot->where('is_active', true)));
    }

    /**
     * @param  Builder<ChatContact>  $query
     */
    public function scopeOnTelegram(Builder $query, ?TelegramBot $bot = null): void
    {
        $query->where('channel', self::TELEGRAM)->when($bot, fn (Builder $q) => $q->where('telegram_bot_id', $bot->id));
    }

    /** Their Telegram chat id (a private chat's id is the person's id). */
    public function chatId(): int
    {
        return (int) $this->external_id;
    }

    /** "telegram:123", "whatsapp:9665…": who is asking, for limits per person. */
    public function key(): string
    {
        return $this->channel.':'.$this->external_id;
    }

    /** The language the bot speaks to them in: their choice, their account's, else their app's. */
    public function speaks(): string
    {
        // Their own choice in the chat, then their account's language (when it is on), then how they write.
        $account = $this->user?->locale;
        $locale = $this->locale ?: (app(LocaleRegistry::class)->isActive($account) ? $account : null) ?: (str_starts_with((string) $this->language_code, 'ar') ? 'ar' : 'en');

        return in_array($locale, ['ar', 'en'], true) ? $locale : 'ar';
    }

    /**
     * One of the team (marked so in Admin → Chats, or linked to a staff account): what they send is
     * kept in the chat, but alerts nobody, counts as read and gets no AI answer.
     */
    public function isTeam(): bool
    {
        return $this->is_team || (bool) $this->user?->can(Permission::AdminAccess->value);
    }

    /** Whether a phone number is on a staff account (the last nine digits match: +9665… and 05… alike). */
    public static function isStaffPhone(?string $phone): bool
    {
        $digits = substr((string) preg_replace('/\D/', '', (string) $phone), -9);
        if (strlen($digits) < 9) {
            return false;
        }

        return User::query()->whereNotNull('phone')->whereHas('roles')->pluck('phone')
            ->contains(fn (string $staff) => substr((string) preg_replace('/\D/', '', $staff), -9) === $digits);
    }

    public function displayName(): string
    {
        return trim($this->first_name.' '.$this->last_name) ?: ($this->username ? '@'.$this->username : ($this->phone ?: (string) $this->external_id));
    }
}
