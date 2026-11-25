<?php

namespace Tests\Feature;

use App\Models\CampaignLink;
use App\Models\CheckoutAttempt;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class CampaignLinksTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    /** A visit with these tags, by a new visitor (who may become this member); its uuid. */
    private function visit(string $source, string $medium, string $campaign, ?User $member = null): string
    {
        $visitor = DB::table('analytics_visitors')->insertGetId(['uuid' => (string) Str::uuid(), 'user_id' => $member?->id, 'sessions' => 1, 'first_seen_at' => now()->subHour(), 'last_seen_at' => now()]);
        $uuid = (string) Str::uuid();
        DB::table('analytics_sessions')->insert([
            'uuid' => $uuid, 'visitor_id' => $visitor, 'user_id' => $member?->id, 'day' => now()->toDateString(), 'started_at' => now()->subHour(), 'last_seen_at' => now(),
            'source' => 'campaign', 'device' => 'mobile', 'utm_source' => $source, 'utm_medium' => $medium, 'utm_campaign' => $campaign,
        ]);

        return $uuid;
    }

    public function test_the_short_link_opens_its_page_with_its_tags_and_counts_people_not_robots(): void
    {
        $tiktok = CampaignLink::factory()->create(['slug' => 'tiktok', 'source' => 'tiktok', 'medium' => 'social', 'campaign' => 'profile', 'destination' => '/']);

        $this->get('/go/tiktok')->assertRedirect(url('/').'?utm_source=tiktok&utm_medium=social&utm_campaign=profile');
        $this->withHeaders(['User-Agent' => 'Googlebot/2.1'])->get('/go/tiktok')->assertRedirect();
        $this->assertSame(1, $tiktok->fresh()->clicks);

        $tiktok->update(['is_active' => false]);
        $this->get('/go/tiktok')->assertRedirect(route('home'));
        $this->get('/go/nothing-here')->assertRedirect(route('home'));
    }

    public function test_staff_make_change_and_delete_links_with_tags_kept_in_lower_case(): void
    {
        $owner = $this->staff('owner');
        $form = ['name' => 'Fixture launch video', 'slug' => 'Launch-Video', 'source' => 'TikTok', 'medium' => 'video', 'campaign' => 'nov_launch', 'destination' => '/app/start', 'is_active' => '1'];

        $this->actingAsStaff($owner)->post(route('admin.campaign-links.store'), $form)->assertRedirect(route('admin.campaign-links.index'));
        $link = CampaignLink::query()->where('slug', 'launch-video')->sole();
        $this->assertSame(['tiktok', url('/app/start').'?utm_source=tiktok&utm_medium=video&utm_campaign=nov_launch'], [$link->source, $link->trackedUrl()]);

        $this->actingAsStaff($owner)->post(route('admin.campaign-links.store'), [...$form, 'destination' => 'https://elsewhere.test'])->assertSessionHasErrors(['slug', 'destination']);
        $this->actingAsStaff($owner)->put(route('admin.campaign-links.update', $link), [...$form, 'slug' => 'launch-video', 'campaign' => 'dec_launch'])->assertSessionHasNoErrors();
        $this->assertSame('dec_launch', $link->fresh()->campaign);
        $this->actingAsStaff($owner)->delete(route('admin.campaign-links.destroy', $link))->assertSessionHasNoErrors();
        $this->assertNull($link->fresh());
        $this->actingAs(User::factory()->create())->get(route('admin.campaign-links.index'))->assertForbidden();
    }

    public function test_each_link_shows_the_visits_sign_ups_checkouts_and_payments_it_brought(): void
    {
        $link = CampaignLink::factory()->create(['name' => 'Fixture Reel']);
        $member = User::factory()->create(['created_at' => now()]);
        $this->visit('tiktok', 'video', 'fixture_campaign');
        $visit = $this->visit('TikTok', 'video', 'fixture_campaign', $member);
        $this->visit('instagram', 'story', 'typed_by_hand');
        $payment = Payment::factory()->paid()->create(['user_id' => $member->id, 'amount' => 39]);
        CheckoutAttempt::factory()->create(['user_id' => $member->id, 'visit_uuid' => $visit, 'payment_id' => $payment->id, 'stage' => 'paid', 'completed_at' => now()]);

        $page = $this->actingAsStaff($this->staff('owner'))->get(route('admin.campaign-links.index'))->assertOk()->assertSee('Fixture Reel');
        $stats = $page->viewData('stats')[$link->id];
        $this->assertSame([2, 2, 1, 1, 1, 39.0], [$stats['visits'], $stats['visitors'], $stats['signups'], $stats['checkouts'], $stats['paid'], $stats['revenue']]);
        $this->assertArrayHasKey('instagram|story|typed_by_hand', $page->viewData('others'));
        $this->assertSame(2, $page->viewData('sources')['tiktok']['visits']);
    }
}
