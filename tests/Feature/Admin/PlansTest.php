<?php

namespace Tests\Feature\Admin;

use App\Billing\Entitlements;
use App\Branding\Homepage;
use App\Models\Feature;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class PlansTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // A store's homepage leaves plans out until staff switch the section on.
        app(Homepage::class)->saveSection('pricing', ['enabled' => true], $this->staff());
    }

    public function test_billing_staff_define_a_plan_with_period_prices_features_and_allowances_shown_on_the_pricing_page(): void
    {
        $writing = Feature::query()->where('code', 'ai_writing')->sole();
        $applyList = Feature::query()->where('code', 'tasks')->sole();

        $this->actingAsStaff($this->staff('billing'))->post(route('admin.plans.store'), [
            'code' => 'fixture-pro',
            'name' => ['en' => 'Fixture Pro', 'ar' => 'برو تجريبية'],
            'description' => ['en' => 'For fixtures.'],
            'is_free' => '0', 'currency' => 'sar',
            'prices' => [
                'month' => ['active' => '1', 'price' => '49'],
                'half_year' => ['active' => '1', 'price' => '249'],
                'year' => ['active' => '0', 'price' => '449'],
            ],
            'on_sale' => '1', 'is_public' => '1', 'is_default' => '0', 'sort_order' => '0',
            'features' => [
                $writing->id => ['included' => '1', 'allowance' => '5'],
                $applyList->id => ['included' => '1', 'allowance' => ''],
            ],
        ])->assertRedirect(route('admin.plans.index'));

        $plan = Plan::query()->where('code', 'fixture-pro')->sole();
        $this->assertSame('SAR', $plan->currency);
        $this->assertSame('برو تجريبية', $plan->localized('name', 'ar'));
        $this->assertSame(5, $plan->features->firstWhere('code', 'ai_writing')->pivot->allowance);
        $this->assertNull($plan->features->firstWhere('code', 'tasks')->pivot->allowance, 'no limit');
        $this->assertSame(['month' => 49.0, 'half_year' => 249.0], $plan->offeredPrices(), 'the yearly price is not offered');

        $this->get('/pricing')->assertOk()->assertSee('Fixture Pro')->assertSee('49')->assertSee('249')->assertDontSee('449')
            ->assertSee(trans_choice('public.pricing.allowance.trial', 5, ['count' => 5]))->assertDontSee(__('public.pricing.coming_soon')); // every feature is built
        $this->get('/')->assertSee('data-test="plan-fixture-pro"', false)->assertSee('Fixture Pro')->assertSee('49')->assertSee('249')
            ->assertSee(trans_choice('public.pricing.allowance.trial', 5, ['count' => 5]));
    }

    public function test_the_pricing_page_shows_savings_against_monthly_and_a_dated_discount(): void
    {
        $this->travelTo('2026-10-11');
        $plus = Plan::query()->where('code', 'pro')->sole();
        $plus->update([
            'on_sale' => true,
            'prices' => ['month' => ['price' => 50, 'active' => true], 'half_year' => ['price' => 240, 'active' => true], 'year' => ['price' => 420, 'active' => true]],
        ]);

        $this->get('/pricing')->assertOk()
            ->assertSee(__('public.pricing.save', ['percent' => 20])) // 240 instead of 6 × 50
            ->assertSee(__('public.pricing.save', ['percent' => 30])) // 420 instead of 12 × 50
            ->assertDontSee('data-test="plan-discount"', false);

        $this->actingAsStaff($this->staff('billing'))->put(route('admin.plans.update', $plus), [
            'code' => 'pro', 'name' => ['en' => 'Plus'], 'currency' => 'SAR', 'is_free' => '0', 'on_sale' => '1', 'is_public' => '1',
            'prices' => ['month' => ['active' => '1', 'price' => '50'], 'half_year' => ['active' => '1', 'price' => '240'], 'year' => ['active' => '1', 'price' => '420']],
            'discount' => ['percent' => '20', 'ends_on' => '2026-10-31', 'label' => ['en' => 'Launch offer']],
        ])->assertRedirect();

        auth()->logout();
        $this->get('/pricing')->assertSee('data-test="plan-discount"', false)->assertSee('Launch offer')->assertSee('<del', false)->assertSee('40'); // 50 − 20%
        $this->get('/')->assertSee('data-test="plan-discount"', false)->assertSee('Launch offer')->assertSee('<del', false)->assertSee('40');

        $this->travelTo('2026-11-01');
        $this->get('/pricing')->assertDontSee('Launch offer');
        $this->get('/')->assertDontSee('Launch offer');
    }

    public function test_each_paid_plan_lists_only_what_it_adds_to_the_plan_before_it(): void
    {
        $name = fn (string $code) => e(Feature::query()->where('code', $code)->sole()->localized('name'));
        $free = Plan::query()->where('code', 'free')->sole()->localized('name');
        $plus = Plan::query()->where('code', 'pro')->sole()->localized('name');

        foreach (['/pricing'] as $url) {
            $html = $this->get($url)->assertOk()
                ->assertSee(__('public.pricing.everything_in', ['plan' => $free]))
                ->assertSee(__('public.pricing.everything_in', ['plan' => $plus]))->getContent();
            // In every plan alike: only on the free card.
            $this->assertSame(1, substr_count($html, $name('extension')), $url);
            // A larger allowance on each paid plan: on all three cards, with Pro's shown as unlimited.
            $this->assertSame(3, substr_count($html, $name('ai_basic')), $url);
            $this->assertStringContainsString(__('public.pricing.unlimited'), $html);
            // New in Team only: on the Team card.
            $this->assertSame(1, substr_count($html, $name('priority_support')), $url);
        }
        $this->get('/pricing')
            ->assertSee(trans_choice('public.pricing.allowance.monthly', 100, ['count' => 100]))
            // Tasks count what a member keeps; the free plan's allowances are for its first month.
            ->assertSee(trans_choice('public.pricing.allowance.tasks', 500, ['count' => 500]))
            ->assertSee(trans_choice('public.pricing.allowance.trial', 5, ['count' => 5]))
            // Basics every account has are not listed as plan perks.
            ->assertDontSee($name('languages'), false)->assertDontSee($name('export'), false)->assertDontSee($name('community_post'), false)
            // Monthly or yearly, switched by the toggle; the 6-month price is off.
            ->assertSee('data-test="plan-toggle"', false)->assertSee('data-test="plan-price-month"', false)
            ->assertSee('data-test="plan-price-year"', false)->assertDontSee('data-test="plan-price-half_year"', false)
            // Pricing shows every feature; only the homepage folds them under "Show all".
            ->assertDontSee(__('public.pricing.show_all', ['count' => 6]))
            // Plus is the highlighted plan.
            ->assertSee('data-test="plan-popular"', false)->assertSee(__('public.pricing.popular'));
        $this->assertTrue(Plan::query()->where('code', 'pro')->sole()->is_featured);
        $this->get('/')->assertSee(__('public.pricing.show_all', ['count' => 6]));
    }

    public function test_private_plans_and_disabled_features_are_not_shown_in_homepage_comparison(): void
    {
        $plus = Plan::query()->where('code', 'pro')->sole();
        $plus->update(['is_public' => false]);
        $feature = Feature::query()->where('code', 'ai_basic')->sole();
        $feature->update(['is_enabled' => false, 'name' => ['en' => 'Fixture disabled checklist']]);

        $this->get('/')->assertSee('data-test="home-pricing"', false)
            ->assertDontSee('data-test="plan-plus"', false)->assertDontSee('Fixture disabled checklist');
    }

    public function test_a_member_gets_the_plan_of_their_current_subscription_else_the_default(): void
    {
        $member = User::factory()->create();
        $plus = Plan::query()->where('code', 'pro')->sole();
        $entitlements = fn () => new Entitlements;

        $this->assertSame('free', $entitlements()->planFor($member)->code, 'no subscription: the default plan');
        $this->assertFalse($entitlements()->allows($member, 'ai_writing'));

        Subscription::query()->create(['user_id' => $member->id, 'plan_id' => $plus->id, 'starts_at' => now()->subDay()]);
        $this->assertSame('pro', $entitlements()->planFor($member)->code);
        $this->assertTrue($entitlements()->allows($member, 'ai_writing'));

        Subscription::query()->where('user_id', $member->id)->update(['ends_at' => now()->subMinute()]);
        $this->assertSame('free', $entitlements()->planFor($member)->code, 'an ended subscription falls back to the default');
    }

    public function test_a_plan_members_have_been_on_cannot_be_deleted_and_only_billing_staff_manage_plans(): void
    {
        $plus = Plan::query()->where('code', 'pro')->sole();
        Subscription::query()->create(['user_id' => User::factory()->create()->id, 'plan_id' => $plus->id, 'starts_at' => now()]);

        $this->actingAsStaff($this->staff('owner'))->delete(route('admin.plans.destroy', $plus))->assertSessionHas('status', 'plan-in-use');
        $this->assertModelExists($plus);

        $this->actingAsStaff($this->staff('translator'))->get(route('admin.plans.index'))->assertForbidden();
    }

    public function test_choosing_a_new_default_plan_releases_the_old_one(): void
    {
        $plus = Plan::query()->where('code', 'pro')->sole();

        $this->actingAsStaff($this->staff('billing'))->put(route('admin.plans.update', $plus), [
            'code' => 'pro', 'name' => ['en' => 'Plus'], 'currency' => 'SAR', 'is_default' => '1', 'on_sale' => '1', 'is_public' => '1',
        ])->assertRedirect();

        $this->assertSame(['pro'], Plan::query()->where('is_default', true)->pluck('code')->all());
    }
}
