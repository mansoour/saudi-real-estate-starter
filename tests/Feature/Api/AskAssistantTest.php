<?php

namespace Tests\Feature\Api;

use App\Models\Faq;
use App\Models\Feature;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeQuestion;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

class AskAssistantTest extends TestCase
{
    use FakesGemini, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGemini();
    }

    public function test_a_general_question_is_answered_free_from_the_knowledge_base_and_can_be_rated_once(): void
    {
        $faq = Faq::query()->create(['question' => ['ar' => 'Fixture price question', 'en' => 'Fixture price question'], 'answer' => ['ar' => 'Fixture price answer.', 'en' => 'Fixture price answer.'], 'is_published' => true]);
        $chunkId = KnowledgeChunk::query()->where('source_key', (string) $faq->id)->where('locale', 'ar')->value('id');
        $this->geminiAnswers(['type' => 'general', 'found' => true, 'answer' => 'The price is set by the team.', 'used' => [$chunkId]]);
        $member = User::factory()->create();
        Sanctum::actingAs($member);

        $answer = $this->postJson('/api/v1/ai/ask', ['question' => 'Fixture price question'])->assertOk()
            ->assertJsonPath('data.kind', 'general')
            ->assertJsonPath('data.text', 'The price is set by the team.')
            ->assertJsonPath('data.sources.0.url', route('help'))
            ->json('data');
        $question = KnowledgeQuestion::query()->sole();
        $this->assertSame($question->id, $answer['question_id']);

        $this->postJson('/api/v1/ai/ask/'.$question->id.'/feedback', ['rating' => 'down'])->assertNoContent();
        $this->assertSame(KnowledgeQuestion::WRONG, $question->fresh()->status);
        $this->postJson('/api/v1/ai/ask/'.$question->id.'/feedback', ['rating' => 'down'])->assertNotFound();

        // Someone who was not given this answer cannot rate it.
        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/v1/ai/ask/'.$question->id.'/feedback', ['rating' => 'down'])->assertNotFound();
        $this->assertSame(1, $question->fresh()->down_votes);
    }

    public function test_personal_questions_use_the_plans_daily_allowance(): void
    {
        $member = User::factory()->create();
        $plus = Plan::query()->where('code', 'pro')->sole();
        Subscription::query()->create(['user_id' => $member->id, 'plan_id' => $plus->id, 'starts_at' => now()->subDay()]);
        $plus->features()->updateExistingPivot(Feature::query()->where('code', 'chat_assistant')->value('id'), ['allowance' => 1]);
        Sanctum::actingAs($member);

        $this->geminiAnswers(['type' => 'personal', 'found' => true, 'answer' => '', 'used' => []], 'Fixture advice for your applications.');
        $this->postJson('/api/v1/ai/ask', ['question' => 'Which of my applications is due first?'])->assertOk()
            ->assertJsonPath('data.kind', 'personal')
            ->assertJsonPath('data.text', 'Fixture advice for your applications.')
            ->assertJsonPath('data.allowance', ['used' => 1, 'limit' => 1, 'remaining' => 0]);

        $this->geminiAnswers(['type' => 'personal', 'found' => true, 'answer' => '', 'used' => []]);
        $this->postJson('/api/v1/ai/ask', ['question' => 'And my next steps?'])->assertOk()
            ->assertJsonPath('data.kind', 'limit_daily')
            ->assertJsonPath('data.text', null)
            ->assertJsonPath('data.question_id', null);
    }

    public function test_without_ai_the_question_is_refused_with_a_stable_code(): void
    {
        config(['services.gemini.key' => null]);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/ai/ask', ['question' => 'Fixture question'])->assertStatus(503)->assertJsonPath('error.code', 'ai_unavailable');
        $this->postJson('/api/v1/ai/ask', ['question' => ''])->assertUnprocessable();
    }
}
