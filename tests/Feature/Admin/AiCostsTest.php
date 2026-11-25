<?php

namespace Tests\Feature\Admin;

use App\Models\AiCall;
use App\Models\User;
use App\Services\Ai\GeminiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class AiCostsTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.gemini.key' => 'fixture-key']);
    }

    public function test_every_ai_call_is_logged_with_its_feature_member_model_tokens_and_cost_failures_included(): void
    {
        $member = User::factory()->create();
        Http::fakeSequence('generativelanguage.googleapis.com/*')
            ->push(['candidates' => [['content' => ['parts' => [['text' => '{"ok": true}']]]]], 'modelVersion' => 'gemini-2.5-flash',
                'usageMetadata' => ['promptTokenCount' => 1000, 'candidatesTokenCount' => 200, 'thoughtsTokenCount' => 300]])
            ->push(['error' => ['message' => 'quota']], 429)
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'Hi']]]]]]);
        $ai = app(GeminiClient::class)->for('ai_writing', $member);

        $this->assertSame(['ok' => true], $ai->json('Rules.', 'Input.'));
        $this->assertNull($ai->json('Rules.', 'Input.'));

        [$answered, $failed] = AiCall::query()->orderBy('id')->get()->all();
        // Output is billed with the thinking: 1000 × $0.30 + 500 × $2.50 per million.
        $this->assertSame(['ai_writing', $member->id, 'gemini-2.5-flash', 'ok', 1000, 200, 300, '0.001550'],
            [$answered->feature, $answered->user_id, $answered->model_version, $answered->status, $answered->input_tokens, $answered->output_tokens, $answered->thinking_tokens, $answered->cost_usd]);
        $this->assertSame(['failed', 'http_429', '0.000000'], [$failed->status, $failed->error, $failed->cost_usd]);

        // A call no feature was named for is logged as "other", with no member outside a request.
        app(GeminiClient::class)->text('Rules.', 'Input.');
        $this->assertSame(['other', null], [AiCall::query()->latest('id')->first()->feature, AiCall::query()->latest('id')->first()->user_id]);
    }

    public function test_the_owner_sees_totals_filters_and_every_call_and_sets_prices(): void
    {
        $owner = $this->staff();
        $member = User::factory()->create(['email' => 'fixture-member@example.test']);
        AiCall::factory()->create(['feature' => 'chat_assistant', 'user_id' => $member->id, 'cost_usd' => 0.25]);
        AiCall::factory()->failed()->create(['feature' => 'ai_review']);
        // A model with no price yet: priced when staff add it.
        $unpriced = AiCall::factory()->create(['feature' => 'blog_article', 'model_version' => 'gemini-9-fixture', 'cost_usd' => null, 'input_tokens' => 1_000_000, 'output_tokens' => 0]);

        $this->actingAsStaff($owner)->get(route('admin.ai-costs.index'))->assertOk()
            ->assertSee('data-test="ai-model"', false)->assertSee('gemini-flash-latest')
            ->assertSee('href="https://ai.google.dev/gemini-api/docs/pricing"', false)
            ->assertSee('$0.2500')
            ->assertSee(__('admin.ai_costs.features.chat_assistant'))
            ->assertSee('http_429')
            ->assertSee(__('admin.ai_costs.prices.unpriced', ['models' => 'gemini-9-fixture']));
        $this->assertSame(3, substr_count($this->actingAsStaff($owner)->get(route('admin.ai-costs.index'))->getContent(), 'data-test="ai-call"'));

        // Filters: by member, by result.
        $byMember = $this->actingAsStaff($owner)->get(route('admin.ai-costs.index', ['member' => 'fixture-member']))->getContent();
        $this->assertSame(1, substr_count($byMember, 'data-test="ai-call"'));
        $failed = $this->actingAsStaff($owner)->get(route('admin.ai-costs.index', ['status' => 'failed']))->getContent();
        $this->assertSame(1, substr_count($failed, 'data-test="ai-call"'));

        $this->actingAsStaff($owner)->put(route('admin.ai-costs.prices'), ['prices' => [
            ['model' => 'gemini-2.5-flash', 'input' => '0.30', 'output' => '2.50', 'search' => '35'],
            ['model' => 'gemini-9-fixture', 'input' => '2', 'output' => '8', 'search' => '0'],
            ['model' => '', 'input' => '', 'output' => '', 'search' => ''],
        ]])->assertRedirect(route('admin.ai-costs.index'));
        $this->assertSame('2.000000', $unpriced->fresh()->cost_usd);

        $this->actingAsStaff($this->staff('support'))->get(route('admin.ai-costs.index'))->assertForbidden();
    }
}
