<?php

namespace Tests\Feature\Api;

use App\Models\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AiAssistantTest extends TestCase
{
    use RefreshDatabase;

    private function gemini(string $text): void
    {
        config(['services.gemini.key' => 'fixture-key']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => $text]]]]]])]);
    }

    public function test_members_get_the_monthly_basic_answers_set_by_staff_counted_only_when_answered(): void
    {
        Feature::query()->where('code', 'ai_basic')->update(['allowance' => 5]);
        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/v1/ai/help', ['mode' => 'explain', 'question' => 'What does this setting do?'])->assertStatus(503)->assertJsonPath('error.code', 'ai_unavailable');

        $this->gemini('It turns on email alerts.');
        $this->postJson('/api/v1/ai/help', ['mode' => 'explain', 'question' => 'What does this setting do?'])->assertOk()
            ->assertJsonPath('data.text', 'It turns on email alerts.')
            ->assertJsonPath('data.allowance', ['used' => 1, 'limit' => 5, 'remaining' => 4]);

        $this->postJson('/api/v1/ai/help', ['mode' => 'translate', 'text' => 'مرحبًا بالعالم', 'to' => 'en'])->assertOk();
        foreach (range(3, 5) as $ignored) {
            $this->postJson('/api/v1/ai/help', ['mode' => 'explain', 'question' => 'Q?'])->assertOk();
        }
        $this->postJson('/api/v1/ai/help', ['mode' => 'explain', 'question' => 'Q?'])->assertForbidden()->assertJsonPath('error.code', 'limit_reached');

        // A feature switched off is refused.
        Feature::query()->where('code', 'ai_writing')->update(['is_enabled' => false]);
        $this->postJson('/api/v1/ai/write', ['kind' => 'email', 'language' => 'en', 'facts' => 'A meeting on Monday.'])->assertForbidden()->assertJsonPath('error.code', 'feature_unavailable');
    }

    public function test_members_write_and_review_texts(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $reply = fn (string $text) => ['candidates' => [['content' => ['parts' => [['text' => $text]]]]]];
        config(['services.gemini.key' => 'fixture-key']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
            ->push($reply("A **first** draft of the email.\n* Monday"))
            ->push($reply(json_encode(['summary' => 'Clear.', 'strengths' => ['Concrete example'], 'improve' => ['Shorter opening'], 'fixes' => [['quote' => 'very very', 'suggestion' => 'Remove the *repetition*.', 'replacement' => 'very'], ['quote' => 'clear', 'suggestion' => 'Say how.'], 'junk']])))]);

        $this->postJson('/api/v1/ai/write', ['kind' => 'email', 'language' => 'en', 'facts' => 'A meeting on Monday.'])->assertOk()
            ->assertJsonPath('data.text', "A first draft of the email.\n- Monday")->assertJsonPath('data.allowance.limit', 10);

        $this->postJson('/api/v1/ai/review', ['kind' => 'email', 'text' => str_repeat('My email is very very clear. ', 3)])->assertOk()
            ->assertJsonPath('data.fixes', [['quote' => 'very very', 'suggestion' => 'Remove the repetition.', 'replacement' => 'very'], ['quote' => 'clear', 'suggestion' => 'Say how.', 'replacement' => '']]);

        Feature::query()->where('code', 'ai_review')->update(['is_enabled' => false]);
        $this->postJson('/api/v1/ai/review', ['kind' => 'email', 'text' => str_repeat('My email is clear. ', 3)])->assertForbidden();
    }
}
