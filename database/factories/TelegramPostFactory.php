<?php

namespace Database\Factories;

use App\Models\TelegramChat;
use App\Models\TelegramPost;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fictional posts (test data), sent to a fixture channel.
 *
 * @extends Factory<TelegramPost>
 */
class TelegramPostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'telegram_chat_id' => TelegramChat::factory(),
            'event' => 'broadcast',
            'text' => 'Fixture post text.',
            'status' => TelegramPost::SENT,
            'message_id' => 10,
            'sent_at' => now(),
        ];
    }
}
