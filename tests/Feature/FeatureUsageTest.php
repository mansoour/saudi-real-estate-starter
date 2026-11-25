<?php

namespace Tests\Feature;

use App\Billing\FeatureUsage;
use App\Exceptions\ApiException;
use App\Models\Feature;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeatureUsageTest extends TestCase
{
    use RefreshDatabase;

    private function usage(): FeatureUsage
    {
        return app(FeatureUsage::class);
    }

    private function refusal(callable $use): ?string
    {
        try {
            $use();
        } catch (ApiException $e) {
            return $e->errorCode;
        }

        return null;
    }

    public function test_a_counted_limit_follows_what_the_member_keeps_now(): void
    {
        $member = User::factory()->create();
        Plan::default()->features()->updateExistingPivot(Feature::query()->where('code', 'tasks')->value('id'), ['allowance' => 2]);

        Task::factory()->count(2)->for($member)->create();
        $this->assertSame(2, $this->usage()->used($member, 'tasks'));
        $this->assertFalse($this->usage()->canUse($member, 'tasks'));

        Task::query()->where('user_id', $member->id)->first()->delete();
        $this->usage()->forget($member);
        $this->assertSame(1, $this->usage()->remaining($member, 'tasks'));
    }

    public function test_a_feature_outside_the_plan_is_refused_and_a_switched_off_one_too(): void
    {
        $member = User::factory()->create();

        $this->assertSame('feature_unavailable', $this->refusal(fn () => $this->usage()->record($member, 'ai_writing')), 'not in the free plan');

        Feature::query()->where('code', 'ai_basic')->update(['is_enabled' => false]);
        $this->assertSame('feature_unavailable', $this->refusal(fn () => app(FeatureUsage::class)->record(User::factory()->create(), 'ai_basic')));
    }

    public function test_monthly_allowances_follow_the_plan_month_not_the_calendar(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-18 10:00', config('saas.business_timezone')));
        $member = User::factory()->create();
        $pro = Plan::query()->where('code', 'pro')->sole();
        $pro->features()->syncWithoutDetaching([Feature::query()->where('code', 'ai_basic')->value('id') => ['allowance' => 2]]);
        Subscription::query()->create(['user_id' => $member->id, 'plan_id' => $pro->id, 'status' => Subscription::ACTIVE, 'source' => 'manual', 'starts_at' => now()]);

        $this->usage()->record($member, 'ai_basic');
        $this->usage()->record($member, 'ai_basic');
        $this->assertSame('plan_limit_reached', $this->refusal(fn () => $this->usage()->record($member, 'ai_basic')));

        // The 1st of the month is not a new plan month…
        $this->travelTo(CarbonImmutable::parse('2026-11-01 12:00', config('saas.business_timezone')));
        $this->usage()->forget($member);
        $this->assertSame(0, $this->usage()->remaining($member, 'ai_basic'));

        // …the 18th is.
        $this->travelTo(CarbonImmutable::parse('2026-11-18 11:00', config('saas.business_timezone')));
        $this->usage()->forget($member);
        $this->assertSame(2, $this->usage()->remaining($member, 'ai_basic'));
        $this->assertSame('2026-12-18', $this->usage()->cycle($member)['end']->format('Y-m-d'));
    }

    public function test_a_plan_from_the_31st_starts_again_at_the_end_of_shorter_months(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-31 09:00', config('saas.business_timezone')));
        $member = User::factory()->create();

        $this->travelTo(CarbonImmutable::parse('2027-03-05 09:00', config('saas.business_timezone')));
        $cycle = $this->usage()->cycle($member);

        $this->assertSame(['2027-02-28', '2027-03-31'], [$cycle['start']->format('Y-m-d'), $cycle['end']->format('Y-m-d')]);
    }

    public function test_monthly_ai_allowances_start_again_each_month(): void
    {
        $this->travelTo(now()->startOfMonth()->addDays(3));
        $member = User::factory()->create();

        foreach (range(1, 5) as $ignored) {
            $this->usage()->record($member, 'ai_basic');
        }
        $this->assertSame('plan_limit_reached', $this->refusal(fn () => $this->usage()->record($member, 'ai_basic')));

        $this->travelTo(now()->addMonth());
        $this->usage()->forget($member);
        $this->assertSame(5, $this->usage()->remaining($member, 'ai_basic'));
        $this->assertSame(['used' => 0, 'limit' => 5], $this->usage()->summary($member)['ai_basic']);
    }
}
