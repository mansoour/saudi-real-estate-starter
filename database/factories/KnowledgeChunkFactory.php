<?php

namespace Database\Factories;

use App\Models\KnowledgeChunk;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fictional knowledge chunks (test data): a staff note in Arabic, not embedded yet.
 *
 * @extends Factory<KnowledgeChunk>
 */
class KnowledgeChunkFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source_type' => 'note',
            'source_key' => (string) fake()->unique()->numberBetween(1, 999999),
            'locale' => 'ar',
            'title' => 'ملاحظة تجريبية',
            'body' => 'نص ملاحظة تجريبية.',
            'checksum' => sha1(fake()->unique()->uuid()),
        ];
    }
}
