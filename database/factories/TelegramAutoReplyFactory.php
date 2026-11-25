<?php

namespace Database\Factories;

use App\Models\TelegramAutoReply;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fictional auto-replies (test data): a keyword reply in both languages.
 *
 * @extends Factory<TelegramAutoReply>
 */
class TelegramAutoReplyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'keywords' => ['fixture fees', 'رسوم تجريبية'],
            'reply_ar' => 'رد تجريبي عن الرسوم.',
            'reply_en' => 'Fixture reply about fees.',
            'is_active' => true,
        ];
    }
}
