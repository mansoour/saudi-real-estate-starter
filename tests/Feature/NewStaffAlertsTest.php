<?php

namespace Tests\Feature;

use App\Models\ChatContact;
use App\Models\Payment;
use App\Models\Post;
use App\Models\PromoCode;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Notifications\StaffAlertSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class NewStaffAlertsTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->owner = $this->staff('owner');
    }

    private function on(string ...$types): void
    {
        foreach ($types as $type) {
            app(StaffAlertSettings::class)->save($type, ['enabled' => true, 'roles' => ['owner'], 'in_app' => true, 'email' => false, 'telegram' => true], $this->owner);
        }
    }

    /** @return list<MemberNotification> what the owner was sent, of this type */
    private function sent(string $type): array
    {
        return Notification::sent($this->owner, MemberNotification::class, fn (MemberNotification $n) => $n->type === $type)->all();
    }

    public function test_new_alerts_stay_quiet_until_switched_on(): void
    {
        ChatContact::factory()->create();
        Post::query()->create(['locale' => 'en', 'slug' => 'fixture-quiet', 'title' => 'Fixture Quiet', 'body' => 'Text.', 'status' => 'published', 'published_at' => now()->subMinute()]);

        Notification::assertNothingSentTo($this->owner);
    }

    public function test_conversations_their_links_and_posts_reach_staff_with_their_details(): void
    {
        $this->on('staff_chat_started', 'staff_chat_linked', 'staff_post_published');
        $member = User::factory()->create(['name' => 'Fixture Linker']);

        $contact = ChatContact::factory()->create(['first_name' => 'Fixture Writer', 'username' => null]);
        $contact->update(['user_id' => $member->id, 'linked_at' => now()]);
        $contact->update(['last_seen_at' => now()]);
        $this->assertSame(['Fixture Writer', 'Telegram'], [$this->sent('staff_chat_started')[0]->params['name'], $this->sent('staff_chat_started')[0]->params['channel']]);
        $this->assertCount(1, $this->sent('staff_chat_linked'), 'linking once, not every later update');
        $this->assertSame('Fixture Linker', $this->sent('staff_chat_linked')[0]->params['name']);

        $draft = Post::query()->create(['locale' => 'en', 'slug' => 'fixture-article', 'title' => 'Fixture Article', 'body' => 'Text.', 'status' => 'draft']);
        $this->assertSame([], $this->sent('staff_post_published'));
        $draft->update(['status' => 'published', 'published_at' => now()->subMinute()]);
        $this->assertSame('Fixture Article', $this->sent('staff_post_published')[0]->params['post']);
    }

    public function test_a_promo_code_used_and_the_daily_report_reach_staff(): void
    {
        $this->on('staff_promo_used', 'staff_daily_report');
        $promo = PromoCode::query()->create(['code' => 'FIXTURE10', 'discount_percent' => 10, 'is_active' => true]);
        $payment = Payment::factory()->create(['promo_code_id' => $promo->id, 'customer_name' => 'Fixture Payer']);
        $payment->update(['status' => Payment::PAID, 'paid_at' => now()]);
        $this->assertSame(['FIXTURE10', 'Fixture Payer'], [$this->sent('staff_promo_used')[0]->params['code'], $this->sent('staff_promo_used')[0]->params['name']]);

        $this->travel(1)->days();
        $this->artisan('saas:staff-daily-report')->assertSuccessful();
        $report = $this->sent('staff_daily_report')[0];
        $this->assertSame([1, '29.00 SAR'], [$report->params['payments'], $report->params['amount']]);
        $this->assertSame(now(config('saas.business_timezone'))->subDay()->toDateString(), $report->params['date']);
    }
}
