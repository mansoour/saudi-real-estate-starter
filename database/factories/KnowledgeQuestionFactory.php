<?php

namespace Database\Factories;

use App\Models\KnowledgeQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fictional questions (test data): asked once, answered by AI.
 *
 * @extends Factory<KnowledgeQuestion>
 */
class KnowledgeQuestionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'question' => 'سؤال تجريبي عن المسارات؟',
            'locale' => 'ar',
            'status' => KnowledgeQuestion::AI,
            'kind' => 'general',
            'last_answer' => 'إجابة تجريبية.',
            'last_asked_at' => now(),
        ];
    }
}
