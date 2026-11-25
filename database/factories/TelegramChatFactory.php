<?php

namespace Database\Factories;

use App\Models\TelegramBot;
use App\Models\TelegramChat;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fictional channels (test data): approved, in Arabic, receiving every event, unless a
 * state says otherwise.
 *
 * @extends Factory<TelegramChat>
 */
class TelegramChatFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'telegram_bot_id' => TelegramBot::factory(),
            'chat_id' => -1000000000000 - fake()->unique()->numberBetween(1, 999999),
            'type' => 'channel',
            'title' => 'Fixture Channel',
            'username' => 'fixture_channel',
            'status' => TelegramChat::APPROVED,
            'language' => 'ar',
            'events' => TelegramChat::EVENTS,
            'requires_approval' => false,
        ];
    }

    public function pending(): static
    {
        return $this->state(['status' => TelegramChat::PENDING, 'events' => []]);
    }
}
