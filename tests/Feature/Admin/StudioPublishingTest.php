<?php

namespace Tests\Feature\Admin;

use App\Jobs\SendTelegramPost;
use App\Models\SocialPost;
use App\Models\TelegramChat;
use App\Models\TelegramPost;
use App\Services\Studio\XClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class StudioPublishingTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('media');
        config(['services.x' => ['api_key' => 'fixture-key', 'api_secret' => 'fixture-secret', 'access_token' => 'fixture-token', 'access_secret' => 'fixture-token-secret']]);
    }

    /** An approved post with an Arabic picture saved. */
    private function approved(): SocialPost
    {
        Storage::disk('media')->put('studio/1/ar-wide.png', UploadedFile::fake()->image('p.png', 1200, 675)->getContent());

        return SocialPost::query()->create([
            'kind' => 'custom', 'label' => 'Fixture idea', 'status' => 'ready',
            'text_ar' => 'منشور تجريبي #إنتاجية', 'text_en' => 'Fixture post #productivity',
            'images' => [['file' => 'studio/1/ar-wide.png', 'locale' => 'ar', 'size' => 'wide']],
        ]);
    }

    public function test_an_approved_post_is_scheduled_and_goes_out_on_x_with_its_picture_and_to_telegram_channels(): void
    {
        Bus::fake([SendTelegramPost::class]);
        Http::fake([
            'api.x.com/2/media/upload' => Http::response(['data' => ['id' => '9001']]),
            'api.x.com/2/tweets' => Http::response(['data' => ['id' => '1234567890']], 201),
        ]);
        $wants = TelegramChat::factory()->create(['language' => 'ar', 'events' => ['studio'], 'approved_at' => now()->subDay()]);
        TelegramChat::factory()->create(['events' => ['blog_post'], 'approved_at' => now()->subDay()]);
        $post = $this->approved();
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->post(route('admin.studio.schedule', $post), [
            'channels' => ['x', 'telegram'], 'post_locale' => 'ar', 'scheduled_at' => now(config('saas.business_timezone'))->addHour()->format('Y-m-d\TH:i'),
        ])->assertSessionHas('status', 'studio-scheduled');
        $this->assertSame('scheduled', $post->fresh()->status);

        // Not before its time.
        $this->artisan('saas:studio-publish')->assertSuccessful();
        $this->assertSame('scheduled', $post->fresh()->status);
        Http::assertNothingSent();

        $this->travel(61)->minutes();
        $this->artisan('saas:studio-publish')->assertSuccessful();

        $post->refresh();
        $this->assertSame(['posted', 'https://x.com/i/web/status/1234567890'], [$post->status, $post->posted_url]);
        // Signed for the site's account, with the picture, the text and a link tagged as this post from X.
        Http::assertSent(fn (Request $request) => $request->url() === XClient::POST_URL
            && str_starts_with($request->header('Authorization')[0], 'OAuth ') && str_contains($request->header('Authorization')[0], 'oauth_signature=')
            && $request['media']['media_ids'] === ['9001'] && str_starts_with($request['text'], 'منشور تجريبي'));
        $telegram = TelegramPost::query()->sole();
        $this->assertSame([$wants->id, 'studio', 'studio/1/ar-wide.png', TelegramPost::QUEUED], [$telegram->telegram_chat_id, $telegram->event, $telegram->image_path, $telegram->status]);
        $this->assertSame(1, $post->results['telegram']['chats']);
    }

    public function test_a_post_x_refuses_comes_back_as_ready_with_the_reason(): void
    {
        Http::fake(['api.x.com/*' => Http::response(['detail' => 'You are not permitted to perform this action.'], 403)]);
        $post = $this->approved();

        $this->actingAsStaff($this->staff('owner'))->post(route('admin.studio.schedule', $post), ['channels' => ['x'], 'post_locale' => 'ar'])->assertSessionHasNoErrors();
        $this->artisan('saas:studio-publish')->assertSuccessful();

        $post->refresh();
        $this->assertSame(['ready', 'failed'], [$post->status, $post->results['x']['status']]);
        $this->assertStringContainsString('not permitted', $post->results['x']['error']);
        $this->actingAsStaff($this->staff('owner'))->get(route('admin.studio.index'))->assertSee('not permitted');
    }

    public function test_only_approved_posts_are_scheduled_and_one_can_be_taken_back(): void
    {
        $owner = $this->staff('owner');
        $draft = SocialPost::query()->create(['kind' => 'custom', 'label' => 'Fixture draft', 'status' => 'draft', 'text_ar' => 'نص']);
        $this->actingAsStaff($owner)->post(route('admin.studio.schedule', $draft), ['channels' => ['x'], 'post_locale' => 'ar'])->assertStatus(422);

        $post = $this->approved();
        $this->actingAsStaff($owner)->post(route('admin.studio.schedule', $post), ['channels' => ['x'], 'post_locale' => 'en', 'scheduled_at' => now(config('saas.business_timezone'))->addDay()->format('Y-m-d\TH:i')]);
        $this->actingAsStaff($owner)->post(route('admin.studio.unschedule', $post))->assertSessionHas('status', 'studio-unscheduled');
        $this->assertSame(['ready', null], [$post->fresh()->status, $post->fresh()->scheduled_at]);
    }

    public function test_a_telegram_post_with_a_picture_is_sent_as_a_photo_with_its_caption(): void
    {
        Http::fake(['api.telegram.org/*/sendPhoto' => Http::response(['ok' => true, 'result' => ['message_id' => 77]])]);
        Storage::disk('media')->put('studio/1/ar-square.png', 'fixture-png');
        $chat = TelegramChat::factory()->create(['events' => ['studio']]);
        $post = TelegramPost::query()->create(['telegram_chat_id' => $chat->id, 'event' => 'studio', 'dedupe_key' => 'studio:fixture', 'text' => 'نص المنشور', 'image_path' => 'studio/1/ar-square.png', 'status' => TelegramPost::QUEUED]);

        SendTelegramPost::dispatchSync($post->id);

        $this->assertSame([TelegramPost::SENT, 77], [$post->fresh()->status, $post->fresh()->message_id]);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/sendPhoto'));
    }
}
