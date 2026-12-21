<?php

namespace Tests\Feature\Admin;

use App\Models\AnalyticsJourney;
use App\Models\AnalyticsPageView;
use App\Models\AnalyticsSession;
use App\Models\AnalyticsVisitor;
use App\Models\User;
use App\Services\Analytics\VisitTracker;
use App\Support\Countries;
use App\Support\PageTitles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class VisitsTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';

    /** Opens a page as the same browser: its session and visitor cookies are sent back. */
    private function open(string $uri, array $headers = []): TestResponse
    {
        $response = $this->withHeaders($headers)->get($uri);
        $this->withCookie(config('session.cookie'), session()->getId());
        if ($visitor = AnalyticsVisitor::query()->latest('id')->value('uuid')) {
            $this->withCookie(VisitTracker::COOKIE, $visitor);
        }

        return $response;
    }

    public function test_pages_ai_assistants_read_are_counted_by_assistant_and_why_and_shown(): void
    {
        $this->withHeader('User-Agent', 'Mozilla/5.0 AppleWebKit/537.36; compatible; ChatGPT-User/1.0; +https://openai.com/bot')->get('/about')->assertOk();
        $this->withHeader('User-Agent', 'Mozilla/5.0 AppleWebKit/537.36; compatible; ChatGPT-User/1.0; +https://openai.com/bot')->get('/about')->assertOk();
        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; PerplexityBot/1.0)')->get('/about')->assertOk();
        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; ClaudeBot/1.0)')->get('/about')->assertOk();

        $this->assertSame(0, AnalyticsSession::query()->count(), 'readers are not visits');
        $this->assertDatabaseHas('ai_page_reads', ['assistant' => 'chatgpt', 'kind' => 'person', 'path' => '/about', 'hits' => 2]);
        $this->assertDatabaseHas('ai_page_reads', ['assistant' => 'perplexity', 'kind' => 'search', 'path' => '/about', 'hits' => 1]);

        $this->actingAsStaff($this->staff('owner'))->get(route('admin.visits.index'))->assertOk()
            ->assertSee('data-test="ai-reads"', false)
            ->assertSeeInOrder([__('admin.visits.ai_reads.assistants.chatgpt'), '2'])
            ->assertSee(__('public.about.title', ['brand' => 'Teezaar']));
    }

    public function test_only_a_web_address_is_kept_as_where_a_visit_came_from(): void
    {
        $this->open('/', ['Referer' => 'javascript://fixture.example/%0Aalert(1)']);

        $visit = AnalyticsSession::query()->sole();
        $this->assertSame('fixture.example', $visit->referrer_host);
        $this->assertNull($visit->referrer, 'never kept, so never a link staff click');
    }

    public function test_links_tagged_by_ai_assistants_and_social_apps_are_not_campaigns(): void
    {
        // Each a new visit: half an hour apart.
        $this->open('/?utm_source=chatgpt.com');
        $this->travel(31)->minutes();
        $this->open('/about?utm_source=ig&utm_medium=social', ['Referer' => 'https://l.instagram.com/']);
        $this->travel(31)->minutes();
        $this->open('/about', ['Referer' => 'https://www.perplexity.ai/search']);

        $this->assertSame(['ai', 'social', 'ai'], AnalyticsSession::query()->orderBy('id')->pluck('source')->all());
        // Which assistant, from its tag when no site was given.
        $this->actingAsStaff($this->staff('owner'))->get(route('admin.visits.index'))
            ->assertSeeInOrder(['data-test="visit-utm-source"', 'chatgpt.com'], false);
    }

    public function test_a_visit_records_where_it_came_from_its_country_device_pages_and_length(): void
    {
        $this->freezeTime();
        $this->open('/about?utm_source=fixture-newsletter&utm_campaign=fixture-launch', ['CF-IPCountry' => 'KW', 'User-Agent' => self::PHONE, 'Referer' => 'https://www.google.com/search', 'Accept-Language' => 'ar-SA,ar;q=0.9'])->assertOk()
            ->assertCookie(VisitTracker::COOKIE);
        $visit = AnalyticsSession::query()->sole();
        $this->assertSame(['campaign', 'google.com', 'fixture-launch', 'KW', 'mobile', 'Safari', 'iOS', 'ar', false],
            [$visit->source, $visit->referrer_host, $visit->utm_campaign, $visit->country, $visit->device, $visit->browser, $visit->os, $visit->browser_language, $visit->returning]);

        // A second page, a page opened in the app (heartbeat with a new path), then the same page still open.
        $this->travel(40)->seconds();
        $this->open('/about', ['User-Agent' => self::PHONE])->assertOk();
        $this->travel(20)->seconds();
        $this->post(route('live.ping'), ['path' => '/app/favorites'], ['User-Agent' => self::PHONE])->assertNoContent();
        $this->travel(45)->seconds();
        $this->post(route('live.ping'), ['path' => '/app/favorites'], ['User-Agent' => self::PHONE])->assertNoContent();

        $visit->refresh();
        $this->assertSame(3, $visit->page_views);
        $this->assertSame(105, $visit->duration);
        $this->assertSame(['/about', '/app/favorites'], [$visit->landing_path, $visit->exit_path]);
        $this->assertSame([40, 20, 45], AnalyticsPageView::query()->orderBy('id')->pluck('seconds')->all());
        $this->assertSame(1, AnalyticsSession::query()->count(), 'one visit');

        // Back after more than 30 minutes: a new visit by a returning visitor.
        $this->travel(2)->hours();
        $this->open('/', ['User-Agent' => self::PHONE]);
        $this->assertTrue(AnalyticsSession::query()->latest('id')->first()->returning);
        $this->assertSame(1, AnalyticsVisitor::query()->count());
    }

    public function test_bots_and_the_administration_are_not_counted(): void
    {
        $this->get('/about', ['User-Agent' => 'Googlebot/2.1 (+http://www.google.com/bot.html)'])->assertOk();
        $this->actingAsStaff($this->staff())->get(route('admin.visits.index'))->assertOk();

        $this->assertSame(0, AnalyticsSession::query()->count());
    }

    public function test_the_start_journey_records_each_step_its_answers_and_the_account_it_led_to(): void
    {
        $this->open('/app/start', ['CF-IPCountry' => 'SA']);
        $this->post(route('live.journey'), ['step' => 'welcome'])->assertNoContent();
        $this->travel(30)->seconds();
        $this->post(route('live.journey'), ['step' => 'goal', 'answers' => ['goal' => 'organize']])->assertNoContent();
        $this->travel(50)->seconds();
        $this->post(route('live.journey'), ['step' => 'role', 'answers' => ['goal' => 'organize', 'role' => 'manager']])->assertNoContent();
        $this->post(route('live.journey'), ['step' => 'nowhere'])->assertSessionHasErrors('step');

        $journey = AnalyticsJourney::query()->sole();
        $this->assertSame(['welcome', 'goal', 'role'], array_column($journey->steps, 'step'));
        $this->assertSame([30, 50, 0], array_column($journey->steps, 'seconds'));
        $this->assertSame(['goal' => 'organize', 'role' => 'manager'], $journey->answers);
        $this->assertSame('SA', $journey->country);
        $this->assertNull($journey->completed_at);

        $this->post(route('live.journey'), ['step' => 'plan', 'answers' => ['goal' => 'organize']]);
        $this->assertNotNull($journey->fresh()->completed_at);

        // The visitor signs up: the journey is theirs. Opening the plan again starts nothing new.
        $member = User::factory()->create();
        $this->actingAs($member);
        $this->open('/about');
        $this->assertSame($member->id, $journey->fresh()->user_id);
        $this->post(route('live.journey'), ['step' => 'plan']);
        $this->assertSame(1, AnalyticsJourney::query()->count());
    }

    public function test_the_funnel_counts_only_accounts_made_through_the_journey_each_once(): void
    {
        $this->open('/app/start');
        $this->post(route('live.journey'), ['step' => 'welcome'])->assertNoContent();
        $journey = AnalyticsJourney::query()->sole();
        $existing = User::factory()->create(['created_at' => now()->subDays(10)]);
        $new = User::factory()->create(['created_at' => now()->addMinutes(5)]);

        // A member who already had an account goes through it again; a new one signs up after two goes.
        $journey->update(['user_id' => $existing->id]);
        $journey->replicate()->fill(['user_id' => $new->id])->save();
        $journey->replicate()->fill(['user_id' => $new->id])->save();

        // Each person once: three openings by two people, one of whom opened it twice.
        $this->actingAsStaff($this->staff('owner'))->get(route('admin.visits.index'))->assertOk()
            ->assertViewHas('journeyStats', fn (array $stats) => [$stats['started'], $stats['openings'], $stats['repeated'], $stats['accounts']] === [2, 3, 1, 1])
            ->assertViewHas('journeys', fn ($people) => $people->total() === 2)
            ->assertSeeInOrder(['data-test="journey-times"', trans_choice('admin.visits.opened_times', 2, ['count' => 2])], false)
            ->assertSee('data-test="journey-earlier"', false)
            // Each earlier opening opens to its own steps and answers.
            ->assertSeeInOrder(['data-test="journey-earlier-opening"', __('admin.visits.steps_taken'), __('admin.visits.answers_given')], false);
    }

    public function test_the_journey_list_shows_twenty_people_a_page_with_the_rest_on_the_next(): void
    {
        foreach (range(1, 21) as $n) {
            $visitor = AnalyticsVisitor::query()->create(['uuid' => (string) Str::uuid(), 'first_seen_at' => now(), 'last_seen_at' => now()]);
            AnalyticsJourney::query()->create([
                'visitor_id' => $visitor->id, 'started_at' => now()->subMinutes($n), 'last_seen_at' => now()->subMinutes($n),
                'last_step' => 'welcome', 'steps' => [['step' => 'welcome', 'seconds' => 0]],
            ]);
        }
        $staff = $this->staff('owner');

        $first = $this->actingAsStaff($staff)->get(route('admin.visits.index'))->assertOk()->getContent();
        $this->assertSame(20, substr_count($first, 'data-test="journey"'));
        $this->assertStringContainsString('journeys_page=2', $first);
        $second = $this->actingAsStaff($staff)->get(route('admin.visits.index', ['journeys_page' => 2]))->getContent();
        $this->assertSame(1, substr_count($second, 'data-test="journey"'));
    }

    public function test_staff_see_visits_by_period_and_filters_the_journey_funnel_and_who_is_online(): void
    {
        $this->open('/about', ['CF-IPCountry' => 'KW', 'Referer' => 'https://t.co/fixture']);
        $this->post(route('live.journey'), ['step' => 'welcome']);
        $this->post(route('live.journey'), ['step' => 'team', 'answers' => ['team_size' => 'small']]);
        AnalyticsSession::query()->create([
            'uuid' => 'fixture-old-visit-0000000000000000000', 'visitor_id' => AnalyticsVisitor::query()->value('id'), 'day' => now()->subDays(60)->toDateString(),
            'started_at' => now()->subDays(60), 'last_seen_at' => now()->subDays(60), 'source' => 'direct', 'country' => 'BH', 'device' => 'desktop',
        ]);
        $staff = $this->staff('owner');

        $this->actingAsStaff($staff)->get(route('admin.visits.index'))->assertOk()
            ->assertSee('data-test="visits-totals"', false)
            ->assertSee(Countries::name('KW'))
            ->assertSee(__('admin.visits.sources.social'))
            // The 30 days by default: not the visit two months ago.
            ->assertViewHas('overview', fn (array $overview) => $overview['totals']['visits'] === 1 && $overview['breakdowns']['country'][0]['value'] === 'KW')
            // The journey: its funnel and where this visitor stopped, with their answers.
            ->assertSee('data-test="journey-funnel"', false)
            ->assertSee(__('app.onboarding.choices.team_size.small'));

        // All time includes the older visit; a country narrows it.
        $this->actingAsStaff($staff)->get(route('admin.visits.index', ['period' => 'all']))
            ->assertViewHas('overview', fn (array $overview) => $overview['totals']['visits'] === 2);
        $this->actingAsStaff($staff)->get(route('admin.visits.index', ['period' => 'all', 'country' => 'BH']))
            ->assertViewHas('overview', fn (array $overview) => $overview['totals']['visits'] === 1);
        $this->actingAsStaff($staff)->get(route('admin.visits.index', ['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-01-01']))->assertSessionHasErrors('to');

        // The old address opens the live tab; its list still refreshes.
        $this->actingAsStaff($staff)->get(route('admin.live.index'))->assertRedirect(route('admin.visits.index').'#visits-live');
        $this->actingAsStaff($staff)->get(route('admin.live.index', ['fragment' => 1]))->assertOk()->assertSee('data-live-list', false);
    }

    public function test_each_list_has_a_full_view_for_the_same_period_and_filters(): void
    {
        $visitor = AnalyticsVisitor::query()->create(['uuid' => (string) Str::uuid(), 'first_seen_at' => now(), 'last_seen_at' => now()]);
        foreach (range(1, 12) as $n) {
            $visit = AnalyticsSession::query()->create([
                'uuid' => (string) Str::uuid(), 'visitor_id' => $visitor->id, 'day' => now()->toDateString(), 'started_at' => now(), 'last_seen_at' => now(),
                'source' => 'referral', 'referrer_host' => "fixture-{$n}.example", 'referrer' => "https://fixture-{$n}.example/thread-{$n}", 'country' => $n === 12 ? 'BH' : 'KW', 'device' => 'mobile',
            ]);
            AnalyticsPageView::query()->create(['session_id' => $visit->id, 'path' => "/fixture-page-{$n}", 'viewed_at' => now(), 'seconds' => 30]);
        }
        $staff = $this->staff('owner');

        $this->actingAsStaff($staff)->get(route('admin.visits.index'))
            ->assertSee('data-test="view-all-referrer"', false)
            ->assertSee('data-test="view-all-pages"', false)
            ->assertDontSee('data-test="view-all-country"', false);

        // Each referring site opens the page that linked here.
        $this->actingAsStaff($staff)->get(route('admin.visits.breakdown', 'referrer'))->assertOk()
            ->assertSee('href="https://fixture-12.example/thread-12"', false);
        $this->assertSame(12, substr_count($this->actingAsStaff($staff)->get(route('admin.visits.breakdown', 'pages'))->getContent(), 'data-test="breakdown-row"'));
        // The same filters as the overview.
        $this->actingAsStaff($staff)->get(route('admin.visits.breakdown', ['referrer', 'country' => 'BH']))
            ->assertSee('fixture-12.example')->assertDontSee('fixture-1.example/');
        // A source opens the visits from it only.
        $this->actingAsStaff($staff)->get(route('admin.visits.index'))
            ->assertSee(route('admin.visits.index', ['period' => '30d', 'source' => 'referral']).'#visits-overview');
        $this->actingAsStaff($staff)->get(route('admin.visits.breakdown', 'nothing'))->assertNotFound();
    }

    public function test_pages_show_by_their_title_and_open_the_page_and_the_journey_tab_comes_last(): void
    {
        $this->open('/about');
        $this->open('/about');

        $html = $this->actingAsStaff($this->staff('owner'))->get(route('admin.visits.index'))->assertOk()
            ->assertSee(__('public.about.title', ['brand' => 'Teezaar']))
            ->assertSee('href="'.url('/about').'"', false)
            ->assertSee(app(PageTitles::class)->for('/about'))
            ->getContent();

        $this->assertGreaterThan(0, substr_count($html, 'data-test="page-link"'));
        $this->assertGreaterThan(strpos($html, 'visits-tab-live'), strpos($html, 'visits-tab-journeys'), 'the journey tab after the live tab');
        // A path the site does not know is shown as itself.
        $this->assertSame('/fixture-unknown', app(PageTitles::class)->for('/fixture-unknown'));
        // Sign-in, sign-up and the comparison by their titles, never a translation key.
        $this->assertSame(__('auth.login.title'), app(PageTitles::class)->for('/login'));
        $this->assertSame(__('auth.register.title'), app(PageTitles::class)->for('/register'));
        // Every app page by the name in the app's menu.
        $this->assertSame(__('app.tabs.home'), app(PageTitles::class)->for('/app'));
        $this->assertSame(__('app.tabs.favorites'), app(PageTitles::class)->for('/app/favorites'));
        $this->assertSame(__('app.tabs.requests'), app(PageTitles::class)->for('/app/requests'));
        $this->assertStringNotContainsString('ui.nav.', app(PageTitles::class)->for('/login'));
    }

    public function test_a_heartbeat_between_a_save_and_its_page_passes_the_saved_message_on_without_repeating_it(): void
    {
        $staff = $this->staff('owner');
        $saved = __('admin.cover_studio.statuses.cover-settings-saved');

        $this->actingAsStaff($staff)->put(route('admin.blog.cover-studio.settings'), ['size' => 'blog', 'format' => 'webp', 'keep_hours' => 24])->assertSessionHas('status');
        $this->post(route('live.ping'), ['path' => '/admin/blog/cover-studio'])->assertNoContent();
        $this->get(route('live.activity'))->assertOk();
        $this->actingAsStaff($staff)->get(route('admin.blog.cover-studio.index'))->assertSee($saved);

        $this->post(route('live.ping'), ['path' => '/admin/blog/cover-studio'])->assertNoContent();
        $this->actingAsStaff($staff)->get(route('admin.blog.cover-studio.index'))->assertDontSee($saved);
    }
}
