<?php

namespace Tests\Feature;

use App\Models\ChatMessage;
use App\Models\Faq;
use App\Models\ForumCategory;
use App\Models\ForumThread;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeQuestion;
use App\Models\TelegramBot;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Notifications\NotificationCatalog;
use App\Services\Community\ChatQuestions;
use App\Services\Knowledge\KnowledgeLibrary;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsStaff;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

/**
 * Chat questions (Telegram, WhatsApp, the app) reaching the forums from the knowledge base.
 * Fictional questions and answers (test data).
 */
class ChatQuestionsTest extends TestCase
{
    use ActsAsStaff, FakesGemini, RefreshDatabase;

    private const PERSON = 727272;

    private TelegramBot $bot;

    private int $updateId = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGemini(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 99]])]);
        $this->bot = TelegramBot::factory()->create(['serves_members' => true, 'username' => 'fixture_members_bot']);
        // Fixture labels on two of the categories a new installation has.
        ForumCategory::query()->where('slug', 'general')->update(['prefix_type' => 'list', 'prefixes' => json_encode([['key' => 'tracks', 'en' => 'Tracks', 'ar' => 'المسارات']])]);
        ForumCategory::query()->where('slug', 'help')->update(['prefix_type' => 'list', 'prefixes' => json_encode([['key' => 'applying', 'en' => 'Applying', 'ar' => 'التقديم']])]);
    }

    private function say(string $text): TestResponse
    {
        return $this->postJson(route('webhooks.telegram', $this->bot), ['update_id' => $this->updateId++, 'message' => [
            'message_id' => $this->updateId,
            'from' => ['id' => self::PERSON, 'is_bot' => false, 'first_name' => 'Fixture Asker', 'username' => 'fixture_asker', 'language_code' => 'ar'],
            'chat' => ['id' => self::PERSON, 'type' => 'private'],
            'text' => $text,
        ]], ['X-Telegram-Bot-Api-Secret-Token' => $this->bot->webhook_secret])->assertNoContent();
    }

    private function press(string $data): void
    {
        $this->postJson(route('webhooks.telegram', $this->bot), ['update_id' => $this->updateId++, 'callback_query' => [
            'id' => 'cb'.$this->updateId,
            'from' => ['id' => self::PERSON, 'is_bot' => false, 'first_name' => 'Fixture Asker', 'language_code' => 'ar'],
            'message' => ['message_id' => 50, 'chat' => ['id' => self::PERSON, 'type' => 'private']],
            'data' => $data,
        ]], ['X-Telegram-Bot-Api-Secret-Token' => $this->bot->webhook_secret])->assertNoContent();
    }

    /** A question the knowledge base answers from a fictional FAQ. */
    private function askAnswered(string $question): ChatMessage
    {
        $faq = Faq::query()->create(['question' => ['ar' => $question, 'en' => $question], 'answer' => ['ar' => 'Fixture price answer.', 'en' => 'Fixture price answer.'], 'is_published' => true]);
        $chunk = KnowledgeChunk::query()->where('source_key', (string) $faq->id)->where('locale', 'ar')->value('id');
        $this->geminiAnswers(['type' => 'general', 'found' => true, 'answer' => 'Fixture: the price is set by the team.', 'used' => [$chunk]]);
        $this->say($question);

        return ChatMessage::query()->where('direction', 'out')->latest('id')->firstOrFail();
    }

    public function test_a_question_rated_helpful_becomes_a_thread_with_the_answer_without_naming_the_asker(): void
    {
        $answer = $this->askAnswered('Fixture price question, call me on +966 55 123 4567');
        $this->press('fb:up:'.$answer->id);
        $this->assertSame(1, KnowledgeQuestion::query()->sole()->up_votes, 'the helpful rating is counted on the question');
        $this->geminiAnswers(['section' => 'general', 'label' => 'tracks', 'title' => 'Fixture title about the monthly price']);

        $this->artisan('saas:chat-questions')->assertSuccessful();

        $thread = ForumThread::query()->with(['category', 'posts.author.memberProfile'])->sole();
        $this->assertSame(['general', 'tracks', 'Fixture Title About the Monthly Price'], [$thread->category->slug, $thread->prefix, $thread->title]);
        $this->assertSame(['telegram_questions', 'site_assistant'], $thread->posts->sortBy('id')->map(fn ($post) => $post->author->memberProfile->username)->values()->all());
        $this->assertStringContainsString('[…]', $thread->posts->sortBy('id')->first()->body);
        $this->assertStringNotContainsString('123 4567', $thread->posts->sortBy('id')->first()->body);
        $this->assertStringContainsString('the price is set by the team', $thread->posts->sortBy('id')->last()->body);
        $this->assertSame([ChatQuestions::PUBLISHED, $thread->id], [KnowledgeQuestion::query()->sole()->forum_status, KnowledgeQuestion::query()->sole()->forum_thread_id]);
        $this->get($thread->url())->assertOk()->assertDontSee('Fixture Asker')->assertDontSee('fixture_asker');
    }

    public function test_a_question_without_a_helpful_answer_waits_a_day_then_staff_review_it_and_a_verified_answer_follows(): void
    {
        $this->geminiAnswers(['type' => 'general', 'found' => false, 'answer' => '', 'used' => []]);
        $this->say('Fixture question nobody wrote about yet');

        $this->artisan('saas:chat-questions')->assertSuccessful();
        $this->assertNull(KnowledgeQuestion::query()->sole()->forum_status, 'still within the day to rate');

        $this->travel(ChatQuestions::RATING_HOURS + 1)->hours();
        $this->geminiAnswers(['section' => 'help', 'label' => null, 'title' => 'Fixture question for the forum']);
        $this->artisan('saas:chat-questions')->assertSuccessful();
        $question = KnowledgeQuestion::query()->sole();
        $this->assertSame([ChatQuestions::REVIEW, false], [$question->forum_status, $question->forum_with_answer]);
        $this->assertSame(0, ForumThread::query()->count());

        $moderator = $this->staff('support');
        $this->actingAsStaff($moderator)->get(route('admin.knowledge.forum'))->assertOk()->assertSee('Fixture question nobody wrote about yet');
        // A label the section does not offer is refused.
        $form = ['title' => 'Fixture question for the forum', 'question' => 'Fixture question nobody wrote about yet', 'category' => 'help', 'prefix' => 'GB'];
        $this->actingAsStaff($moderator)->post(route('admin.knowledge.forum.publish', $question), $form)->assertSessionHasErrors('prefix');

        $this->actingAsStaff($moderator)->post(route('admin.knowledge.forum.publish', $question), [...$form, 'prefix' => 'applying'])->assertRedirect(route('admin.knowledge.forum'));
        $thread = ForumThread::query()->with('category')->sole();
        $this->assertSame(['help', 'applying', 1], [$thread->category->slug, $thread->prefix, $thread->posts()->count()]);
        $this->assertSame([ChatQuestions::PUBLISHED, $moderator->id], [$question->fresh()->forum_status, $question->fresh()->forum_decided_by]);

        // Staff answer it later in the knowledge base: the answer becomes the thread's reply.
        app(KnowledgeLibrary::class)->verify($question->fresh(), 'إجابة الفريق المعتمدة للاختبار.', null, $this->staff('owner'));
        $this->assertSame(2, $thread->posts()->count());
        $this->assertStringContainsString('إجابة الفريق المعتمدة للاختبار.', $thread->posts()->latest('id')->first()->body);
        $this->assertTrue($question->fresh()->forum_with_answer);
    }

    public function test_a_question_from_any_chat_goes_with_the_answer_staff_verified(): void
    {
        // As WhatsApp and the app's assistant leave it: a question in the knowledge base, answered by staff.
        $question = KnowledgeQuestion::factory()->create([
            'question' => 'Fixture question from WhatsApp about allowances', 'status' => KnowledgeQuestion::VERIFIED,
            'answer_ar' => 'إجابة معتمدة للاختبار.', 'answer_en' => 'Fixture verified answer.',
        ]);
        $this->geminiAnswers(['section' => 'help', 'label' => null, 'title' => 'Fixture allowances question']);

        $this->artisan('saas:chat-questions')->assertSuccessful();

        $thread = ForumThread::query()->sole();
        $this->assertStringContainsString('إجابة معتمدة للاختبار.', $thread->posts()->latest('id')->first()->body);
        $this->assertSame(ChatQuestions::PUBLISHED, $question->fresh()->forum_status);

        // A question about the asker's own account never goes.
        KnowledgeQuestion::factory()->create(['question' => 'Fixture question about my own account', 'kind' => 'personal', 'created_at' => now()->subDays(3)]);
        $this->artisan('saas:chat-questions')->assertSuccessful();
        $this->assertSame(1, ForumThread::query()->count());
    }

    public function test_nothing_reaches_the_forums_or_calls_the_ai_while_the_community_is_off(): void
    {
        $owner = $this->staff('owner');
        app(SettingsService::class)->update(['community.enabled' => false], $owner);
        $question = KnowledgeQuestion::factory()->create([
            'question' => 'Fixture verified question while the community is off', 'status' => KnowledgeQuestion::VERIFIED,
            'answer_ar' => 'إجابة معتمدة للاختبار.', 'answer_en' => 'Fixture verified answer.',
        ]);

        $this->artisan('saas:chat-questions')->assertSuccessful();

        $this->assertSame(0, ForumThread::query()->count());
        $this->assertNull($question->fresh()->forum_status, 'it waits for the community to come back');
        $this->assertSame(0, $this->generateCalls(), 'no AI filing');
        $this->assertArrayNotHasKey('community', NotificationCatalog::grouped(User::factory()->create()));

        // Switched back on, the question goes.
        app(SettingsService::class)->update(['community.enabled' => true], $owner);
        $this->geminiAnswers(['section' => 'help', 'label' => null, 'title' => 'Fixture question after the community is back']);
        $this->artisan('saas:chat-questions')->assertSuccessful();
        $this->assertSame(1, ForumThread::query()->count());
    }

    public function test_settings_switch_each_kind_off_and_greetings_and_repeats_never_reach_the_forums(): void
    {
        app(SettingsService::class)->update(['community.telegram_answered' => 'off'], User::factory()->create());
        $answer = $this->askAnswered('Fixture price question about allowances');
        $this->press('fb:up:'.$answer->id);
        $this->artisan('saas:chat-questions')->assertSuccessful();
        $this->assertSame(ChatQuestions::SKIPPED, KnowledgeQuestion::query()->sole()->forum_status);

        $this->say('مرحبا');
        $this->assertSame(1, KnowledgeQuestion::query()->count(), 'a greeting is not a question');

        // Asked twice in the same words: one question, once in the forums.
        app(SettingsService::class)->update(['community.telegram_unanswered' => 'review'], User::factory()->create());
        foreach ([1, 2] as $time) {
            $this->geminiAnswers(['type' => 'general', 'found' => false, 'answer' => '', 'used' => []]);
            $this->say('Fixture question asked twice by people');
        }
        $this->travel(ChatQuestions::RATING_HOURS + 1)->hours();
        $this->artisan('saas:chat-questions')->assertSuccessful();
        $twice = KnowledgeQuestion::query()->where('question', 'Fixture question asked twice by people')->sole();
        $this->assertSame([2, ChatQuestions::REVIEW], [$twice->asked_count, $twice->forum_status]);

        $this->actingAsStaff($this->staff('translator'))->get(route('admin.knowledge.forum'))->assertForbidden();
    }

    public function test_staff_and_members_hear_of_chat_questions_on_the_channels_they_chose(): void
    {
        $moderator = $this->staff('support');
        $member = User::factory()->create();
        $emailToo = User::factory()->create(['notification_preferences' => ['forum_telegram_unanswered' => ['in_app' => true, 'email' => true, 'telegram' => false, 'whatsapp' => false]]]);
        $quiet = User::factory()->create(['notification_preferences' => ['forum_telegram_answered' => ['in_app' => false, 'email' => false, 'telegram' => false, 'whatsapp' => false]]]);
        Notification::fake();

        // Published at once (rated helpful): staff hear it was published, members that it was answered.
        $answer = $this->askAnswered('Fixture price question for everyone');
        $this->press('fb:up:'.$answer->id);
        $this->geminiAnswers(['section' => 'help', 'label' => null, 'title' => 'Fixture price question title']);
        $this->artisan('saas:chat-questions')->assertSuccessful();

        $thread = ForumThread::query()->sole();
        Notification::assertSentTo($moderator, MemberNotification::class, fn (MemberNotification $n) => $n->type === 'staff_telegram_answered' && $n->params['review'] === false && $n->url === $thread->url());
        Notification::assertSentTo($member, MemberNotification::class, fn (MemberNotification $n, array $channels) => $n->type === 'forum_telegram_answered' && $channels === ['database']);
        Notification::assertNotSentTo($quiet, MemberNotification::class, fn (MemberNotification $n, array $channels) => $n->type === 'forum_telegram_answered' && $channels !== []);
        foreach ($thread->posts()->with('author')->get() as $post) {
            Notification::assertNotSentTo($post->author, MemberNotification::class, fn (MemberNotification $n, array $channels) => $channels !== []);
        }

        // Waiting for review: staff hear it is waiting; members hear nothing until it is published.
        $this->geminiAnswers(['type' => 'general', 'found' => false, 'answer' => '', 'used' => []]);
        $this->say('Fixture question nobody wrote about for review');
        $this->travel(ChatQuestions::RATING_HOURS + 1)->hours();
        $this->geminiAnswers(['section' => 'help', 'label' => null, 'title' => 'Fixture question for review']);
        $this->artisan('saas:chat-questions')->assertSuccessful();
        Notification::assertSentTo($moderator, MemberNotification::class, fn (MemberNotification $n) => $n->type === 'staff_telegram_unanswered' && $n->params['review'] === true && $n->url === route('admin.knowledge.forum'));
        Notification::assertNotSentTo($member, MemberNotification::class, fn (MemberNotification $n) => $n->type === 'forum_telegram_unanswered');

        $this->actingAsStaff($moderator)->post(route('admin.knowledge.forum.publish', KnowledgeQuestion::query()->where('forum_status', ChatQuestions::REVIEW)->sole()), [
            'title' => 'Fixture question for review', 'question' => 'Fixture question nobody wrote about for review', 'category' => 'help',
        ])->assertRedirect();
        Notification::assertSentTo($emailToo, MemberNotification::class, fn (MemberNotification $n, array $channels) => $n->type === 'forum_telegram_unanswered' && in_array('mail', $channels, true));
        Notification::assertNotSentTo($moderator, MemberNotification::class, fn (MemberNotification $n) => $n->type === 'staff_telegram_unanswered' && $n->params['review'] === false);

        // Both kinds are in each member's notification settings.
        $this->actingAs($member)->get(route('profile.edit'))->assertOk();
        $this->assertContains('forum_telegram_answered', NotificationCatalog::grouped($member)['community']);
        $this->assertContains('forum_telegram_unanswered', NotificationCatalog::grouped($member)['community']);
        $this->assertContains('staff_telegram_answered', NotificationCatalog::grouped($moderator)['staff']);
    }

    public function test_questions_asked_before_go_to_staff_review_even_with_a_verified_answer(): void
    {
        $earlier = KnowledgeQuestion::factory()->create([
            'question' => 'Fixture earlier question about prices', 'status' => KnowledgeQuestion::VERIFIED, 'answer_ar' => 'إجابة سابقة للاختبار.',
        ]);
        $earlier->forceFill(['forum_status' => ChatQuestions::EARLIER])->save();
        $moderator = $this->staff('support');
        Notification::fake();

        $this->artisan('saas:chat-questions')->assertSuccessful();

        $this->assertSame([ChatQuestions::REVIEW, true], [$earlier->fresh()->forum_status, $earlier->fresh()->forum_with_answer]);
        $this->assertSame(0, ForumThread::query()->count(), 'not published on its own');
        Notification::assertNotSentTo($moderator, MemberNotification::class, fn (MemberNotification $n) => str_starts_with($n->type, 'staff_telegram_'));

        // Not filed into a section yet: the review page offers the general section.
        $earlier->forceFill(['forum_category_id' => null])->save();
        $this->actingAsStaff($moderator)->get(route('admin.knowledge.forum'))->assertOk()->assertSee('Fixture earlier question about prices');
    }

    public function test_numbers_that_could_name_someone_are_taken_out_and_years_and_scores_stay(): void
    {
        $this->assertSame('Email […] or call […], fall 2026-2027 with IELTS 6.5, ask […]', ChatQuestions::anonymize('Email sara.k@example.test or call 0551234567, fall 2026-2027 with IELTS 6.5, ask @fixture_asker'));
    }
}
