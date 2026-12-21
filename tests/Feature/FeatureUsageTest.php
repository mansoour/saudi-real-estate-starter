<?php

namespace Tests\Feature;

use App\Billing\FeatureUsage;
use App\Exceptions\ApiException;
use App\Models\Feature;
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

    private function allow(string $code, ?int $allowance): void
    {
        Feature::query()->where('code', $code)->update(['allowance' => $allowance]);
        $this->usage()->forget(new User);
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
        $this->allow('tasks', 2);

        Task::factory()->count(2)->for($member)->create();
        $this->assertSame(2, $this->usage()->used($member, 'tasks'));
        $this->assertFalse($this->usage()->canUse($member, 'tasks'));

        Task::query()->where('user_id', $member->id)->first()->delete();
        $this->assertSame(1, $this->usage()->remaining($member, 'tasks'));
    }

    public function test_a_switched_off_feature_is_refused(): void
    {
        Feature::query()->where('code', 'ai_basic')->update(['is_enabled' => false]);

        $this->assertSame('feature_unavailable', $this->refusal(fn () => $this->usage()->record(User::factory()->create(), 'ai_basic')));
    }

    public function test_an_empty_allowance_is_unlimited(): void
    {
        $member = User::factory()->create();
        $this->allow('ai_basic', null);

        foreach (range(1, 3) as $ignored) {
            $this->usage()->record($member, 'ai_basic');
        }
        $this->assertNull($this->usage()->remaining($member, 'ai_basic'));
        $this->assertSame(['used' => 3, 'limit' => null], $this->usage()->summary($member)['ai_basic']);
    }

    public function test_monthly_allowances_start_again_on_the_first_of_each_month(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-18 10:00', config('saas.business_timezone')));
        $member = User::factory()->create();
        $this->allow('ai_basic', 2);

        $this->usage()->record($member, 'ai_basic');
        $this->usage()->record($member, 'ai_basic');
        $this->assertSame('limit_reached', $this->refusal(fn () => $this->usage()->record($member, 'ai_basic')));
        $this->assertSame('2026-11-01', $this->usage()->limitParams($member, 'ai_basic')['resets_on']);

        // Still October on the 31st, in Riyadh time.
        $this->travelTo(CarbonImmutable::parse('2026-10-31 23:30', config('saas.business_timezone')));
        $this->assertSame(0, $this->usage()->remaining($member, 'ai_basic'));

        // A new month: the allowance is whole again.
        $this->travelTo(CarbonImmutable::parse('2026-11-01 00:30', config('saas.business_timezone')));
        $this->assertSame(2, $this->usage()->remaining($member, 'ai_basic'));
        $this->assertSame(['used' => 0, 'limit' => 2], $this->usage()->summary($member)['ai_basic']);
    }

    public function test_daily_allowances_start_again_each_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-18 22:00', config('saas.business_timezone')));
        $member = User::factory()->create();
        $this->allow('chat_assistant', 1);

        $this->usage()->record($member, 'chat_assistant');
        $this->assertFalse($this->usage()->canUse($member, 'chat_assistant'));

        $this->travelTo(CarbonImmutable::parse('2026-10-19 00:10', config('saas.business_timezone')));
        $this->assertTrue($this->usage()->canUse($member, 'chat_assistant'));
    }

    public function test_a_subject_already_counted_is_never_counted_twice(): void
    {
        $member = User::factory()->create();
        $this->allow('ai_basic', 1);
        $task = Task::factory()->for($member)->create();

        $this->usage()->record($member, 'ai_basic', $task);
        $this->usage()->record($member, 'ai_basic', $task);
        $this->assertSame(1, $this->usage()->used($member, 'ai_basic'));
        $this->assertTrue($this->usage()->canUse($member, 'ai_basic', $task));
    }
}
