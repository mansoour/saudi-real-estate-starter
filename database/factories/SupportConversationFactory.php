<?php

namespace Database\Factories;

use App\Models\SupportConversation;
use App\Models\SupportMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A contact-form conversation with its first message ("message" sets its text).
 *
 * @extends Factory<SupportConversation>
 */
class SupportConversationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject' => fake()->sentence(4),
            'name' => fake()->name(),
            'email' => fake()->safeEmail(),
            'topic' => fake()->randomElement(SupportConversation::TOPICS),
            'channel' => 'form',
            'status' => 'open',
            'locale' => 'en',
            'last_message_at' => now(),
        ];
    }

    public function message(string $text): static
    {
        return $this->afterCreating(fn (SupportConversation $conversation) => SupportMessage::query()->create([
            'conversation_id' => $conversation->id, 'direction' => 'in', 'from_email' => $conversation->email, 'from_name' => $conversation->name, 'body_text' => $text,
        ]));
    }

    public function resolved(): static
    {
        return $this->state(fn () => ['status' => 'resolved', 'resolved_at' => now(), 'is_unread' => false]);
    }
}
