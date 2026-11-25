<?php

namespace Tests\Feature;

use App\Billing\Entitlements;
use App\Billing\FeatureUsage;
use App\Billing\Payments\PurchaseGuard;
use App\Billing\Trials;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrialsTest extends TestCase
{
    use RefreshDatabase;

    private Plan $pro;

    private Plan $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pro = Plan::query()->where('code', 'pro')->firstOrFail();
        $this->team = Plan::query()->where('code', 'team')->firstOrFail();
        $this->pro->update(['trial_days' => 7]);
        $this->team->update(['trial_days' => 14]);
    }

    private function setting(string $key, mixed $value): void
    {
        app(SettingsService::class)->update([$key => $value], User::factory()->create());
    }

    public function test_the_free_plans_trial_lasts_as_long_as_set_and_zero_never_ends(): void
    {
        $this->setting('trials.free_days', 7);
        $short = User::factory()->create();
        $this->assertEqualsWithDelta(now()->addDays(7)->timestamp, $short->trial_ends_at->timestamp, 5);

        $this->setting('trials.free_days', 0);
        $forever = User::factory()->create();
        $this->assertNull($forever->trial_ends_at);
        $this->travel(400)->days();
        $this->assertFalse(app(FeatureUsage::class)->trialEnded($forever->fresh()));
    }

    public function test_a_member_tries_a_paid_plan_from_its_card_then_returns_to_the_free_plan(): void
    {
        $member = User::factory()->create();
        $this->get(route('pricing'))->assertSee('data-test="plan-trial"', false)->assertSee(trans_choice('public.pricing.trial', 7, ['days' => 7]));

        $this->actingAs($member)->post(route('billing.trial', $this->pro))->assertRedirect(route('billing.index'));

        $trial = Subscription::query()->where('user_id', $member->id)->sole();
        $this->assertSame([Subscription::TRIAL, $this->pro->id], [$trial->source, $trial->plan_id]);
        $this->assertEqualsWithDelta(now()->addDays(7)->timestamp, $trial->ends_at->timestamp, 5);
        $this->assertSame('pro', app(Entitlements::class)->planFor($member)->code);
        $this->actingAs($member)->get(route('billing.index'))->assertOk()->assertSee('data-test="trial-started"', false);
        // No other trial while one runs.
        $this->actingAs($member)->get(route('pricing'))->assertDontSee('data-test="plan-trial"', false);

        // The trial ends: back on the free plan, and (one per account) no second trial.
        $this->travel(8)->days();
        app(Entitlements::class)->forget($member);
        $this->assertTrue(app(Entitlements::class)->planFor($member)->is_free);
        $this->assertFalse(app(Trials::class)->canStart($member, $this->team));
        $this->actingAs($member)->post(route('billing.trial', $this->team))->assertRedirect(route('pricing'));
        $this->assertSame(1, Subscription::query()->where('user_id', $member->id)->count());
    }

    public function test_one_trial_of_each_plan_when_set_so(): void
    {
        $this->setting('trials.plan_trials', 'each_plan');
        $member = User::factory()->create();
        $trials = app(Trials::class);

        $trials->start($member, $this->pro);
        $this->travel(8)->days();

        $this->assertFalse($trials->canStart($member, $this->pro), 'the same plan only once');
        $this->assertTrue($trials->canStart($member, $this->team));
    }

    public function test_a_plan_without_trial_days_offers_none_and_paying_ends_a_trial_without_carrying_days(): void
    {
        $this->team->update(['trial_days' => 0]);
        $member = User::factory()->create();
        $this->assertFalse(app(Trials::class)->canStart($member, $this->team));

        app(Trials::class)->start($member, $this->pro);

        // Buying a plan during the trial: a new purchase, not an upgrade with the trial's days added.
        $this->assertSame(['mode' => 'new', 'current' => null, 'days_left' => 0], app(PurchaseGuard::class)->change($member, $this->pro));
    }
}
