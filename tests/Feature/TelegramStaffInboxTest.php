<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ChatContact;
use App\Models\ChatMessage;
use App\Models\TelegramBot;
use App\Models\User;
use App\Notifications\StaffAlertSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * Staff read and answer chats in the bot: a reply to a chat alert, or after the Reply button,
 * goes to that person on their own channel; only staff who answer chats can do either.
 * Fictional people and ids (test data).
 */
class TelegramStaffInboxTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private const STAFF = 616161;

    private const MEMBER = 727272;

    /** The message id the fake Telegram gives every message the bot sends. */
    private const SENT_ID = 77;

    private TelegramBot $bot;

    private User $owner;

    private int $updateId = 1;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.gemini.key' => 'fixture-key']);
        Http::fake([
            'api.telegram.org/file/*' => Http::response(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==')),
            'api.telegram.org/*/getFile' => Http::response(['ok' => true, 'result' => ['file_path' => 'photos/fixture.png']]),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => self::SENT_ID]]),
            'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'Fixture AI answer.']]]]]]),
        ]);
        $this->bot = TelegramBot::factory()->create(['serves_members' => true, 'username' => 'fixture_members_bot']);
        $this->owner = $this->staff('owner', ['locale' => 'en']);
        ChatContact::factory()->create(['telegram_bot_id' => $this->bot->id, 'external_id' => (string) self::STAFF, 'first_name' => 'Fixture Staff', 'language_code' => 'en', 'user_id' => $this->owner->id, 'linked_at' => now()]);
        app(StaffAlertSettings::class)->save('staff_chat_message', ['enabled' => true, 'roles' => ['owner'], 'in_app' => false, 'email' => false, 'telegram' => true], $this->owner);
    }

    private function say(int $from, string $text, array $extra = []): TestResponse
    {
        return $this->update(['message' => [
            'message_id' => 900 + $this->updateId,
            'from' => ['id' => $from, 'is_bot' => false, 'first_name' => $from === self::STAFF ? 'Fixture Staff' : 'Fixture Asker', 'language_code' => 'en'],
            'chat' => ['id' => $from, 'type' => 'private'],
            'text' => $text,
            ...$extra,
        ]]);
    }

    private function press(int $from, string $data, int $onMessage = 50): TestResponse
    {
        return $this->update(['callback_query' => [
            'id' => 'cb'.$this->updateId,
            'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'Fixture', 'language_code' => 'en'],
            'message' => ['message_id' => $onMessage, 'chat' => ['id' => $from, 'type' => 'private']],
            'data' => $data,
        ]]);
    }

    private function update(array $update): TestResponse
    {
        return $this->postJson(route('webhooks.telegram', $this->bot), ['update_id' => $this->updateId++, ...$update], ['X-Telegram-Bot-Api-Secret-Token' => $this->bot->webhook_secret])
            ->assertNoContent();
    }

    /** @return list<string> texts the bot sent or showed in one chat */
    private function textsTo(int $chatId): array
    {
        return collect(Http::recorded())->map(fn (array $pair) => $pair[0])
            ->filter(fn (Request $request) => (str_ends_with($request->url(), '/sendMessage') || str_ends_with($request->url(), '/editMessageText')) && (int) ($request->data()['chat_id'] ?? 0) === $chatId)
            ->map(fn (Request $request) => (string) $request->data()['text'])->values()->all();
    }

    private function asker(): ChatContact
    {
        return ChatContact::query()->where('external_id', (string) self::MEMBER)->sole();
    }

    private function sendPicture(int $from, array $extra = []): TestResponse
    {
        return $this->update(['message' => [
            'message_id' => 900 + $this->updateId,
            'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'Fixture Asker', 'language_code' => 'en'],
            'chat' => ['id' => $from, 'type' => 'private'],
            'photo' => [['file_id' => 'small', 'file_size' => 10], ['file_id' => 'large', 'file_size' => 100]],
            ...$extra,
        ]]);
    }

    /** @return list<array<string, mixed>> the pictures the bot sent to one chat */
    private function picturesTo(int $chatId): array
    {
        return collect(Http::recorded())->map(fn (array $pair) => $pair[0])
            ->filter(fn (Request $request) => str_ends_with($request->url(), '/sendPhoto'))
            ->map(fn (Request $request) => collect($request->data())->pluck('contents', 'name')->all())
            ->filter(fn (array $fields) => (int) ($fields['chat_id'] ?? 0) === $chatId)->values()->all();
    }

    public function test_the_alerts_for_a_new_chat_show_the_picture_and_it_can_be_answered_by_replying(): void
    {
        Storage::fake('uploads');
        app(StaffAlertSettings::class)->save('staff_chat_started', ['enabled' => true, 'roles' => ['owner'], 'in_app' => false, 'email' => false, 'telegram' => true], $this->owner);

        $this->sendPicture(self::MEMBER, ['caption' => 'Fixture caption']);

        $message = $this->asker()->messages()->sole();
        $this->assertSame(['media', 'Fixture caption'], [$message->kind, $message->body]);
        Storage::disk('uploads')->assertExists($message->media_path);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/getFile') && $request['file_id'] === 'large');

        // New conversation, then the message: both with the picture, and neither lost as words.
        $alerts = $this->picturesTo(self::STAFF);
        $this->assertCount(2, $alerts);
        $this->assertStringContainsString('si:v:'.$this->asker()->id, $alerts[0]['reply_markup']);
        $this->assertStringContainsString('Fixture caption', $alerts[1]['caption']);
        $this->assertSame([], $this->textsTo(self::STAFF));

        $this->say(self::STAFF, 'Fixture staff answer', ['reply_to_message' => ['message_id' => self::SENT_ID]]);
        $this->assertContains('Fixture staff answer', $this->textsTo(self::MEMBER));
    }

    public function test_a_voice_note_reaches_the_staff_alert_as_a_voice_message(): void
    {
        Storage::fake('uploads');
        Http::swap(new Factory);
        Http::fake([
            'api.telegram.org/file/*' => Http::response("OggS\x00\x02".str_repeat("\x00", 20)."\x01\x13OpusHead\x01\x01\x38\x01\x80\xbb\x00\x00\x00\x00\x00"),
            'api.telegram.org/*/getFile' => Http::response(['ok' => true, 'result' => ['file_path' => 'voice/fixture.oga']]),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => self::SENT_ID]]),
        ]);
        app(StaffAlertSettings::class)->save('staff_chat_started', ['enabled' => true, 'roles' => ['owner'], 'in_app' => false, 'email' => false, 'telegram' => true], $this->owner);

        $this->update(['message' => [
            'message_id' => 900 + $this->updateId,
            'from' => ['id' => self::MEMBER, 'is_bot' => false, 'first_name' => 'Fixture Asker', 'language_code' => 'en'],
            'chat' => ['id' => self::MEMBER, 'type' => 'private'],
            'voice' => ['file_id' => 'voice-file', 'file_size' => 120, 'mime_type' => 'audio/ogg'],
        ]]);

        $message = $this->asker()->messages()->sole();
        $this->assertSame(['media', '[audio]', 'ogg'], [$message->kind, $message->body, pathinfo($message->media_path, PATHINFO_EXTENSION)]);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/sendVoice') && collect($request->data())->firstWhere('name', 'chat_id')['contents'] == self::STAFF);
    }

    public function test_an_alert_still_goes_as_words_when_telegram_refuses_the_picture(): void
    {
        Storage::fake('uploads');
        Http::swap(new Factory);
        Http::fake([
            'api.telegram.org/file/*' => Http::response(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==')),
            'api.telegram.org/*/getFile' => Http::response(['ok' => true, 'result' => ['file_path' => 'photos/fixture.png']]),
            'api.telegram.org/*/sendPhoto' => Http::response(['ok' => false, 'error_code' => 400, 'description' => 'PHOTO_INVALID_DIMENSIONS'], 400),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => self::SENT_ID]]),
        ]);

        $this->sendPicture(self::MEMBER);

        $this->assertStringContainsString(__('chats.admin.inbox.image', [], 'en'), implode("\n", $this->textsTo(self::STAFF)));
    }

    public function test_staff_open_a_conversations_pictures_and_others_cannot(): void
    {
        Storage::fake('uploads');
        $this->sendPicture(self::MEMBER);
        $message = $this->asker()->messages()->whereNotNull('media_path')->sole();

        $this->press(self::STAFF, 'si:v:'.$this->asker()->id);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/editMessageText') && str_contains(json_encode($request->data()), 'si:i:'.$message->id));

        $before = count($this->picturesTo(self::STAFF));
        $this->press(self::STAFF, 'si:i:'.$message->id);
        $this->assertCount($before + 1, $this->picturesTo(self::STAFF));

        // Someone who does not answer chats: their press does nothing.
        $this->press(self::MEMBER, 'si:i:'.$message->id);
        $this->assertSame([], $this->picturesTo(self::MEMBER));
    }

    public function test_staff_answer_a_chat_by_replying_to_its_alert(): void
    {
        $this->say(self::MEMBER, 'Fixture question about my application');
        $asker = $this->asker();

        $alert = ChatMessage::query()->whereNotNull('about_chat_contact_id')->sole();
        $this->assertSame([$asker->id, (string) self::SENT_ID], [$alert->about_chat_contact_id, $alert->external_id]);
        $this->assertStringContainsString(__('telegram.staff.reply_hint', [], 'en'), implode("\n", $this->textsTo(self::STAFF)));

        $this->say(self::STAFF, 'Fixture staff answer', ['reply_to_message' => ['message_id' => self::SENT_ID]]);

        $this->assertContains('Fixture staff answer', $this->textsTo(self::MEMBER));
        $reply = $asker->messages()->where('kind', 'staff')->sole();
        $this->assertSame(['Fixture staff answer', $this->owner->id], [$reply->body, $reply->staff_id]);
        $this->assertTrue($asker->fresh()->ai_paused_until->isFuture(), 'automatic answers wait while staff talk with them');
        $this->assertTrue(AuditLog::query()->where('action', 'chats.staff_reply')->where('actor_id', $this->owner->id)->exists());
        // The staff member's own chat log names who was answered, and the answer is not asked to the AI.
        $staffLog = ChatContact::query()->where('external_id', (string) self::STAFF)->sole()->messages()->pluck('body')->implode("\n");
        $this->assertStringContainsString(__('telegram.staff.reply.logged', ['name' => $asker->displayName()], 'en'), $staffLog);
        $this->assertStringNotContainsString('Fixture AI answer.', $staffLog);
    }

    public function test_a_staff_alert_keeps_only_its_type_in_the_staff_chat_log(): void
    {
        $this->say(self::MEMBER, 'Fixture private billing detail');

        $alert = ChatMessage::query()->whereNotNull('about_chat_contact_id')->sole();
        $this->assertStringNotContainsString('Fixture private billing detail', $alert->body);
        $this->assertStringContainsString('staff_chat_message', $alert->body);
    }

    public function test_staff_read_a_conversation_and_answer_with_the_reply_button(): void
    {
        $this->say(self::MEMBER, 'Fixture question about fees');
        $asker = $this->asker();

        $this->say(self::STAFF, '/inbox');
        $this->assertStringContainsString($asker->displayName(), last($this->textsTo(self::STAFF)));

        $this->press(self::STAFF, 'si:v:'.$asker->id);
        $this->assertStringContainsString('Fixture question about fees', last($this->textsTo(self::STAFF)));
        $this->assertNotNull($asker->fresh()->inbox_read_at);

        $this->press(self::STAFF, 'si:r:'.$asker->id);
        $this->say(self::STAFF, 'Fixture fees answer');
        $this->assertContains('Fixture fees answer', $this->textsTo(self::MEMBER));

        // The reply is done: what staff write next is an ordinary message again.
        $this->say(self::STAFF, 'Fixture next message');
        $this->assertNotContains('Fixture next message', $this->textsTo(self::MEMBER));
    }

    public function test_a_whatsapp_chat_past_its_24_hours_cannot_be_answered_from_the_bot(): void
    {
        $whatsapp = ChatContact::factory()->whatsapp()->create(['first_name' => 'Fixture WhatsApp']);
        $whatsapp->messages()->create(['direction' => ChatMessage::IN, 'kind' => 'text', 'body' => 'Fixture old message']);
        ChatMessage::query()->where('chat_contact_id', $whatsapp->id)->update(['created_at' => now()->subDays(2)]);

        $this->press(self::STAFF, 'si:r:'.$whatsapp->id);
        $this->say(self::STAFF, 'Fixture late answer');

        $this->assertSame(0, $whatsapp->messages()->where('kind', 'staff')->count());
    }

    public function test_someone_who_is_not_staff_cannot_read_or_answer_chats(): void
    {
        $this->say(self::MEMBER, 'Fixture private question');
        $asker = $this->asker();
        $outsider = User::factory()->create();
        ChatContact::factory()->create(['telegram_bot_id' => $this->bot->id, 'external_id' => '838383', 'user_id' => $outsider->id, 'linked_at' => now()]);

        $this->press(838383, 'si:v:'.$asker->id);
        $this->press(838383, 'si:r:'.$asker->id);
        $this->say(838383, 'Fixture outsider text', ['reply_to_message' => ['message_id' => self::SENT_ID]]);

        $this->assertStringNotContainsString('Fixture private question', implode("\n", $this->textsTo(838383)));
        $this->assertNotContains('Fixture outsider text', $this->textsTo(self::MEMBER));
        $this->assertSame(0, ChatMessage::query()->where('kind', 'staff')->count());
    }
}
