<?php

namespace Tests\Feature\Admin;

use App\Billing\FeatureUsage;
use App\Billing\UsageReport;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\UsageCredit;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Notifications\NotificationPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * A member's page in admin: what they used of their plan and what is left, extra uses staff
 * give them, and a message from the team. Fictional members (test data).
 */
class MemberUsageAndMessagesTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private User $member;

    /** A feature the member's plan limits. */
    private string $feature;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = User::factory()->create(['name' => 'Fixture Member', 'locale' => 'en']);
        Subscription::query()->create(['user_id' => $this->member->id, 'plan_id' => Plan::query()->where('code', 'pro')->value('id'), 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth()]);
        $this->feature = collect(app(UsageReport::class)->rows($this->member))->first(fn (array $row) => $row['included'] && $row['limit'] !== null && $row['meter'] === 'monthly')['code'];
    }

    public function test_staff_see_what_a_member_used_and_has_left(): void
    {
        $usage = app(FeatureUsage::class);
        $usage->record($this->member, $this->feature);
        $usage->forget($this->member);
        $left = $usage->limit($this->member, $this->feature) - 1;

        $page = $this->actingAsStaff($this->staff('owner'))->get(route('admin.members.show', $this->member))->assertOk();

        $page->assertSee('data-test="usage-'.$this->feature.'"', false);
        $this->assertMatchesRegularExpression('/data-test="usage-left">\s*'.$left.'\s*</', $page->getContent());
        $this->assertSame(1, substr_count($page->getContent(), 'data-test="usage-entry"'), 'the one use, in the log');
    }

    public function test_billing_staff_give_extra_uses_and_the_member_is_told(): void
    {
        Notification::fake();
        $usage = app(FeatureUsage::class);
        $before = $usage->limit($this->member, $this->feature);
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->post(route('admin.members.extra-uses', $this->member), ['feature_code' => $this->feature, 'amount' => 7, 'note' => 'Fixture thank-you'])
            ->assertSessionHas('status', 'uses-given');

        $credit = UsageCredit::query()->sole();
        $this->assertSame([7, $owner->id, null], [$credit->amount, $credit->granted_by, $credit->payment_id]);
        $this->assertTrue($credit->expires_at->isSameDay(now()->addMonth()), 'as long as the paid plan');
        $usage->forget($this->member);
        $this->assertSame($before + 7, $usage->limit($this->member, $this->feature));
        Notification::assertSentTo($this->member, MemberNotification::class, fn (MemberNotification $n) => $n->type === 'uses_gifted' && $n->params['amount'] === 7 && $n->params['note'] === 'Fixture thank-you');
    }

    public function test_extra_uses_need_billing_rights_and_a_feature_in_the_plan(): void
    {
        $this->actingAsStaff($this->staff('translator'))->post(route('admin.members.extra-uses', $this->member), ['feature_code' => $this->feature, 'amount' => 5])
            ->assertForbidden();

        $notLimited = collect(app(UsageReport::class)->rows($this->member))->first(fn (array $row) => ! $row['included']);
        if ($notLimited) {
            $this->actingAsStaff($this->staff('owner'))->post(route('admin.members.extra-uses', $this->member), ['feature_code' => $notLimited['code'], 'amount' => 5])
                ->assertSessionHasErrors('feature_code');
        }
        $this->assertSame(0, UsageCredit::query()->count());
    }

    public function test_staff_send_a_member_a_message_with_or_without_email(): void
    {
        Notification::fake();
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->post(route('admin.members.message', $this->member), ['subject' => 'Fixture subject', 'message' => 'Fixture message body', 'send_email' => '0'])
            ->assertSessionHas('status', 'message-sent');

        Notification::assertSentTo($this->member, MemberNotification::class, function (MemberNotification $n) {
            $channels = $n->via($this->member);

            return $n->type === 'team_message' && in_array('database', $channels, true) && ! in_array('mail', $channels, true)
                && app(NotificationPresenter::class)->text($n->type, $n->params) === ['title' => 'Fixture subject', 'body' => 'Fixture message body'];
        });

        // A member who switched emails off still gets it by email when staff choose to send one.
        $this->member->update(['notification_preferences' => ['team_message' => ['in_app' => false, 'email' => false]]]);
        $this->actingAsStaff($owner)->post(route('admin.members.message', $this->member), ['subject' => 'Fixture second', 'message' => 'Fixture body', 'send_email' => '1']);
        Notification::assertSentTo($this->member, MemberNotification::class, fn (MemberNotification $n) => $n->params['subject'] === 'Fixture second' && in_array('mail', $n->via($this->member), true) && in_array('database', $n->via($this->member), true));

        $this->actingAsStaff($this->staff('translator'))->post(route('admin.members.message', $this->member), ['subject' => 'x', 'message' => 'y'])->assertForbidden();
    }
}
