<?php

namespace Tests\Feature\Admin;

use App\Billing\FeatureUsage;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Notifications\NotificationPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * A member's page in admin: what they used and what is left, and a message from the team. Fictional members (test data).
 */
class MemberUsageAndMessagesTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private User $member;

    /** A monthly feature with a limit. */
    private string $feature;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = User::factory()->create(['name' => 'Fixture Member', 'locale' => 'en']);
        $this->feature = 'ai_basic';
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
