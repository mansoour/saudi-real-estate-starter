<?php

namespace Database\Factories;

use App\Models\EmailLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailLog>
 */
class EmailLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider_id' => fake()->uuid(),
            'mailer' => 'resend',
            'to' => fake()->safeEmail(),
            'subject' => 'Fixture subject',
            'kind' => 'FixtureMail',
            'status' => EmailLog::SENT,
            'events' => [],
            'sent_at' => now(),
        ];
    }

    public function status(string $status): static
    {
        return $this->state(['status' => $status]);
    }
}
