<?php

namespace Tests\Feature;

use App\Models\ChatContact;
use App\Models\TelegramBot;
use App\Models\User;
use App\Notifications\NotificationCatalog;
use App\Notifications\StaffAlerts;
use App\Notifications\StaffAlertSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class StaffAlertsOnTelegramTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 5]])]);
    }

    /** @return list<string> the bot tokens Telegram messages were sent with */
    private function sentWith(): array
    {
        return collect(Http::recorded())->map(fn (array $pair) => $pair[0])->filter(fn (Request $request) => str_ends_with($request->url(), '/sendMessage'))
            ->map(fn (Request $request) => (string) str($request->url())->after('/bot')->before('/sendMessage'))->values()->all();
    }

    public function test_staff_alerts_come_on_telegram_from_the_bot_chosen_for_them(): void
    {
        $owner = $this->staff('owner');
        $members = TelegramBot::factory()->create(['serves_members' => true, 'username' => 'fixture_members_bot']);
        $staffBot = TelegramBot::factory()->create(['serves_members' => false, 'username' => 'fixture_staff_bot']);
        ChatContact::factory()->create(['telegram_bot_id' => $members->id, 'user_id' => $owner->id, 'linked_at' => now()]);

        $this->actingAsStaff($owner)->put(route('admin.staff-alerts.update'), [
            'telegram_bot' => $staffBot->id,
            'alerts' => ['staff_new_review' => ['enabled' => '1', 'roles' => ['owner'], 'in_app' => '1', 'email' => '0', 'telegram' => '1']],
        ])->assertRedirect(route('admin.staff-alerts.index'));
        $this->assertTrue(app(StaffAlertSettings::class)->for('staff_new_review')['telegram']);
        $this->assertSame($staffBot->id, TelegramBot::forStaff()->id);

        // Linked to the members bot only: nothing on Telegram until linked to the staff bot.
        $this->actingAsStaff($owner)->get(route('admin.staff-alerts.index'))->assertOk()->assertSee('data-test="staff-alerts-link"', false)->assertSee('@fixture_staff_bot');
        // Alerts come from what members do, with no staff member signed in.
        auth()->logout();
        StaffAlerts::send('staff_new_review', ['name' => 'Fixture', 'rating' => 5], route('admin.testimonials.index'));
        $this->assertSame([], $this->sentWith());

        ChatContact::factory()->create(['telegram_bot_id' => $staffBot->id, 'user_id' => $owner->id, 'linked_at' => now()]);
        $this->assertTrue(NotificationCatalog::onTelegram($owner, 'staff_new_review'));
        StaffAlerts::send('staff_new_review', ['name' => 'Fixture', 'rating' => 5], route('admin.testimonials.index'));
        $this->assertSame([$staffBot->token], $this->sentWith());

        // Members' own notifications still come from the members bot.
        $this->assertSame($members->id, NotificationCatalog::telegramBot('payment_received')->id);
        $this->actingAsStaff($owner)->get(route('admin.staff-alerts.index'))->assertSee('data-test="staff-alerts-linked"', false);
        $this->actingAsStaff($owner)->get(route('admin.staff-alerts.telegram'))->assertRedirectContains('https://t.me/fixture_staff_bot?start=link_');
    }

    public function test_the_daily_report_reaches_telegram(): void
    {
        $owner = $this->staff('owner');
        $bot = TelegramBot::factory()->create(['serves_members' => true, 'username' => 'fixture_members_bot']);
        ChatContact::factory()->create(['telegram_bot_id' => $bot->id, 'user_id' => $owner->id, 'linked_at' => now()]);
        app(StaffAlertSettings::class)->save('staff_daily_report', ['enabled' => true, 'roles' => ['owner'], 'in_app' => true, 'email' => false, 'telegram' => true], $owner);

        $this->artisan('saas:staff-daily-report')->assertSuccessful();

        $sent = collect(Http::recorded())->map(fn (array $pair) => $pair[0])->filter(fn (Request $request) => str_ends_with($request->url(), '/sendMessage'))->values();
        $this->assertCount(1, $sent);
        $this->artisan('saas:telegram-check', ['email' => $owner->email])->expectsOutputToContain('✓ So it goes to Telegram')->assertSuccessful();
        $this->artisan('saas:telegram-check', ['email' => User::factory()->create()->email])->expectsOutputToContain('✗ One of their roles receives it')->assertSuccessful();
        $this->assertStringContainsString('التقرير اليومي: '.now(config('saas.business_timezone'))->subDay()->toDateString(), $sent[0]['text']);
    }

    public function test_the_account_shows_the_telegram_link_not_a_whatsapp_one(): void
    {
        TelegramBot::factory()->create(['serves_members' => true, 'username' => 'fixture_members_bot']);
        $member = User::factory()->create();
        ChatContact::factory()->whatsapp()->create(['user_id' => $member->id, 'linked_at' => now(), 'first_name' => 'Fixture WhatsApp Name']);

        $this->actingAs($member)->get(route('notifications.settings'))->assertOk()
            ->assertDontSee(__('notifications.telegram.linked_as', ['name' => 'Fixture WhatsApp Name']))
            ->assertSee('data-test="telegram-connect"', false);
    }
}
