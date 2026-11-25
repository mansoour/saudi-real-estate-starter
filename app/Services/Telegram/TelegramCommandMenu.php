<?php

namespace App\Services\Telegram;

use App\Models\TelegramAutoReply;
use App\Models\TelegramBot;
use Illuminate\Support\Str;

/**
 * The command menu Telegram shows under a bot, in Arabic and (for everyone else) English: the
 * bot's own commands, then the commands staff added with their replies.
 */
class TelegramCommandMenu
{
    public function __construct(private readonly TelegramClient $telegram) {}

    public function publish(TelegramBot $bot): void
    {
        $custom = TelegramAutoReply::query()->where('is_active', true)->whereNotNull('command')->orderBy('sort_order')->get();

        foreach (['ar' => 'ar', 'en' => null] as $locale => $language) {
            $commands = collect(TelegramConversation::COMMANDS)->reject(fn (string $command) => $command === 'start')
                ->mapWithKeys(fn (string $command) => [$command => (string) __("telegram.bot.commands.{$command}", [], $locale)])->all();
            foreach ($custom as $reply) {
                $commands[$reply->command] = Str::limit(strip_tags($reply->reply($locale)), 60);
            }
            $this->telegram->setCommands($bot, $commands, $language);
        }
    }

    /** Every active bot, after staff changed their commands; a bot Telegram refuses is skipped. */
    public function publishAll(): void
    {
        foreach (TelegramBot::query()->where('is_active', true)->get() as $bot) {
            try {
                $this->publish($bot);
            } catch (TelegramError) {
            }
        }
    }
}
