<?php

namespace Database\Factories;

use App\Models\TelegramBroadcast;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fictional messages written by staff (test data), due now, for no chat until one is given.
 *
 * @extends Factory<TelegramBroadcast>
 */
class TelegramBroadcastFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'text_ar' => 'رسالة تجريبية.',
            'text_en' => 'Fixture message.',
            'chat_ids' => [],
            'status' => TelegramBroadcast::SCHEDULED,
            'send_at' => now(),
        ];
    }
}
