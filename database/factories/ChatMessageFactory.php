<?php

namespace Database\Factories;

use App\Models\ChatContact;
use App\Models\ChatMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fictional private messages (test data): a command the person sent.
 *
 * @extends Factory<ChatMessage>
 */
class ChatMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'chat_contact_id' => ChatContact::factory(),
            'direction' => ChatMessage::IN,
            'kind' => 'command',
            'body' => '/help',
        ];
    }
}
