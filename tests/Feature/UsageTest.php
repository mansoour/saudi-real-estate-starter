<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UsageTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_see_what_they_used_of_each_limit_from_their_menus(): void
    {
        $member = User::factory()->create();
        $plan = Plan::default();
        $tasks = Feature::query()->where('code', 'tasks')->firstOrFail();
        $plan->features()->syncWithoutDetaching([$tasks->id => ['allowance' => 3]]);
        Task::factory()->count(3)->for($member)->create();

        $page = $this->actingAs($member)->get(route('usage.index'))->assertOk();

        $page->assertSee('data-test="usage-tasks"', false)
            ->assertSee(__('billing.usage.of', ['used' => '3', 'limit' => '3']))
            ->assertSee(__('billing.usage.full'));
        // In the account sections and the user menu.
        $page->assertSee(route('usage.index'), false);
    }

    public function test_both_pages_say_when_the_plan_started_and_when_it_ends(): void
    {
        $member = User::factory()->create();
        Subscription::query()->create(['user_id' => $member->id, 'plan_id' => Plan::query()->where('code', 'pro')->value('id'), 'status' => Subscription::ACTIVE, 'source' => 'manual',
            'starts_at' => now()->subDays(3), 'ends_at' => now()->addDays(10)]);

        foreach (['usage.index', 'billing.index'] as $page) {
            $this->actingAs($member)->get(route($page))->assertOk()->assertSee('data-test="plan-period"', false)
                ->assertSee(now()->subDays(3)->timezone(config('saas.business_timezone'))->format('Y-m-d'))
                ->assertSee(now()->addDays(10)->timezone(config('saas.business_timezone'))->format('Y-m-d'));
        }
    }

    public function test_both_plan_cards_say_whether_the_plan_is_paid_monthly_or_yearly(): void
    {
        $member = User::factory()->create();
        Subscription::query()->forceCreate(['user_id' => $member->id, 'plan_id' => Plan::query()->where('code', 'pro')->value('id'), 'status' => Subscription::ACTIVE, 'source' => 'manual',
            'billing_period' => 'year', 'starts_at' => now()->subDays(3), 'ends_at' => now()->addYear()]);

        foreach (['usage.index', 'billing.index'] as $page) {
            $this->actingAs($member)->get(route($page))->assertOk()->assertSee('data-test="plan-billing-period"', false)->assertSee(__('billing.periods.year'));
        }
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get(route('usage.index'))->assertRedirect(route('login'));
    }
}
