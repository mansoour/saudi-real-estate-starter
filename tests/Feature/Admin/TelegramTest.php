<?php

namespace Tests\Feature\Admin;

use App\Jobs\SendTelegramPost;
use App\Models\PromoCode;
use App\Models\TelegramBot;
use App\Models\TelegramBroadcast;
use App\Models\TelegramChat;
use App\Models\TelegramPost;
use App\Services\Telegram\TelegramClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class TelegramTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private const TOKEN = '7000001:AAFixtureTokenThatWorksNowhere0000000';

    private function webhook(TelegramBot $bot, array $update, ?string $secret = null): TestResponse
    {
        return $this->postJson(route('webhooks.telegram', $bot), $update, ['X-Telegram-Bot-Api-Secret-Token' => $secret ?? $bot->webhook_secret]);
    }

    public function test_staff_add_a_bot_checked_with_telegram_stored_encrypted_and_shown_masked(): void
    {
        Http::fake([
            'api.telegram.org/bot'.self::TOKEN.'/getMe' => Http::response(['ok' => true, 'result' => ['id' => 7000001, 'username' => 'fixture_news_bot', 'first_name' => 'Fixture']]),
            'api.telegram.org/bot'.self::TOKEN.'/setWebhook' => Http::response(['ok' => true, 'result' => true]),
            'api.telegram.org/bot'.self::TOKEN.'/setMyCommands' => Http::response(['ok' => true, 'result' => true]),
        ]);
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->post(route('admin.telegram.bots.store'), ['name' => 'Fixture news', 'token' => self::TOKEN])
            ->assertRedirect(route('admin.telegram.bots'))->assertSessionHas('status', 'bot-added');

        $bot = TelegramBot::query()->sole();
        $this->assertSame('fixture_news_bot', $bot->username);
        $this->assertNotNull($bot->webhook_set_at);
        $this->assertStringNotContainsString(self::TOKEN, (string) DB::table('telegram_bots')->value('token'), 'encrypted at rest');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/setWebhook')
            && $request['url'] === route('webhooks.telegram', $bot) && $request['secret_token'] === $bot->webhook_secret);
        // Its command menu, in Arabic and English; the first bot serves members.
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/setMyCommands') && ($request['language_code'] ?? null) === 'ar'
            && in_array(['command' => 'me', 'description' => __('telegram.bot.commands.me', [], 'ar')], $request['commands'], true));
        $this->assertTrue($bot->serves_members);

        $this->actingAsStaff($owner)->get(route('admin.telegram.bots'))->assertOk()
            ->assertSee('@fixture_news_bot')->assertSee($bot->maskedToken())->assertDontSee(self::TOKEN);
    }

    public function test_a_token_telegram_refuses_is_not_saved(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'error_code' => 401, 'description' => 'Unauthorized'], 401)]);

        $this->actingAsStaff($this->staff('owner'))->post(route('admin.telegram.bots.store'), ['name' => 'Fixture', 'token' => self::TOKEN])
            ->assertSessionHasErrors('token');
        $this->assertDatabaseCount('telegram_bots', 0);
    }

    public function test_telegram_puts_a_chat_the_bot_joins_up_for_approval_and_marks_it_removed_when_the_bot_leaves(): void
    {
        $bot = TelegramBot::factory()->create();
        $joined = ['my_chat_member' => [
            'chat' => ['id' => -1001234567890, 'type' => 'channel', 'title' => 'قناة تجريبية', 'username' => 'fixture_channel'],
            'new_chat_member' => ['status' => 'administrator'],
        ]];

        $this->webhook($bot, $joined, 'wrong-secret')->assertNotFound();
        $this->assertDatabaseCount('telegram_chats', 0);

        $this->webhook($bot, $joined)->assertNoContent();
        $chat = TelegramChat::query()->sole();
        $this->assertSame([TelegramChat::PENDING, -1001234567890, 'channel'], [$chat->status, $chat->chat_id, $chat->type]);
        $this->assertFalse(TelegramChat::query()->deliverable()->exists(), 'nothing is posted before approval');

        $joined['my_chat_member']['new_chat_member']['status'] = 'kicked';
        $this->webhook($bot, $joined)->assertNoContent();
        $this->assertSame(TelegramChat::REMOVED, $chat->fresh()->status);

        // A private chat with the bot is not a channel or group.
        $this->webhook($bot, ['my_chat_member' => ['chat' => ['id' => 55, 'type' => 'private'], 'new_chat_member' => ['status' => 'member']]])->assertNoContent();
        $this->assertDatabaseCount('telegram_chats', 1);
    }

    public function test_staff_approve_a_chat_with_its_events_language_and_approval_rule(): void
    {
        Http::fake(['api.telegram.org/*/getChatMemberCount' => Http::response(['ok' => true, 'result' => 1250])]);
        $chat = TelegramChat::factory()->pending()->create();
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->put(route('admin.telegram.chats.update', $chat), [
            'events' => ['announcement', 'blog_post'], 'language' => 'both', 'requires_approval' => 1, 'status' => 'approved',
        ])->assertSessionHas('status', 'chat-approved');

        $chat->refresh();
        $this->assertSame([TelegramChat::APPROVED, ['announcement', 'blog_post'], 'both', true, 1250, $owner->id],
            [$chat->status, $chat->events, $chat->language, $chat->requires_approval, $chat->member_count, $chat->approved_by]);

        $this->actingAsStaff($owner)->put(route('admin.telegram.chats.update', $chat), ['events' => ['no_such_event'], 'language' => 'ar', 'status' => 'approved'])
            ->assertSessionHasErrors('events.0');
    }

    public function test_a_post_is_sent_with_its_button_and_a_chat_the_bot_lost_gets_nothing_more(): void
    {
        Http::fake(['api.telegram.org/*/sendMessage' => Http::sequence()
            ->push(['ok' => true, 'result' => ['message_id' => 321]])
            ->push(['ok' => false, 'error_code' => 403, 'description' => 'Forbidden: bot was kicked from the channel chat'], 403)]);
        $chat = TelegramChat::factory()->create();
        $post = TelegramPost::factory()->create(['telegram_chat_id' => $chat->id, 'status' => TelegramPost::QUEUED, 'message_id' => null, 'sent_at' => null,
            'button_label' => 'التفاصيل', 'button_url' => 'https://saas.example/opportunities/1']);

        (new SendTelegramPost($post->id))->handle(app(TelegramClient::class));

        $this->assertSame([TelegramPost::SENT, 321], [$post->fresh()->status, $post->fresh()->message_id]);
        Http::assertSent(fn (Request $request) => $request['chat_id'] === $chat->chat_id && $request['parse_mode'] === 'HTML'
            && $request['reply_markup']['inline_keyboard'][0][0] === ['text' => 'التفاصيل', 'url' => 'https://saas.example/opportunities/1']);

        $next = TelegramPost::factory()->create(['telegram_chat_id' => $chat->id, 'status' => TelegramPost::QUEUED, 'message_id' => null]);
        (new SendTelegramPost($next->id))->handle(app(TelegramClient::class));
        $this->assertSame(TelegramPost::FAILED, $next->fresh()->status);
        $this->assertStringContainsString('kicked', $next->fresh()->error);
        $this->assertSame(TelegramChat::REMOVED, $chat->fresh()->status);
    }

    public function test_staff_send_a_message_now_or_later_to_chosen_chats_in_each_chats_language(): void
    {
        Queue::fake([SendTelegramPost::class]);
        $owner = $this->staff('owner');
        $arabic = TelegramChat::factory()->create(['language' => 'ar']);
        $english = TelegramChat::factory()->create(['language' => 'en']);
        $notChosen = TelegramChat::factory()->create();

        $this->actingAsStaff($owner)->post(route('admin.telegram.broadcasts.store'), [
            'text_ar' => 'رسالة من الفريق', 'text_en' => 'A message from the team', 'chat_ids' => [$arabic->id, $english->id],
            'button_url' => 'https://saas.example/pricing', 'button_label_ar' => 'الخطط', 'button_label_en' => 'Plans',
        ])->assertSessionHas('status', 'broadcast-sent');

        $this->assertSame('رسالة من الفريق', $arabic->posts()->sole()->text);
        $this->assertSame(['A message from the team', 'Plans'], [$english->posts()->sole()->text, $english->posts()->sole()->button_label]);
        $this->assertSame(0, $notChosen->posts()->count());
        Queue::assertPushed(SendTelegramPost::class, 2);

        // Scheduled: nothing until it is due, then the scheduler sends it.
        $this->actingAsStaff($owner)->post(route('admin.telegram.broadcasts.store'), [
            'text_ar' => 'رسالة لاحقة', 'chat_ids' => [$arabic->id], 'send_at' => now(config('saas.business_timezone'))->addHour()->format('Y-m-d\TH:i'),
        ])->assertSessionHas('status', 'broadcast-scheduled');
        $this->assertSame(1, $arabic->posts()->count());
        $this->travel(61)->minutes();
        $this->artisan('saas:telegram-tick')->assertSuccessful();
        $this->assertSame(2, $arabic->posts()->count());
        $this->assertSame(TelegramBroadcast::SENT, TelegramBroadcast::query()->latest('id')->first()->status);

        // Staff may only send to approved chats.
        $pending = TelegramChat::factory()->pending()->create();
        $this->actingAsStaff($owner)->post(route('admin.telegram.broadcasts.store'), ['text_ar' => 'x', 'chat_ids' => [$pending->id]])
            ->assertSessionHasErrors('chat_ids.0');
    }

    public function test_staff_approve_or_reject_posts_waiting_for_approval(): void
    {
        Queue::fake([SendTelegramPost::class]);
        $owner = $this->staff('owner');
        $waiting = TelegramPost::factory()->create(['status' => TelegramPost::AWAITING, 'message_id' => null, 'sent_at' => null]);
        $rejected = TelegramPost::factory()->create(['status' => TelegramPost::AWAITING, 'message_id' => null, 'sent_at' => null]);

        $this->actingAsStaff($owner)->get(route('admin.telegram.posts', ['status' => 'awaiting_approval']))->assertOk()->assertSee('data-test="telegram-post"', false);
        $this->actingAsStaff($owner)->post(route('admin.telegram.posts.decide', $waiting), ['decision' => 'send'])->assertSessionHas('status', 'post-queued');
        $this->actingAsStaff($owner)->post(route('admin.telegram.posts.decide', $rejected), ['decision' => 'reject'])->assertSessionHas('status', 'post-rejected');

        $this->assertSame([TelegramPost::QUEUED, TelegramPost::REJECTED], [$waiting->fresh()->status, $rejected->fresh()->status]);
        Queue::assertPushed(SendTelegramPost::class, 1);
        // Rejecting it again does not apply; it can be sent again (see the test on rescheduling).
        $this->actingAsStaff($owner)->post(route('admin.telegram.posts.decide', $rejected), ['decision' => 'reject'])->assertNotFound();
    }

    public function test_staff_announce_a_promo_code_in_the_chats_that_receive_promotions(): void
    {
        Queue::fake([SendTelegramPost::class]);
        $chat = TelegramChat::factory()->create(['events' => ['promotion'], 'approved_at' => now()->subDay()]);
        $code = PromoCode::query()->create(['code' => 'FIXTURE20', 'discount_percent' => 20, 'is_active' => true, 'ends_at' => now()->addWeek()]);

        $this->actingAsStaff($this->staff('owner'))->post(route('admin.telegram.promotions', $code))->assertSessionHas('status', 'telegram-announced');

        $this->assertStringContainsString('خصم 20% برمز FIXTURE20', $chat->posts()->sole()->text);
    }

    public function test_staff_write_a_post_for_now_later_or_the_next_slot_and_can_cancel_it(): void
    {
        Queue::fake();
        $owner = $this->staff('owner');
        $chat = TelegramChat::factory()->create();
        $form = ['chats' => [$chat->id], 'text' => "عرض **مهم** <script>\nسطر ثانٍ", 'button_label' => 'افتح', 'button_url' => 'https://example.com/pricing'];

        $this->actingAsStaff($owner)->get(route('admin.telegram.posts'))->assertOk()->assertSee('data-test="telegram-post-form"', false)->assertSee('data-test="telegram-post-interval"', false);
        $this->actingAsStaff($owner)->post(route('admin.telegram.posts.store'), $form + ['when' => 'now'])->assertRedirect(route('admin.telegram.posts'));
        $now = TelegramPost::query()->sole();
        $this->assertSame([TelegramPost::QUEUED, 'manual', "عرض <b>مهم</b> &lt;script&gt;\nسطر ثانٍ"], [$now->status, $now->event, $now->text]);

        $this->actingAsStaff($owner)->post(route('admin.telegram.posts.store'), $form + ['when' => 'at', 'at' => now(config('saas.business_timezone'))->addDay()->format('Y-m-d\TH:i')]);
        $later = TelegramPost::query()->latest('id')->first();
        $this->assertSame(TelegramPost::SCHEDULED, $later->status);
        $this->actingAsStaff($owner)->post(route('admin.telegram.posts.decide', $later), ['decision' => 'reject'])->assertSessionHasNoErrors();
        $this->assertSame([TelegramPost::REJECTED, null], [$later->fresh()->status, $later->fresh()->scheduled_at]);

        $this->actingAsStaff($owner)->post(route('admin.telegram.posts.store'), $form + ['when' => 'slot']);
        $this->assertSame(TelegramPost::SCHEDULED, TelegramPost::query()->latest('id')->first()->status, 'right after another post: the next slot');
        $this->actingAsStaff($owner)->post(route('admin.telegram.posts.store'), ['chats' => [$chat->id], 'text' => 'x', 'button_label' => 'افتح', 'when' => 'now'])->assertSessionHasErrors('button_url');
    }

    public function test_staff_send_a_scheduled_post_now_or_handle_several_at_once(): void
    {
        Queue::fake();
        $owner = $this->staff('owner');
        $chat = TelegramChat::factory()->create();
        $make = fn (string $status) => TelegramPost::query()->create(['telegram_chat_id' => $chat->id, 'event' => 'manual', 'dedupe_key' => uniqid('fixture'), 'text' => 'Fixture', 'status' => $status, 'scheduled_at' => $status === TelegramPost::SCHEDULED ? now()->addDay() : null]);

        $scheduled = $make(TelegramPost::SCHEDULED);
        $this->actingAsStaff($owner)->get(route('admin.telegram.posts'))->assertSee('data-test="telegram-post-now"', false)->assertSee('data-test="telegram-posts-bulk"', false);
        $this->actingAsStaff($owner)->post(route('admin.telegram.posts.decide', $scheduled), ['decision' => 'now'])->assertSessionHas('status', 'post-queued');
        $this->assertSame([TelegramPost::QUEUED, null], [$scheduled->fresh()->status, $scheduled->fresh()->scheduled_at]);
        Queue::assertPushed(SendTelegramPost::class, 1);

        [$waiting, $later, $sent] = [$make(TelegramPost::AWAITING), $make(TelegramPost::SCHEDULED), $make(TelegramPost::SENT)];
        $this->actingAsStaff($owner)->post(route('admin.telegram.posts.bulk'), ['decision' => 'reject', 'ids' => [$waiting->id, $later->id, $sent->id]])
            ->assertSessionHas('status', 'posts-updated')->assertSessionHas('telegram_count', 2);
        $this->assertSame([TelegramPost::REJECTED, TelegramPost::REJECTED, TelegramPost::SENT], [$waiting->fresh()->status, $later->fresh()->status, $sent->fresh()->status], 'a sent post is left as it is');
    }

    public function test_staff_edit_a_post_keeping_only_telegram_formatting(): void
    {
        $owner = $this->staff('owner');
        $chat = TelegramChat::factory()->create();
        $post = TelegramPost::query()->create(['telegram_chat_id' => $chat->id, 'event' => 'manual', 'dedupe_key' => 'fixture-edit', 'text' => 'Old', 'status' => TelegramPost::SCHEDULED, 'scheduled_at' => now()->addDay()]);
        $at = now(config('saas.business_timezone'))->addDays(2)->setTime(10, 30);

        $this->actingAsStaff($owner)->get(route('admin.telegram.posts'))->assertSee('data-test="telegram-post-edit"', false);
        $this->actingAsStaff($owner)->put(route('admin.telegram.posts.update', $post), [
            'text' => '**New** <i>words</i> <script>x</script> <a href="javascript:alert(1)">bad</a> <a href="https://example.com" onclick="x">good</a>',
            'button_label' => 'Open', 'button_url' => 'https://example.com/pricing', 'scheduled_at' => $at->format('Y-m-d\TH:i'),
        ])->assertSessionHas('status', 'post-edited');

        $post->refresh();
        $this->assertSame('<b>New</b> <i>words</i> x bad <a href="https://example.com">good</a>', $post->text);
        $this->assertTrue($post->scheduled_at->equalTo($at->copy()->utc()));
        $this->assertSame('Open', $post->button_label);

        // Only a post on its way out cannot change.
        $post->update(['status' => TelegramPost::QUEUED]);
        $this->actingAsStaff($owner)->put(route('admin.telegram.posts.update', $post), ['text' => 'Late'])->assertNotFound();
    }

    public function test_a_sent_or_rejected_post_can_be_rescheduled_sent_again_or_wait_for_approval_again(): void
    {
        Queue::fake();
        $owner = $this->staff('owner');
        $chat = TelegramChat::factory()->create();
        $make = fn (string $status) => TelegramPost::query()->create(['telegram_chat_id' => $chat->id, 'event' => 'manual', 'dedupe_key' => uniqid('fixture'), 'text' => 'Fixture', 'status' => $status, 'message_id' => 5]);
        [$sent, $rejected, $again] = [$make(TelegramPost::SENT), $make(TelegramPost::REJECTED), $make(TelegramPost::SENT)];

        $this->actingAsStaff($owner)->post(route('admin.telegram.posts.decide', $sent), ['decision' => 'awaiting'])->assertSessionHasNoErrors();
        $this->assertSame(TelegramPost::AWAITING, $sent->fresh()->status);

        $at = now(config('saas.business_timezone'))->addDay()->setTime(18, 0);
        $this->actingAsStaff($owner)->put(route('admin.telegram.posts.update', $rejected), ['text' => 'Fixture again', 'scheduled_at' => $at->format('Y-m-d\TH:i')])->assertSessionHas('status', 'post-edited');
        $this->assertSame([TelegramPost::SCHEDULED, 'Fixture again'], [$rejected->fresh()->status, $rejected->fresh()->text]);
        $this->assertTrue($rejected->fresh()->scheduled_at->equalTo($at->copy()->utc()));

        $this->actingAsStaff($owner)->post(route('admin.telegram.posts.decide', $again), ['decision' => 'now']);
        $this->assertSame(TelegramPost::QUEUED, $again->fresh()->status);
        Queue::assertPushed(SendTelegramPost::class, 1);
        $this->actingAsStaff($owner)->put(route('admin.telegram.posts.update', $again), ['text' => 'Busy'])->assertNotFound();
    }

    public function test_telegram_administration_needs_its_permission(): void
    {
        $support = $this->staff('support');
        $bot = TelegramBot::factory()->create();

        foreach (['admin.telegram.bots', 'admin.telegram.chats', 'admin.telegram.templates', 'admin.telegram.broadcasts', 'admin.telegram.posts'] as $page) {
            $this->actingAsStaff($support)->get(route($page))->assertForbidden();
            $this->actingAsStaff($this->staff('owner'))->get(route($page))->assertOk();
        }
        $this->actingAsStaff($support)->delete(route('admin.telegram.bots.destroy', $bot))->assertForbidden();
        $this->assertModelExists($bot);
    }
}
