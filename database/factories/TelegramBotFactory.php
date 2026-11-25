<?php

namespace Database\Factories;

use App\Models\TelegramBot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fictional Telegram bots (test data), with a token of Telegram's shape that works nowhere.
 *
 * @extends Factory<TelegramBot>
 */
class TelegramBotFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $id = fake()->unique()->numberBetween(1000000, 9999999);

        return [
            'name' => 'Fixture Bot',
            'username' => 'fixture_'.$id.'_bot',
            'telegram_id' => $id,
            'token' => $id.':AAFixtureTokenThatWorksNowhere0000000',
            'is_active' => true,
        ];
    }
}
