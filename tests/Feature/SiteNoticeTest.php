<?php

namespace Tests\Feature;

use App\Models\SiteNotice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class SiteNoticeTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_staff_schedule_a_notice_that_shows_on_every_kind_of_page_between_its_dates(): void
    {
        $this->travelTo(Carbon::parse('2026-10-11 09:00', config('saas.business_timezone')));
        $owner = $this->staff();

        // Business-timezone time in the form (UTC by default): from 10:00 to 12:00 on 11 October.
        $this->actingAsStaff($owner)->post(route('admin.site-notices.store'), [
            'message' => ['en' => 'Fixture maintenance tonight', 'ar' => 'صيانة تجريبية الليلة'],
            'link_url' => 'https://example.test/status', 'link_label' => ['en' => 'Status page'],
            'tone' => 'warning', 'position' => 'below',
            'starts_at' => '2026-10-11T10:00', 'ends_at' => '2026-10-11T12:00',
            'is_active' => '1', 'dismissible' => '1',
        ])->assertRedirect(route('admin.site-notices.index'));

        $notice = SiteNotice::query()->sole();
        $this->assertSame('2026-10-11 10:00:00', $notice->starts_at->utc()->toDateTimeString());
        $this->actingAsStaff($owner)->get(route('admin.site-notices.index'))->assertSee(__('admin.site_notices.statuses.scheduled'));

        auth()->logout();
        $this->get('/')->assertDontSee('Fixture maintenance tonight');

        $this->travelTo(Carbon::parse('2026-10-11 10:30', config('saas.business_timezone')));
        foreach (['/', '/login', '/app'] as $page) {
            $this->get($page)->assertOk()->assertSee('Fixture maintenance tonight')->assertSee('Status page')->assertSee('data-notice-dismiss', false);
        }
        $this->actingAs(User::factory()->create())->get(route('profile.edit'))->assertSee('Fixture maintenance tonight');
        auth()->logout();
        $this->withSession(['locale' => 'ar'])->get('/')->assertSee('صيانة تجريبية الليلة');

        $this->travelTo(Carbon::parse('2026-10-11 12:30', config('saas.business_timezone')));
        $this->get('/')->assertDontSee('Fixture maintenance tonight');
    }

    public function test_switched_off_notices_hide_and_only_permitted_staff_manage_them(): void
    {
        SiteNotice::query()->create(['message' => ['en' => 'Fixture launch offer'], 'tone' => 'success', 'position' => 'above', 'is_active' => false]);

        $this->get('/')->assertDontSee('Fixture launch offer');
        SiteNotice::query()->sole()->update(['is_active' => true]);
        $this->get('/')->assertSee('Fixture launch offer');

        $this->actingAsStaff($this->staff('translator'))->get(route('admin.site-notices.index'))->assertForbidden();
    }
}
