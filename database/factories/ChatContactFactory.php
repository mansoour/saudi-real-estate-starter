<?php

namespace Database\Factories;

use App\Models\ChatContact;
use App\Models\TelegramBot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fictional chat contacts (test data): someone who started a Telegram bot, in Arabic, not
 * linked to an account; ->whatsapp() for a WhatsApp number.
 *
 * @extends Factory<ChatContact>
 */
class ChatContactFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'channel' => ChatContact::TELEGRAM,
            'telegram_bot_id' => TelegramBot::factory()->state(['serves_members' => true]),
            'external_id' => (string) fake()->unique()->numberBetween(100000, 999999999),
            'first_name' => 'Fixture',
            'username' => 'fixture_member',
            'language_code' => 'ar',
        ];
    }

    public function whatsapp(string $number = '966500000001'): static
    {
        return $this->state(['channel' => ChatContact::WHATSAPP, 'telegram_bot_id' => null, 'external_id' => $number, 'phone' => '+'.$number, 'username' => null]);
    }
}
