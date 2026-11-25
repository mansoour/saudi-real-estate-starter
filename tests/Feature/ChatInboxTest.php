<?php

namespace Tests\Feature;

use App\Models\ChatContact;
use App\Models\ChatMessage;
use App\Models\TelegramAutoReply;
use App\Models\TelegramBot;
use App\Notifications\MemberNotification;
use App\Support\AdminBadges;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsStaff;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

class ChatInboxTest extends TestCase
{
    use ActsAsStaff, FakesGemini, RefreshDatabase;

    private const PERSON = 515151;

    private TelegramBot $bot;

    private int $updateId = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGemini(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 88]])]);
        $this->bot = TelegramBot::factory()->create(['serves_members' => true, 'username' => 'fixture_members_bot']);
    }

    private function say(string $text): TestResponse
    {
        return $this->postJson(route('webhooks.telegram', $this->bot), ['update_id' => $this->updateId++, 'message' => [
            'message_id' => $this->updateId,
            'from' => ['id' => self::PERSON, 'is_bot' => false, 'first_name' => 'سارة', 'language_code' => 'ar'],
            'chat' => ['id' => self::PERSON, 'type' => 'private'],
            'text' => $text,
        ]], ['X-Telegram-Bot-Api-Secret-Token' => $this->bot->webhook_secret])->assertNoContent();
    }

    private function lastReply(): string
    {
        $sent = collect(Http::recorded())->map(fn (array $pair) => $pair[0])->filter(fn (Request $request) => str_ends_with($request->url(), '/sendMessage'))->last();

        return (string) $sent?->data()['text'];
    }

    private function geminiCalls(): int
    {
        return $this->generateCalls();
    }

    public function test_a_staff_reply_answers_matching_words_before_any_ai_and_counts_its_uses(): void
    {
        $reply = TelegramAutoReply::factory()->create(['keywords' => ['رسوم الطلب'], 'reply_ar' => 'الرسوم تختلف حسب الجامعة.']);

        $this->say('كم رسوم الطلب؟');

        $this->assertSame('الرسوم تختلف حسب الجامعة.', $this->lastReply());
        $this->assertSame(1, $reply->fresh()->hits);
        $this->assertSame('auto', ChatMessage::query()->latest('id')->value('kind'));
        $this->assertSame(0, $this->geminiCalls());

        // Written with diacritics or extra spaces, still the same words; part of another word is not.
        $this->assertTrue($reply->matches('ما رُسوم   الطلب'));
        $this->assertFalse($reply->matches('رسوم الطلبات'));
        $hamza = TelegramAutoReply::factory()->create(['keywords' => ['أسعار']]);
        $this->assertTrue($hamza->matches('كم اسعار الخطط؟'));
    }

    public function test_a_staff_command_answers_and_joins_the_bots_menu(): void
    {
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->post(route('admin.chats.answers.store'), [
            'command' => 'fees', 'reply_ar' => 'الرسوم في صفحة الخطط.', 'is_active' => 1,
        ])->assertRedirect(route('admin.chats.answers'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/setMyCommands') && collect($request['commands'])->contains('command', 'fees'));

        $this->say('/fees');
        $this->assertSame('الرسوم في صفحة الخطط.', $this->lastReply());

        // The bot's own commands cannot be taken, and a reply needs a command or words.
        $this->actingAsStaff($owner)->post(route('admin.chats.answers.store'), ['command' => 'me', 'reply_ar' => 'x'])->assertSessionHasErrors('command');
        $this->actingAsStaff($owner)->post(route('admin.chats.answers.store'), ['reply_ar' => 'x'])->assertSessionHasErrors('keywords');
    }

    public function test_staff_reply_as_the_bot_mute_a_spammer_and_flag_a_wrong_answer(): void
    {
        $this->geminiAnswers(['type' => 'general', 'found' => true, 'answer' => 'مسار التميز مفتوح الآن.', 'used' => []]);
        $this->say('هل مسار التميز مفتوح؟');
        $person = ChatContact::query()->sole();
        $support = $this->staff('support');

        $this->actingAsStaff($support)->get(route('admin.chats.inbox'))->assertOk()->assertSee('data-test="chat-inbox-row"', false);

        $this->actingAsStaff($support)->post(route('admin.chats.reply', $person), ['text' => 'نعم، حتى 14 مايو.'])->assertSessionHas('status', 'reply-sent');
        $this->assertSame('نعم، حتى 14 مايو.', $this->lastReply());
        $staffReply = ChatMessage::query()->latest('id')->first();
        $this->assertSame(['staff', $support->id], [$staffReply->kind, $staffReply->staff_id]);

        $answer = ChatMessage::query()->where('kind', 'ai')->sole();
        $this->actingAsStaff($support)->post(route('admin.chats.pause', $person))->assertSessionHas('status', 'ai-resumed');
        $this->actingAsStaff($support)->post(route('admin.chats.flag', $answer))->assertSessionHas('status', 'flagged');
        $this->assertNotNull($answer->fresh()->flagged_at);
        $this->actingAsStaff($this->staff('owner'))->get(route('admin.chats.answers', ['from' => $answer->id]))->assertOk()->assertSee('هل مسار التميز مفتوح؟');

        $this->actingAsStaff($support)->post(route('admin.chats.mute', $person))->assertSessionHas('status', 'muted');
        $sentBefore = collect(Http::recorded())->count();
        $this->say('رسالة مزعجة');
        $this->assertSame($sentBefore, collect(Http::recorded())->count(), 'nothing sent to a muted person');
        $this->assertSame('رسالة مزعجة', ChatMessage::query()->latest('id')->value('body'), 'still logged');

        // Support staff use the inbox, not the bots' settings.
        $this->actingAsStaff($support)->get(route('admin.chats.answers'))->assertForbidden();
    }

    public function test_the_chat_reads_like_a_conversation_and_ignores_another_pages_message(): void
    {
        $this->say('Fixture first question');
        $person = ChatContact::query()->sole();
        $owner = $this->staff('owner');

        $page = $this->actingAsStaff($owner)->withSession(['status' => 'notifications-read'])->get(route('admin.chats.show', $person))->assertOk()
            ->assertSee('data-test="chat-thread"', false)
            ->assertDontSee('chats.admin.status');
        // Oldest first, like a chat: the question before the answer to it.
        $page->assertSeeInOrder(['Fixture first question', 'لا تتوفر لديّ هذه المعلومة']);
    }

    public function test_the_team_writing_to_the_bot_alerts_nobody_counts_as_read_and_gets_no_ai_answer(): void
    {
        Notification::fake();
        $owner = $this->staff('owner');
        $this->say('Fixture first message from the owner');
        $person = ChatContact::query()->sole();
        $this->actingAsStaff($owner)->post(route('admin.chats.team', $person))->assertSessionHas('status', 'team');
        $this->assertTrue($person->fresh()->is_team);
        $calls = $this->geminiCalls();
        $before = Notification::sent($owner, MemberNotification::class)->count();

        $this->travel(2)->hours();
        $this->say('Fixture question from the owner about tracks?');

        $this->assertSame($before, Notification::sent($owner, MemberNotification::class)->count(), 'no alert to staff');
        $this->assertSame($calls, $this->geminiCalls(), 'no AI call');
        $this->assertStringContainsString(__('telegram.bot.team_no_ai', [], 'ar'), $this->lastReply());
        $this->assertArrayNotHasKey('chats', AdminBadges::for($owner));
        $this->get(route('admin.chats.show', $person))->assertOk()->assertSee('Fixture question from the owner about tracks?')->assertSee('data-test="chat-team-note"', false);
    }

    public function test_a_contact_linked_to_a_staff_account_is_the_team_without_marking_it(): void
    {
        $staff = $this->staff('support');
        $this->say('Fixture message');
        $person = ChatContact::query()->sole();
        $this->assertFalse($person->isTeam());

        $person->update(['user_id' => $staff->id, 'linked_at' => now()]);

        $this->assertTrue($person->fresh()->isTeam());
    }

    public function test_staff_hear_of_a_new_chat_once_per_conversation_and_see_counts_in_the_menu(): void
    {
        Notification::fake();
        $owner = $this->staff('owner');
        $alerts = fn () => Notification::sent($owner, MemberNotification::class)->filter(fn (MemberNotification $n) => $n->type === 'staff_chat_message')->count();

        $this->say('Fixture first message');
        $this->say('Fixture second message');
        $this->assertSame(1, $alerts(), 'one alert for the conversation');
        $person = ChatContact::query()->sole();
        Notification::assertSentTo($owner, MemberNotification::class, fn (MemberNotification $n) => $n->type === 'staff_chat_message'
            && $n->params['message'] === 'Fixture first message' && $n->url === route('admin.chats.show', $person));

        $menu = $this->actingAsStaff($owner)->get(route('admin.dashboard'))->assertOk();
        $this->assertSame(['chats' => 1], array_intersect_key(AdminBadges::for($owner), ['chats' => 0]));
        $menu->assertSee('data-test="admin-badge"', false);

        // Opened: no count; the next message is a new conversation.
        $this->actingAsStaff($owner)->get(route('admin.chats.show', $person))->assertOk();
        $this->assertArrayNotHasKey('chats', AdminBadges::for($owner));
        $this->travel(1)->minutes();
        $this->say('Fixture message after reading');
        $this->assertSame(2, $alerts());

        // Feedback buttons and commands are not messages to staff.
        $this->actingAsStaff($owner)->get(route('admin.chats.show', $person));
        $this->travel(2)->hours();
        $this->say('/help');
        $this->assertSame(2, $alerts());
    }
}
