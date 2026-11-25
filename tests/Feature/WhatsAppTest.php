<?php

namespace Tests\Feature;

use App\Models\ChatContact;
use App\Models\ChatMessage;
use App\Models\Faq;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeQuestion;
use App\Models\User;
use App\Notifications\Channels\WhatsAppChannel;
use App\Notifications\MemberNotification;
use App\Notifications\NotificationCatalog;
use App\Services\Chats\ChatChannels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsStaff;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

class WhatsAppTest extends TestCase
{
    use ActsAsStaff, FakesGemini, RefreshDatabase;

    private const SECRET = 'whsec_fixture';

    private const PERSON = '966500000001';

    private int $event = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeGemini(['api.ycloud.com/*' => Http::response(['id' => 'yc_fixture', 'status' => 'accepted'])]);
        config(['services.ycloud.key' => 'fixture-ycloud-key', 'services.ycloud.webhook_secret' => self::SECRET]);
        $this->channels(['enabled' => true]);
    }

    /** @param  array<string, mixed>  $whatsapp */
    private function channels(array $whatsapp): void
    {
        $all = app(ChatChannels::class)->all();
        $all['whatsapp'] = [...$all['whatsapp'], 'number' => '+966 11 000 0000', ...$whatsapp];
        app(ChatChannels::class)->save($all, $this->staff('owner'));
    }

    /** @param  array<string, mixed>  $payload */
    private function webhook(array $payload, ?string $signature = null): TestResponse
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $time = time();
        $signature ??= 't='.$time.',s='.hash_hmac('sha256', $time.'.'.$body, self::SECRET);

        return $this->call('POST', route('webhooks.ycloud'), server: ['CONTENT_TYPE' => 'application/json', 'HTTP_YCLOUD_SIGNATURE' => $signature], content: $body);
    }

    /** @param  array<string, mixed>  $message */
    private function inbound(array $message): TestResponse
    {
        return $this->webhook(['id' => 'evt_'.$this->event++, 'type' => 'whatsapp.inbound_message.received', 'whatsappInboundMessage' => [
            'wamid' => 'wamid.'.$this->event, 'from' => '+'.self::PERSON, 'to' => '+96611000000', 'customerProfile' => ['name' => 'Fixture Sara'], ...$message,
        ]])->assertNoContent();
    }

    private function say(string $text): TestResponse
    {
        return $this->inbound(['type' => 'text', 'text' => ['body' => $text]]);
    }

    /** @return list<array<string, mixed>> what went to YCloud */
    private function sent(): array
    {
        return collect(Http::recorded())->map(fn (array $pair) => $pair[0])->filter(fn (Request $request) => str_contains($request->url(), 'api.ycloud.com'))->map(fn (Request $request) => $request->data())->values()->all();
    }

    private function lastText(): string
    {
        return (string) collect($this->sent())->where('type', 'text')->last()['text']['body'];
    }

    public function test_only_signed_recent_requests_are_accepted_and_an_event_is_handled_once(): void
    {
        $this->webhook(['id' => 'evt_x'], '')->assertUnauthorized();
        $this->webhook(['id' => 'evt_x'], 't='.time().',s='.str_repeat('a', 64))->assertUnauthorized();
        $old = time() - 600;
        $body = json_encode(['id' => 'evt_x']);
        $this->webhook(['id' => 'evt_x'], 't='.$old.',s='.hash_hmac('sha256', $old.'.'.$body, self::SECRET))->assertUnauthorized();

        $this->say('مرحبا');
        $this->webhook(['id' => 'evt_1', 'type' => 'whatsapp.inbound_message.received', 'whatsappInboundMessage' => ['from' => '+'.self::PERSON, 'type' => 'text', 'text' => ['body' => 'مرحبا']]])->assertNoContent();

        $this->assertSame(1, ChatMessage::query()->where('direction', ChatMessage::IN)->count());
        $this->assertStringContainsString('أهلًا وسهلًا', $this->lastText());
    }

    public function test_a_question_is_answered_from_the_knowledge_base_logged_with_the_number_and_can_be_rated(): void
    {
        $faq = Faq::query()->create(['question' => ['ar' => 'Fixture price question', 'en' => 'Fixture price question'], 'answer' => ['ar' => 'Fixture price answer.', 'en' => 'Fixture price answer.'], 'is_published' => true]);
        $chunkId = KnowledgeChunk::query()->where('source_key', (string) $faq->id)->where('locale', 'en')->value('id');
        $this->geminiAnswers(['type' => 'general', 'found' => true, 'answer' => '**Fixture**: the price is set by the team.', 'used' => [$chunkId]]);

        $this->say('Fixture price question');

        $contact = ChatContact::query()->sole();
        $this->assertSame([ChatContact::WHATSAPP, '+'.self::PERSON, 'Fixture Sara', 'en'], [$contact->channel, $contact->phone, $contact->first_name, $contact->language_code]);
        $this->assertStringContainsString('*Fixture*: the price is set by the team.', $this->lastText());
        $this->assertStringContainsString(route('help'), $this->lastText());

        $answer = $contact->messages()->where('direction', ChatMessage::OUT)->sole();
        $buttons = collect($this->sent())->where('type', 'interactive')->sole()['interactive']['action']['buttons'];
        $this->assertSame(['fb:up:'.$answer->id, 'fb:down:'.$answer->id], array_column(array_column($buttons, 'reply'), 'id'));

        // A helpful rating is counted on the question (it can then go to the forums with this answer).
        $this->inbound(['type' => 'interactive', 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => 'fb:up:'.$answer->id, 'title' => '👍 Yes']]]);
        $this->assertSame(1, KnowledgeQuestion::query()->sole()->up_votes);

        $this->inbound(['type' => 'interactive', 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => 'fb:down:'.$answer->id, 'title' => '👎 No']]]);
        $this->assertSame(['down', KnowledgeQuestion::WRONG], [$answer->fresh()->feedback, KnowledgeQuestion::query()->sole()->status]);
    }

    public function test_the_owners_own_whatsapp_alerts_nobody_and_gets_no_ai_answer_but_stays_in_the_chat(): void
    {
        Notification::fake();
        $owner = $this->staff('owner');
        $owner->forceFill(['phone' => '0500000001'])->save();
        $support = $this->staff('support');

        $this->say('Fixture message from the owner');

        $contact = ChatContact::query()->sole();
        $this->assertTrue($contact->is_team, 'the number on the owner\'s account');
        $this->assertSame(1, $contact->messages()->where('direction', ChatMessage::IN)->count(), 'kept in the chat');
        Notification::assertNothingSentTo($support);
        Notification::assertNothingSentTo($owner);
        $this->assertSame(0, $this->generateCalls(), 'no AI answer');
    }

    public function test_a_member_links_their_account_by_sending_a_one_time_code(): void
    {
        $member = User::factory()->create(['name' => 'Fixture Sara']);

        $response = $this->actingAs($member)->post(route('whatsapp.link'))->assertRedirect(route('notifications.settings').'#whatsapp');
        $code = $response->getSession()->get('whatsapp_code');
        $this->assertSame('https://wa.me/966110000000?text='.rawurlencode('ربط '.$code), $response->getSession()->get('whatsapp_url'));
        $this->actingAs($member)->withSession($response->getSession()->only(['whatsapp_code', 'whatsapp_url']))->get(route('notifications.settings'))
            ->assertSee('data-test="whatsapp-copy"', false)->assertSee('ربط '.$code)->assertSee('+966110000000');

        $this->say('ربط '.$code);
        $this->assertSame($member->id, ChatContact::query()->sole()->user_id);
        $this->assertStringContainsString('تم الربط', $this->lastText());

        $this->say('ربط '.$code);
        $this->assertStringContainsString('انتهت صلاحية', $this->lastText());

        $this->actingAs($member)->get(route('notifications.settings'))->assertOk()->assertSee('+'.self::PERSON);
        $this->actingAs($member)->delete(route('whatsapp.unlink'))->assertRedirect(route('notifications.settings'));
        $this->assertNull(ChatContact::query()->sole()->user_id);
    }

    public function test_messages_are_logged_but_not_answered_when_muted_or_the_channel_is_off(): void
    {
        $this->say('مرحبا');
        ChatContact::query()->sole()->update(['muted_at' => now()]);
        $this->say('مرحبا');
        ChatContact::query()->sole()->update(['muted_at' => null]);
        $this->channels(['enabled' => false]);
        $this->say('مرحبا');

        $this->assertSame(3, ChatMessage::query()->where('direction', ChatMessage::IN)->count());
        $this->assertCount(1, $this->sent());
    }

    public function test_staff_reply_within_24_hours_of_the_last_message_and_automatic_answers_pause(): void
    {
        $support = $this->staff('support');
        $this->say('Fixture question for staff');
        $contact = ChatContact::query()->sole();

        $this->actingAsStaff($support)->post(route('admin.chats.reply', $contact), ['text' => 'Fixture staff reply.'])->assertSessionHas('status', 'reply-sent');
        $this->assertSame('Fixture staff reply.', $this->lastText());
        $this->assertSame('yc_fixture', $contact->messages()->where('kind', 'staff')->sole()->external_id);
        $this->assertTrue($contact->fresh()->ai_paused_until->isFuture());

        $sent = count($this->sent());
        $this->say('Another fixture question');
        $this->assertCount($sent, $this->sent(), 'no automatic answer during the pause');

        $this->travel(25)->hours();
        $this->actingAsStaff($support)->post(route('admin.chats.reply', $contact), ['text' => 'Too late.'])->assertSessionHas('status', 'reply-failed');
        $this->assertCount($sent, $this->sent());
    }

    public function test_a_picture_is_kept_and_only_staff_who_read_chats_see_it(): void
    {
        Storage::fake('uploads');
        Http::fake(['media.ycloud.com/*' => Http::response(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='))]);

        $this->inbound(['type' => 'image', 'image' => ['link' => 'https://media.ycloud.com/file/1', 'caption' => 'Fixture caption about this plan']]);

        $message = ChatMessage::query()->where('direction', ChatMessage::IN)->sole();
        $this->assertSame(['media', 'Fixture caption about this plan'], [$message->kind, $message->body]);
        Storage::disk('uploads')->assertExists($message->media_path);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'media.ycloud.com') && $request->hasHeader('X-API-Key'));

        $this->actingAsStaff($this->staff('support'))->get(route('admin.chats.show', $message->contact))
            ->assertOk()->assertSee('data-test="chat-image"', false)->assertSee('Fixture caption about this plan');
        $this->get(route('admin.chats.media', $message))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAsStaff($this->staff('translator'))->get(route('admin.chats.media', $message))->assertForbidden();
    }

    public function test_voice_notes_videos_and_documents_are_kept_and_play_or_download_for_staff(): void
    {
        Storage::fake('uploads');
        Http::fake([
            'media.ycloud.com/voice' => Http::response("OggS\x00\x02".str_repeat("\x00", 20)."\x01\x13OpusHead\x01\x01\x38\x01\x80\xbb\x00\x00\x00\x00\x00"),
            'media.ycloud.com/video' => Http::response("\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", 16)),
            'media.ycloud.com/document' => Http::response("%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"),
        ]);

        $this->inbound(['type' => 'audio', 'audio' => ['link' => 'https://media.ycloud.com/voice', 'mime_type' => 'audio/ogg; codecs=opus', 'voice' => true]]);
        $this->inbound(['type' => 'video', 'video' => ['link' => 'https://media.ycloud.com/video', 'caption' => 'Fixture video caption']]);
        $this->inbound(['type' => 'document', 'document' => ['link' => 'https://media.ycloud.com/document', 'filename' => 'fixture-invoice.pdf']]);

        [$voice, $video, $document] = ChatMessage::query()->where('direction', ChatMessage::IN)->orderBy('id')->get()->all();
        $this->assertSame(['[audio]', 'Fixture video caption', 'fixture-invoice.pdf'], [$voice->body, $video->body, $document->body]);
        $this->assertSame(['ogg', 'mp4', 'pdf'], array_map(fn (ChatMessage $m) => pathinfo($m->media_path, PATHINFO_EXTENSION), [$voice, $video, $document]));

        $this->actingAsStaff($this->staff('support'))->get(route('admin.chats.show', $voice->contact))->assertOk()
            ->assertSee('data-test="chat-audio"', false)->assertSee('data-test="chat-video"', false)->assertSee('data-test="chat-document"', false)
            ->assertDontSee('[audio]');
        $this->get(route('admin.chats.media', $voice))->assertOk()->assertHeader('Content-Type', 'audio/ogg');
        $this->assertStringStartsWith('attachment', (string) $this->get(route('admin.chats.media', $document))->assertOk()->headers->get('Content-Disposition'), 'a document is downloaded, never shown inline');
    }

    public function test_a_picture_from_elsewhere_or_a_file_that_is_no_picture_is_not_kept(): void
    {
        Storage::fake('uploads');
        Http::fake(['media.ycloud.com/*' => Http::response('<svg onload="alert(1)"></svg>')]);

        $this->inbound(['type' => 'image', 'image' => ['link' => 'https://example.test/file']]);
        $this->inbound(['type' => 'image', 'image' => ['link' => 'https://media.ycloud.com/file/2']]);

        $this->assertSame([[null, '[image]'], [null, '[image]']], ChatMessage::query()->where('direction', ChatMessage::IN)->orderBy('id')->get()->map(fn ($m) => [$m->media_path, $m->body])->all());
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'example.test'));
        $this->assertSame([], Storage::disk('uploads')->allFiles());
    }

    public function test_a_picture_is_removed_with_its_message_at_the_end_of_retention(): void
    {
        Storage::fake('uploads');
        Storage::disk('uploads')->put('chat-images/old.png', 'fixture');
        Storage::disk('uploads')->put('chat-images/new.png', 'fixture');
        $contact = ChatContact::factory()->whatsapp()->create();
        $old = $contact->messages()->create(['direction' => ChatMessage::OUT, 'kind' => 'reply', 'body' => 'old', 'media_path' => 'chat-images/old.png']);
        $old->forceFill(['created_at' => now()->subDays(ChatMessage::RETENTION_DAYS + 1)])->save();
        $contact->messages()->create(['direction' => ChatMessage::OUT, 'kind' => 'reply', 'body' => 'new', 'media_path' => 'chat-images/new.png']);

        $this->artisan('model:prune', ['--model' => [ChatMessage::class]])->assertSuccessful();

        $this->assertModelMissing($old);
        Storage::disk('uploads')->assertMissing('chat-images/old.png');
        Storage::disk('uploads')->assertExists('chat-images/new.png');
    }

    public function test_notifications_go_as_the_approved_template_only_once_switched_on(): void
    {
        $member = User::factory()->create();
        ChatContact::factory()->whatsapp()->create(['user_id' => $member->id, 'linked_at' => now(), 'phone' => '+'.self::PERSON]);

        $this->assertFalse(NotificationCatalog::onWhatsApp($member), 'off by default');
        $this->channels(['enabled' => true, 'notifications' => true, 'template' => 'saas_alert']);
        $this->assertContains(WhatsAppChannel::class, NotificationCatalog::channels($member, 'team_message'));

        $member->notify(new MemberNotification('team_message', ['subject' => 'إعلان تجريبي', 'message' => 'رسالة تجريبية.'], route('pricing')));

        $template = collect($this->sent())->where('type', 'template')->sole();
        $this->assertSame(['saas_alert', 'ar', '+'.self::PERSON], [$template['template']['name'], $template['template']['language']['code'], $template['to']]);
        $this->assertStringContainsString('إعلان تجريبي', json_encode($template['template']['components'], JSON_UNESCAPED_UNICODE));
    }
}
