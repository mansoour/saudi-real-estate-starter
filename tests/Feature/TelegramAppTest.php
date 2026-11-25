<?php

namespace Tests\Feature;

use App\Models\ChatContact;
use App\Models\TelegramBot;
use App\Models\User;
use App\Services\Telegram\App\TelegramApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The member's app in the Telegram chat: the start journey for anyone, every section for a
 * linked member, filled in with the app's own rules, allowances counted as on the website,
 * and the answers kept out of the chat log.
 */
class TelegramAppTest extends TestCase
{
    use RefreshDatabase;

    private const PERSON = 515151;

    protected TelegramBot $bot;

    private int $updateId = 1;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.gemini.key' => 'fixture-key']);
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 77]]),
            'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'Fixture AI answer.']]]]]]),
        ]);
        $this->bot = TelegramBot::factory()->create(['serves_members' => true, 'username' => 'fixture_members_bot']);
    }

    protected function say(string $text, array $extra = []): TestResponse
    {
        return $this->update(['message' => [
            'message_id' => 900 + $this->updateId,
            'from' => ['id' => self::PERSON, 'is_bot' => false, 'first_name' => 'Fixture', 'language_code' => 'ar'],
            'chat' => ['id' => self::PERSON, 'type' => 'private'],
            ...($text === '' ? [] : ['text' => $text]),
            ...$extra,
        ]]);
    }

    protected function press(string $data): TestResponse
    {
        return $this->update(['callback_query' => [
            'id' => 'cb'.$this->updateId,
            'from' => ['id' => self::PERSON, 'is_bot' => false, 'first_name' => 'Fixture', 'language_code' => 'ar'],
            'message' => ['message_id' => 50, 'chat' => ['id' => self::PERSON, 'type' => 'private']],
            'data' => $data,
        ]]);
    }

    private function update(array $update): TestResponse
    {
        return $this->postJson(route('webhooks.telegram', $this->bot), ['update_id' => $this->updateId++, ...$update], ['X-Telegram-Bot-Api-Secret-Token' => $this->bot->webhook_secret])
            ->assertNoContent();
    }

    /** The last message the bot sent or edited: its text and buttons. */
    private function last(): array
    {
        $sent = collect(Http::recorded())->map(fn (array $pair) => $pair[0])
            ->filter(fn (Request $request) => str_ends_with($request->url(), '/sendMessage') || str_ends_with($request->url(), '/editMessageText'))->last();

        return ['text' => (string) $sent?->data()['text'], 'buttons' => json_encode($sent?->data()['reply_markup'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
    }

    private function member(): User
    {
        $member = User::factory()->create(['locale' => 'ar']);
        ChatContact::factory()->create(['telegram_bot_id' => $this->bot->id, 'external_id' => (string) self::PERSON, 'user_id' => $member->id, 'linked_at' => now()]);

        return $member;
    }

    public function test_every_section_opens_in_both_languages_with_no_missing_words(): void
    {
        $member = $this->member();
        foreach (['ar', 'en'] as $locale) {
            ChatContact::query()->sole()->update(['locale' => $locale]);
            foreach ([...array_keys(TelegramApp::SECTIONS), 'pro:g:passport', 'pro:g:contacts', 'edu:l:document', 'adm:t', 'req:r', 'opp:browse', 'jr:start'] as $path) {
                $this->press('cmd:menu');
                $this->press('a:'.$path);
                $last = $this->last();
                $this->assertDoesNotMatchRegularExpression('/\b(app|telegram)\.[a-z_]+\.[a-z_.]+/', $last['text'].$last['buttons'], "{$locale}: {$path}");
                $this->assertLessThanOrEqual(4096, mb_strlen($last['text']), $path);
            }
        }
        $this->assertNotNull($member->fresh());
    }
}
