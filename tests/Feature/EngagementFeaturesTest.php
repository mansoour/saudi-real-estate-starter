<?php

namespace Tests\Feature;

use App\Models\ForumAttachment;
use App\Models\ForumThread;
use App\Models\MemberProfile;
use App\Models\SitePresence;
use App\Models\Testimonial;
use App\Models\User;
use App\Services\Community\CommunityGuides;
use App\Settings\SecretStore;
use App\Settings\SettingsService;
use App\Support\CloudStorage;
use App\Support\UploadStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class EngagementFeaturesTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    /**
     * @param  array<string, mixed>  $values
     */
    private function settings(array $values): void
    {
        app(SettingsService::class)->update($values, User::factory()->create());
    }

    public function test_member_uploads_switch_to_r2_only_when_fully_configured(): void
    {
        $uploads = app(UploadStorage::class);
        $owner = User::factory()->create();

        $this->settings(['storage.r2_places' => ['uploads'], 'storage.r2_account_id' => str_repeat('a', 32), 'storage.r2_bucket' => 'fixture-bucket']);
        $this->assertFalse($uploads->usesR2()); // keys missing

        app(SecretStore::class)->put('r2_access_key_id', 'FIXTUREKEY123', $owner);
        app(SecretStore::class)->put('r2_secret_access_key', 'FIXTURESECRET456', $owner);
        $this->assertTrue($uploads->usesR2());

        // Every upload goes to the bucket's uploads folder; ones not copied yet are read from the server.
        app(CloudStorage::class)->configure();
        $this->assertSame('split', config('filesystems.disks.uploads.driver'));
        $this->assertSame(['*'], config('filesystems.disks.uploads.r2_folders'));
        $this->assertSame('https://'.str_repeat('a', 32).'.r2.cloudflarestorage.com', app(CloudStorage::class)->disk()['endpoint']);
        $this->assertSame('fixture-bucket', app(CloudStorage::class)->disk()['bucket']);
    }

    public function test_forum_posts_carry_pictures_readable_by_who_can_see_the_thread(): void
    {
        Storage::fake('uploads');
        $author = MemberProfile::factory()->create(['username' => 'fixture_author'])->user;

        $this->actingAs($author)->post(route('community.threads.store'), [
            'category' => 'general',
            'title' => 'Fixture campus pictures',
            'body' => 'Fixture body with pictures.',
            'images' => [UploadedFile::fake()->image('a.jpg', 800, 600), UploadedFile::fake()->image('b.png', 400, 400)],
        ])->assertRedirect();

        $attachment = ForumAttachment::query()->firstOrFail();
        $this->assertSame(2, ForumAttachment::query()->count());
        Storage::disk('uploads')->assertExists($attachment->path);

        $thread = ForumThread::query()->firstOrFail();
        $this->get($thread->url())->assertSee('data-test="attachments"', false);
        $this->get($attachment->url())->assertOk();

        $thread->category->update(['view_access' => 'members']);
        auth()->logout();
        $this->get($attachment->url())->assertNotFound();
    }

    public function test_recaptcha_guards_contact_and_sign_up_when_switched_on(): void
    {
        $owner = User::factory()->create();
        app(SecretStore::class)->put('recaptcha_site_key', 'fixture-site-key', $owner);
        app(SecretStore::class)->put('recaptcha_secret_key', 'fixture-secret-key', $owner);
        $this->settings(['security.recaptcha_contact' => true, 'security.recaptcha_register' => true]);
        $message = ['name' => 'Fixture', 'email' => 'fixture@example.test', 'topic' => 'general', 'message' => 'A fixture message long enough.'];

        // Google's script is fetched once someone starts on the form, not with the page.
        $this->get('/contact')->assertSee('data-recaptcha-src="https://www.google.com/recaptcha/api.js?render=fixture-site-key"', false)
            ->assertDontSee('<script src="https://www.google.com/recaptcha', false);
        $this->get('/register')->assertSee('data-recaptcha="register"', false);

        Http::fake(['www.google.com/*' => Http::sequence()
            ->push(['success' => true, 'action' => 'contact', 'score' => 0.2])
            ->push(['success' => true, 'action' => 'contact', 'score' => 0.9])]);
        $this->post('/contact', [...$message, 'recaptcha_token' => 'low-score'])->assertSessionHasErrors('recaptcha_token');
        $this->post('/contact', [...$message, 'recaptcha_token' => 'good'])->assertSessionHasNoErrors();

        $this->post('/register', ['name' => 'Fixture', 'email' => 'new@example.test', 'password' => 'password-123', 'password_confirmation' => 'password-123', 'terms' => 1])
            ->assertSessionHasErrors('recaptcha_token');
    }

    public function test_visits_are_recorded_and_staff_see_who_is_online(): void
    {
        $member = User::factory()->create(['name' => 'Fixture Visitor']);

        $this->actingAs($member)->get('/pricing')->assertOk();
        $presence = SitePresence::query()->sole();
        $this->assertSame('/pricing', $presence->path);
        $this->assertSame($member->id, $presence->user_id);

        $this->actingAsStaff($this->staff('owner'))->get(route('admin.visits.index'))->assertOk()
            ->assertSee('data-test="live-visitor"', false)->assertSee('Fixture Visitor');

        $this->settings(['engagement.live_visitors' => false, 'engagement.forum_online' => false]);
        SitePresence::query()->delete();
        $this->get('/pricing');
        $this->assertSame(0, SitePresence::query()->count());
    }

    public function test_the_forum_shows_who_is_online_there(): void
    {
        $member = MemberProfile::factory()->create(['username' => 'fixture_online'])->user;

        $this->actingAs($member)->get(route('community.index'))->assertOk();
        $this->actingAs($member)->get(route('community.index'))->assertSee('data-test="forum-online"', false)->assertSee(route('community.members.show', 'fixture_online'), false);
    }

    public function test_live_cards_show_only_where_and_to_whom_staff_choose(): void
    {
        $this->settings(['engagement.activity_cards' => true]);
        $this->get('/')->assertSee('data-test="activity-card"', false);

        $this->settings(['engagement.activity_audience' => 'members']);
        $this->get('/')->assertDontSee('data-test="activity-card"', false);
        $this->actingAs(User::factory()->create())->get('/')->assertSee('data-test="activity-card"', false);

        $this->settings(['engagement.activity_audience' => 'all', 'engagement.activity_pages' => ['blog']]);
        $this->get('/')->assertDontSee('data-test="activity-card"', false);
    }

    public function test_the_live_cards_page_saves_and_returns_to_itself(): void
    {
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->get(route('admin.live-cards'))->assertOk()->assertSee('data-test="live-cards-settings"', false);
        $this->actingAsStaff($owner)->get(route('admin.settings.edit'))->assertDontSee('data-test="settings-live_cards"', false);
        $this->actingAsStaff($owner)->put(route('admin.settings.update'), ['back' => 'live-cards', 'settings' => ['engagement_activity_audience' => 'guests']])
            ->assertRedirect(route('admin.live-cards'));
        $this->assertSame('guests', app(SettingsService::class)->get('engagement.activity_audience'));
    }

    public function test_the_whatsapp_button_follows_its_setting(): void
    {
        // Off by default: a new installation has no number.
        $this->get('/')->assertDontSee('data-test="whatsapp-button"', false);

        $this->settings(['engagement.whatsapp_enabled' => true, 'engagement.whatsapp_number' => '+966500000000']);
        $this->get('/')->assertSee('https://wa.me/966500000000', false);
        $this->settings(['engagement.whatsapp_enabled' => false]);
        $this->get('/')->assertDontSee('data-test="whatsapp-button"', false);
    }

    public function test_the_whatsapp_button_shows_only_on_the_pages_chosen_for_it(): void
    {
        // Once switched on, as for the verification seal: the home page, not the blog or the members' app.
        $this->settings(['engagement.whatsapp_enabled' => true, 'engagement.whatsapp_number' => '+966500000000']);
        $this->get('/')->assertSee('data-test="whatsapp-button"', false);
        $this->get(route('blog.index'))->assertDontSee('data-test="whatsapp-button"', false);
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertDontSee('data-test="whatsapp-button"', false);

        $this->settings(['engagement.whatsapp_pages' => ['blog', 'app']]);
        $this->get(route('blog.index'))->assertSee('data-test="whatsapp-button"', false);
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertSee('data-test="whatsapp-button"', false);
        auth()->logout();
        $this->get('/')->assertDontSee('data-test="whatsapp-button"', false);
    }

    public function test_reviews_need_consent_before_they_reach_the_home_page(): void
    {
        $owner = $this->staff('owner');
        $review = ['author_name' => 'Fixture Student', 'quote' => ['en' => 'Fixture review text.'], 'sort_order' => 0, 'rating' => 5];

        $this->actingAsStaff($owner)->post(route('admin.testimonials.store'), [...$review, 'is_published' => 1, 'consent_confirmed' => 0])
            ->assertSessionHasErrors('is_published');

        $this->actingAsStaff($owner)->post(route('admin.testimonials.store'), [...$review, 'is_published' => 1, 'consent_confirmed' => 1])
            ->assertRedirect(route('admin.testimonials.index'));
        $this->get('/')->assertSee('data-test="testimonials"', false)->assertSee('Fixture review text.')
            ->assertDontSee('data-test="testimonial-sample-notice"', false);

        $this->settings(['engagement.testimonials' => false]);
        $this->get('/')->assertDontSee('Fixture review text.')->assertDontSee('data-test="testimonials"', false);
        $this->assertSame(1, Testimonial::query()->count());
    }

    public function test_the_team_guides_are_posted_once_by_a_staff_account(): void
    {
        $staff = $this->staff('owner', ['email' => 'staff@example.test']);

        $this->artisan('saas:seed-community-guides', ['author' => 'staff@example.test'])->assertSuccessful();
        $count = ForumThread::query()->count();
        $this->artisan('saas:seed-community-guides', ['author' => 'staff@example.test'])->assertSuccessful();

        // In the site's main language (English by default), posted once.
        $this->assertSame(count(CommunityGuides::all('en')), $count);
        $this->assertFalse(ForumThread::query()->pluck('title')->contains(fn ($title) => preg_match('/\p{Arabic}/u', $title) === 1));
        $this->assertSame($count, ForumThread::query()->count());
        $this->assertSame('team', $staff->fresh()->memberProfile->username);
        $this->artisan('saas:seed-community-guides', ['author' => User::factory()->create(['email' => 'member@example.test'])->email])->assertFailed();
    }
}
