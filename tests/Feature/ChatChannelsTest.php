<?php

namespace Tests\Feature;

use App\Models\ChatContact;
use App\Models\ChatMessage;
use App\Models\TelegramBot;
use App\Services\Chats\ChatChannels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsStaff;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

class ChatChannelsTest extends TestCase
{
    use ActsAsStaff, FakesGemini, RefreshDatabase;

    private const PERSON = 717171;

    private TelegramBot $bot;

    private int $updateId = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGemini(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 5]])]);
        $this->bot = TelegramBot::factory()->create(['serves_members' => true, 'username' => 'fixture_members_bot']);
    }

    /**
     * @param  array<string, array<string, bool>>  $changes
     */
    private function switchChannels(array $changes): TestResponse
    {
        $channels = array_replace_recursive(ChatChannels::DEFAULTS, $changes);

        return $this->actingAsStaff($this->staff('owner'))->put(route('admin.chats.channels.update'), ['channels' => $channels]);
    }

    private function say(string $text): void
    {
        $this->postJson(route('webhooks.telegram', $this->bot), ['update_id' => $this->updateId++, 'message' => [
            'message_id' => $this->updateId,
            'from' => ['id' => self::PERSON, 'is_bot' => false, 'first_name' => 'سارة', 'language_code' => 'ar'],
            'chat' => ['id' => self::PERSON, 'type' => 'private'],
            'text' => $text,
        ]], ['X-Telegram-Bot-Api-Secret-Token' => $this->bot->webhook_secret])->assertNoContent();
    }

    private function sent(): int
    {
        return collect(Http::recorded())->filter(fn (array $pair) => str_contains($pair[0]->url(), 'api.telegram.org'))->count();
    }

    public function test_staff_switch_a_channel_off_and_it_answers_nothing_but_still_logs(): void
    {
        $this->actingAsStaff($this->staff('owner'))->get(route('admin.chats.channels'))->assertOk()
            ->assertSee('data-test="channel-telegram"', false)->assertSee('data-test="channel-whatsapp"', false);
        $this->switchChannels(['telegram' => ['enabled' => false]])->assertSessionHas('status', 'channels-saved');

        $this->say('/help');

        $this->assertSame(0, $this->sent());
        $this->assertSame('/help', ChatMessage::query()->sole()->body);
    }

    public function test_switching_off_the_ai_leaves_commands_and_says_answers_are_off(): void
    {
        $this->switchChannels(['telegram' => ['ai_general' => false, 'ai_personal' => false]]);

        $this->say('Fixture question in plain words');

        $this->assertSame(0, $this->generateCalls());
        $text = collect(Http::recorded())->map(fn (array $pair) => $pair[0])->filter(fn (Request $r) => str_ends_with($r->url(), '/sendMessage'))->last()->data()['text'];
        $this->assertStringContainsString('لا تتم الإجابة عن الأسئلة المكتوبة حاليًا', $text);
    }

    public function test_the_inbox_shows_every_channel_and_replies_only_where_it_can(): void
    {
        $this->say('مرحبا');
        $whatsapp = ChatContact::factory()->whatsapp('966500000001')->create(['first_name' => 'Fixture WhatsApp']);
        $whatsapp->messages()->create(['direction' => ChatMessage::IN, 'kind' => 'text', 'body' => 'Fixture WhatsApp message']);
        $support = $this->staff('support');

        $this->actingAsStaff($support)->get(route('admin.chats.inbox'))->assertOk()->assertSee('Fixture WhatsApp')->assertSee('سارة');
        $this->actingAsStaff($support)->get(route('admin.chats.inbox', ['channel' => 'whatsapp']))->assertOk()->assertSee('Fixture WhatsApp')->assertDontSee('سارة');
        $this->actingAsStaff($support)->get(route('admin.chats.contacts', ['q' => '9665000']))->assertOk()->assertSee('+966500000001');

        // WhatsApp replies come with its own step; the form is not offered and a reply is refused.
        $this->actingAsStaff($support)->get(route('admin.chats.show', $whatsapp))->assertOk()->assertDontSee('data-test="chat-reply"', false);
        $this->actingAsStaff($support)->post(route('admin.chats.reply', $whatsapp), ['text' => 'Hello'])->assertSessionHas('status', 'reply-failed');
    }
}
