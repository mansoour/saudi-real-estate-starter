<?php

namespace Tests\Feature;

use App\Models\ChatContact;
use App\Models\ChatMessage;
use App\Models\TelegramAutoReply;
use App\Models\TelegramBot;
use App\Models\TelegramChat;
use App\Models\User;
use App\Notifications\NotificationCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class TelegramMembersTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private const PERSON = 424242;

    private TelegramBot $bot;

    private int $updateId = 1;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 77]])]);
        $this->bot = TelegramBot::factory()->create(['serves_members' => true, 'username' => 'fixture_members_bot']);
    }

    /** Someone writes to the bot in a private chat. */
    private function say(string $text, string $language = 'ar'): TestResponse
    {
        return $this->update(['message' => [
            'message_id' => $this->updateId,
            'from' => ['id' => self::PERSON, 'is_bot' => false, 'first_name' => 'سارة', 'username' => 'fixture_sara', 'language_code' => $language],
            'chat' => ['id' => self::PERSON, 'type' => 'private'],
            'text' => $text,
        ]]);
    }

    private function press(string $data): TestResponse
    {
        return $this->update(['callback_query' => [
            'id' => 'cb'.$this->updateId,
            'from' => ['id' => self::PERSON, 'is_bot' => false, 'first_name' => 'سارة', 'language_code' => 'ar'],
            'message' => ['message_id' => 50, 'chat' => ['id' => self::PERSON, 'type' => 'private']],
            'data' => $data,
        ]]);
    }

    private function update(array $update): TestResponse
    {
        return $this->postJson(route('webhooks.telegram', $this->bot), ['update_id' => $this->updateId++, ...$update], ['X-Telegram-Bot-Api-Secret-Token' => $this->bot->webhook_secret])
            ->assertNoContent();
    }

    /** The text of the last message the bot sent or edited. */
    private function lastReply(): string
    {
        $sent = collect(Http::recorded())->map(fn (array $pair) => $pair[0])
            ->filter(fn (Request $request) => str_ends_with($request->url(), '/sendMessage') || str_ends_with($request->url(), '/editMessageText'))->last();

        return (string) $sent?->data()['text'];
    }

    private function linkedMember(): User
    {
        $member = User::factory()->create(['name' => 'Fixture Sara', 'email' => 'sara@example.test', 'locale' => 'ar']);
        ChatContact::factory()->create(['telegram_bot_id' => $this->bot->id, 'external_id' => (string) self::PERSON, 'user_id' => $member->id, 'linked_at' => now()]);

        return $member;
    }

    public function test_a_member_links_their_account_with_a_one_time_link_from_the_website(): void
    {
        $member = User::factory()->create(['name' => 'Fixture Sara']);

        $location = $this->actingAs($member)->post(route('telegram.link'))->assertRedirect()->headers->get('Location');
        $this->assertMatchesRegularExpression('#^https://t\.me/fixture_members_bot\?start=link_[A-Za-z0-9]{32}$#', $location);
        $code = substr($location, strpos($location, 'start=') + 6);

        $this->say('/start '.$code);

        $person = ChatContact::query()->sole();
        $this->assertSame($member->id, $person->user_id);
        $this->assertStringContainsString('تم الربط', $this->lastReply());
        $this->assertTrue(NotificationCatalog::onTelegram($member));

        // The code works once.
        $this->say('/start '.$code);
        $this->assertStringContainsString('انتهت صلاحية', $this->lastReply());

        // Both ways are logged for staff.
        $this->assertSame([ChatMessage::IN, ChatMessage::OUT], $person->messages()->orderBy('id')->limit(2)->pluck('direction')->all());

        $this->actingAs($member)->delete(route('telegram.unlink'))->assertRedirect(route('notifications.settings'));
        $this->assertNull($person->fresh()->user_id);
    }

    public function test_anyone_sees_the_plans_but_account_commands_need_a_link(): void
    {
        $this->say('/me');
        $this->assertStringContainsString(e(__('telegram.bot.needs_link', [], 'ar')), $this->lastReply());

        $this->say('/plans');
        $this->assertStringContainsString(__('telegram.bot.plans.title', [], 'ar'), $this->lastReply());

        $this->assertDatabaseCount('telegram_chats', 0);
        $this->assertSame(1, ChatContact::query()->count());
    }

    public function test_help_lists_the_commands_in_sections_with_the_account_ones_once_linked(): void
    {
        TelegramAutoReply::factory()->create(['command' => 'pricing', 'reply_ar' => "الباقات: مجانية وبرو.\nتفاصيل أكثر.", 'is_active' => true]);

        $this->say('/help');
        $help = $this->lastReply();
        $this->assertStringContainsString(__('telegram.bot.commands.plans', [], 'ar'), $help);
        $this->assertStringContainsString('💳 /pricing — الباقات
', $help, 'its reply up to the first colon');
        TelegramAutoReply::query()->where('command', 'pricing')->update(['description_ar' => 'الباقات والأسعار']);
        $this->say('/help');
        $this->assertStringContainsString('💳 /pricing — الباقات والأسعار', $this->lastReply(), 'or the description staff wrote');
        $this->assertStringNotContainsString('/app ', $help, 'the whole app once linked');

        // Asking for something that needs an account: the same way to link as from the website.
        $this->say('/me');
        $sent = collect(Http::recorded())->map(fn (array $pair) => $pair[0])->filter(fn (Request $request) => str_ends_with($request->url(), '/sendMessage'))->last()->data();
        $this->assertStringContainsString(route('telegram.connect'), json_encode($sent['reply_markup'], JSON_UNESCAPED_SLASHES));
        $member = User::factory()->create();
        $this->actingAs($member)->get(route('telegram.connect'))->assertRedirectContains('https://t.me/'.$this->bot->username.'?start=link_');
        auth()->logout();
        $this->get(route('telegram.connect'))->assertRedirect(route('login'));
        $this->assertStringContainsString("\n\n<b>".__('telegram.bot.help_sections.about', [], 'ar').'</b>', $help, 'a line between sections');

        ChatContact::query()->where('external_id', (string) self::PERSON)->sole()->update(['user_id' => User::factory()->create()->id, 'linked_at' => now()]);
        $this->say('/help');
        $this->assertStringContainsString('📱 /app', $this->lastReply());
        $this->assertStringContainsString(__('telegram.bot.help_sections.account', [], 'ar'), $this->lastReply());
    }

    public function test_the_welcome_invites_to_the_sites_public_group_and_channel(): void
    {
        TelegramChat::factory()->create(['type' => 'supergroup', 'username' => 'fixture_students']);
        TelegramChat::factory()->create(['type' => 'channel', 'username' => 'fixture_news']);
        TelegramChat::factory()->create(['type' => 'group', 'username' => null]);
        TelegramChat::factory()->pending()->create(['type' => 'channel', 'username' => 'fixture_pending']);

        $this->say('/start');

        $sent = collect(Http::recorded())->map(fn (array $pair) => $pair[0])->filter(fn (Request $request) => str_ends_with($request->url(), '/sendMessage'))->last()->data();
        $this->assertStringContainsString('👥 '.__('telegram.bot.join.group', ['name' => '@fixture_students'], 'ar'), $sent['text']);
        $this->assertStringContainsString('📢 '.__('telegram.bot.join.channel', ['name' => '@fixture_news'], 'ar'), $sent['text']);
        $this->assertStringNotContainsString('fixture_pending', $sent['text']);
        $markup = json_encode($sent['reply_markup'], JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('https://t.me/fixture_students', $markup);
        $this->assertStringContainsString('https://t.me/fixture_news', $markup);
    }

    public function test_buttons_switch_telegram_notifications_and_the_language(): void
    {
        $member = $this->linkedMember();
        $this->assertTrue(NotificationCatalog::preferences($member)['announcement']['telegram']);

        $this->press('pref:announcement');
        $this->assertFalse(NotificationCatalog::preferences($member->fresh())['announcement']['telegram']);
        $this->assertStringContainsString('إشعارات تيليجرام', $this->lastReply());
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/editMessageText') && $request['message_id'] === 50);

        $this->press('lang:en');
        $this->assertSame('en', ChatContact::query()->sole()->locale);
        $this->assertStringContainsString('I will speak English', $this->lastReply());
    }

    public function test_the_telegram_column_shows_once_linked_and_saving_without_it_keeps_the_telegram_choices(): void
    {
        $member = User::factory()->create(['notification_preferences' => ['announcement' => ['telegram' => false]]]);

        $this->actingAs($member)->get(route('notifications.settings'))->assertOk()
            ->assertSee('data-test="telegram-connect"', false)
            ->assertDontSee('preferences[announcement][telegram]', false);
        $this->actingAs($member)->put(route('notifications.preferences'), ['preferences' => ['announcement' => ['in_app' => 1, 'email' => 1]]]);
        $this->assertFalse($member->fresh()->notification_preferences['announcement']['telegram'], 'kept while not linked');

        ChatContact::factory()->create(['telegram_bot_id' => $this->bot->id, 'user_id' => $member->id, 'linked_at' => now()]);
        $this->actingAs($member)->get(route('notifications.settings'))->assertOk()->assertSee('preferences[announcement][telegram]', false);
    }

    public function test_telegram_sends_an_update_twice_and_it_is_handled_once(): void
    {
        $update = ['update_id' => 900, 'message' => ['message_id' => 1, 'from' => ['id' => self::PERSON, 'is_bot' => false, 'first_name' => 'X'], 'chat' => ['id' => self::PERSON, 'type' => 'private'], 'text' => '/help']];
        $headers = ['X-Telegram-Bot-Api-Secret-Token' => $this->bot->webhook_secret];

        $this->postJson(route('webhooks.telegram', $this->bot), $update, $headers)->assertNoContent();
        $this->postJson(route('webhooks.telegram', $this->bot), $update, $headers)->assertNoContent();

        $this->assertSame(1, ChatMessage::query()->where('direction', ChatMessage::IN)->count());
    }

    public function test_staff_see_subscribers_and_each_conversation(): void
    {
        $member = $this->linkedMember();
        $this->say('/help');
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->get(route('admin.chats.contacts', ['filter' => 'linked']))->assertOk()
            ->assertSee('data-test="chat-contact"', false)->assertSee($member->email);
        $this->actingAsStaff($owner)->get(route('admin.chats.show', ChatContact::query()->sole()))->assertOk()
            ->assertSee('/help')->assertSee('data-test="telegram-message"', false);
        // Support staff work the chats; switching channels is for those who manage them.
        $this->actingAsStaff($this->staff('support'))->get(route('admin.chats.contacts'))->assertOk();
        $this->actingAsStaff($this->staff('support'))->get(route('admin.chats.channels'))->assertForbidden();
    }

    public function test_the_data_export_includes_the_linked_telegram_chat(): void
    {
        $member = $this->linkedMember();
        $this->say('/help');

        $export = $this->actingAs($member)->get(route('account.export'))->assertOk()->json();

        $this->assertSame('fixture_sara', $export['chats'][0]['username'] ?? null, 'as Telegram last said');
        $this->assertSame('/help', $export['chats'][0]['messages'][0]['message']);
    }
}
