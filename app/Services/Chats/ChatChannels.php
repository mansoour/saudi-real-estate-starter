<?php

namespace App\Services\Chats;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Which chat channels are on and what each does (ADR-016), set in Admin → Chats → Channels.
 * A channel switched off answers nothing and sends nothing (what people write is still
 * logged); each part can also be switched off alone: auto-replies, general and personal AI
 * answers, account linking, notifications, and (Telegram) posts in channels and groups.
 * WhatsApp starts off, and its notifications (paid templates) stay off until YCloud allows them.
 * WhatsApp also keeps its business number and the approved template notifications use.
 */
class ChatChannels
{
    private const KEY = 'chats.channels';

    private const CACHE_KEY = 'saas.chats.channels.v1';

    /** Each channel's parts, with their defaults. */
    public const DEFAULTS = [
        'telegram' => ['enabled' => true, 'auto_replies' => true, 'ai_general' => true, 'ai_personal' => true, 'linking' => true, 'notifications' => true, 'posts' => true],
        'whatsapp' => ['enabled' => false, 'auto_replies' => true, 'ai_general' => true, 'ai_personal' => true, 'linking' => true, 'notifications' => false],
    ];

    /** Text values a channel keeps, with their defaults. */
    public const VALUES = [
        'whatsapp' => ['number' => '', 'template' => '', 'template_language' => 'ar'],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array<string, array<string, bool>>
     */
    public function all(): array
    {
        $stored = $this->stored();
        $channels = [];
        foreach (self::DEFAULTS as $channel => $parts) {
            foreach ($parts as $part => $default) {
                $channels[$channel][$part] = (bool) ($stored[$channel][$part] ?? $default);
            }
        }

        return $channels;
    }

    /** A text value of a channel (WhatsApp's number, its template). */
    public function value(string $channel, string $name): string
    {
        return (string) ($this->stored()[$channel][$name] ?? self::VALUES[$channel][$name] ?? '');
    }

    /** Whether the channel is on and, when a part is named, that part too. */
    public function on(string $channel, string $part = 'enabled'): bool
    {
        $settings = $this->all()[$channel] ?? null;

        return $settings !== null && $settings['enabled'] && ($settings[$part] ?? false);
    }

    /**
     * @param  array<string, array<string, mixed>>  $channels
     */
    public function save(array $channels, User $actor): void
    {
        $clean = [];
        foreach (self::DEFAULTS as $channel => $parts) {
            foreach (array_keys($parts) as $part) {
                $clean[$channel][$part] = (bool) ($channels[$channel][$part] ?? false);
            }
            foreach (self::VALUES[$channel] ?? [] as $name => $default) {
                $clean[$channel][$name] = trim((string) ($channels[$channel][$name] ?? $default));
            }
        }

        DB::table('settings')->updateOrInsert(['key' => self::KEY], [
            'value' => json_encode($clean), 'updated_by' => $actor->id, 'updated_at' => now(), 'created_at' => now(),
        ]);
        Cache::forget(self::CACHE_KEY);
        $this->audit->record('chats.channels_updated', metadata: $clean, actor: $actor);
    }

    /** @return array<string, array<string, mixed>> */
    private function stored(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function (): array {
            $json = DB::table('settings')->where('key', self::KEY)->value('value');

            return $json ? (json_decode($json, true) ?: []) : [];
        });
    }
}
