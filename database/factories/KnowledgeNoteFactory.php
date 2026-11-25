<?php

namespace Database\Factories;

use App\Models\KnowledgeNote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fictional staff notes (test data), on and without an end date.
 *
 * @extends Factory<KnowledgeNote>
 */
class KnowledgeNoteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title_ar' => 'ملاحظة تجريبية',
            'body_ar' => 'نص ملاحظة تجريبية للفريق.',
            'is_active' => true,
        ];
    }
}
