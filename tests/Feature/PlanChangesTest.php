<?php

namespace Tests\Feature;

use App\Billing\Entitlements;
use App\Billing\FeatureCatalog;
use App\Billing\FeatureUsage;
use App\Billing\Payments\Refunds;
use App\Billing\PlanPresenter;
use App\Exceptions\ApiException;
use App\Models\CancellationRequest;
use App\Models\Feature;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\UsageCredit;
use App\Models\UsagePack;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Notifications\NotificationPresenter;
use App\Support\UploadStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * Running out of uses and changing plans: limits per paid period, renewing or upgrading now
 * (the days left are kept), a lower plan later, extra-use packs, and asking to cancel.
 */
class PlanChangesTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private Plan $plus;

    private Plan $pro;

    private PaymentAccount $bank;

    private User $billingStaff;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(UploadStorage::DISK);
        foreach (['pro' => 39, 'team' => 69] as $code => $price) {
            Plan::query()->where('code', $code)->firstOrFail()->update(['prices' => ['month' => ['price' => $price, 'active' => true]], 'discount' => null, 'on_sale' => true, 'is_public' => true, 'currency' => 'SAR']);
        }
        $this->plus = Plan::query()->where('code', 'pro')->firstOrFail();
        $this->pro = Plan::query()->where('code', 'team')->firstOrFail();
        // Pro: 3 AI writing uses a period; Team: unlimited.
        $autofill = Feature::query()->where('code', 'ai_writing')->value('id');
        $this->plus->features()->syncWithoutDetaching([$autofill => ['allowance' => 3]]);
        $this->pro->features()->syncWithoutDetaching([$autofill => ['allowance' => null]]);
        $this->bank = PaymentAccount::factory()->create();
        $this->billingStaff = $this->staff('billing');
    }

    private function subscribe(User $member, Plan $plan, int $daysAgo, int $daysLeft, ?Payment $payment = null): Subscription
    {
        return Subscription::query()->create(['user_id' => $member->id, 'plan_id' => $plan->id, 'status' => 'active', 'source' => 'transfer', 'payment_id' => $payment?->id,
            'billing_period' => 'month', 'starts_at' => now()->subDays($daysAgo), 'ends_at' => now()->addDays($daysLeft)]);
    }

    /** A bank transfer started from checkout (or for packs from the Extra uses checkout) and confirmed by staff. */
    private function buyAndConfirm(User $member, string $route, Plan|UsagePack|array $item): Payment
    {
        $packs = $item instanceof Plan ? [] : array_map(fn (UsagePack $pack) => $pack->id, is_array($item) ? $item : [$item]);
        $this->actingAs($member)->post($item instanceof Plan ? route($route, $item) : route($route), ['period' => 'month', 'packs' => $packs, 'method' => 'bank_transfer', 'account' => $this->bank->id, 'mobile' => '0551234567', 'accept' => '1'])
            ->assertSessionMissing('billing-error');
        $payment = Payment::query()->latest('id')->firstOrFail();
        $this->actingAsStaff($this->billingStaff)->post(route('admin.payments.approve', $payment))->assertRedirect();

        return $payment->fresh();
    }

    private function useAutofill(User $member, int $times, ?string $at = null): void
    {
        foreach (range(1, $times) as $i) {
            DB::table('feature_usages')->insert(['user_id' => $member->id, 'feature_code' => 'ai_writing', 'created_at' => $at ?? now()->subHour()]);
        }
    }

    /** A fresh count, as a new request would see it. */
    private function usage(): FeatureUsage
    {
        app()->forgetInstance(Entitlements::class);
        app()->forgetInstance(FeatureUsage::class);

        return app(FeatureUsage::class);
    }

    public function test_upgrading_starts_the_higher_plan_now_and_adds_the_days_left_on_the_current_one(): void
    {
        $this->freezeSecond();
        Notification::fake();
        $member = User::factory()->create();
        $plus = $this->subscribe($member, $this->plus, 20, 10);

        UsagePack::factory()->create();
        $this->actingAs($member)->get(route('billing.checkout', $this->pro))->assertOk()
            ->assertSee(trans_choice('billing.checkout.change.upgrade', 10, ['current' => $this->plus->localized('name'), 'plan' => $this->pro->localized('name'), 'days' => 10]))
            ->assertSee('data-test="packs-instead-note"', false)->assertSee(route('packs.index'), false);
        $this->actingAs($member)->get(route('billing.index'))->assertDontSee('data-test="more-uses"', false);
        $payment = $this->buyAndConfirm($member, 'billing.pay', $this->pro);

        $pro = $payment->subscription;
        $this->assertTrue($plus->fresh()->ends_at->equalTo(now()));
        $this->assertTrue($pro->starts_at->equalTo(now()));
        $this->assertTrue($pro->ends_at->equalTo(now()->addMonthNoOverflow()->addDays(10)));
        $this->assertSame('team', app(Entitlements::class)->planFor($member)->code);
        Notification::assertSentTo($member, MemberNotification::class, fn (MemberNotification $n) => $n->type === 'payment_received');
    }

    public function test_a_lower_plan_starts_when_the_current_one_ends(): void
    {
        $member = User::factory()->create();
        $pro = $this->subscribe($member, $this->pro, 5, 25);

        $plus = $this->buyAndConfirm($member, 'billing.pay', $this->plus)->subscription;

        $this->assertTrue($plus->starts_at->equalTo($pro->ends_at));
        $this->assertTrue($pro->fresh()->ends_at->equalTo($pro->ends_at));
        $this->assertSame('team', Subscription::query()->current()->where('user_id', $member->id)->sole()->plan->code);
    }

    public function test_autofills_start_again_every_plan_month_even_on_a_six_month_plan_and_with_a_renewal(): void
    {
        $this->freezeSecond();
        $member = User::factory()->create();
        $this->useAutofill($member, 2, now()->subDays(40)); // an earlier month
        Subscription::query()->create(['user_id' => $member->id, 'plan_id' => $this->plus->id, 'status' => 'active', 'source' => 'transfer',
            'billing_period' => 'half_year', 'starts_at' => now()->subDays(5), 'ends_at' => now()->addMonthsNoOverflow(6)->subDays(5)]);
        $this->useAutofill($member, 3);

        $this->assertSame(3, $this->usage()->used($member, 'ai_writing'));
        $this->assertSame(0, $this->usage()->remaining($member, 'ai_writing'));

        // The next plan month: the full allowance again, though the plan runs for 6 months.
        $this->travel(26)->days();
        $this->assertSame(0, $this->usage()->used($member, 'ai_writing'));
        $this->assertSame(3, $this->usage()->remaining($member, 'ai_writing'));

        // Renewing now starts a new plan month from the day it is confirmed.
        $this->useAutofill($member, 3, now()->subMinute());
        $this->buyAndConfirm($member, 'billing.pay', $this->plus);
        $this->assertSame(3, $this->usage()->remaining($member, 'ai_writing'));
    }

    public function test_members_buy_extra_uses_that_add_to_this_periods_limit_and_are_taken_back_if_refunded(): void
    {
        Notification::fake();
        $member = User::factory()->create();
        $this->subscribe($member, $this->plus, 5, 25);
        $this->useAutofill($member, 3);
        $pack = UsagePack::factory()->create(['feature_code' => 'ai_writing', 'amount' => 10, 'discount_percent' => 15, 'price' => 29]);

        // At the limit: the error says when it starts again; the usage page offers the pack.
        try {
            $this->usage()->record($member, 'ai_writing');
            $this->fail('The limit was not enforced.');
        } catch (ApiException $exception) {
            $this->assertSame(['limit' => 3, 'feature' => 'ai_writing', 'resets_on' => $this->usage()->cycle($member)['end']->toDateString()], $exception->params);
        }
        // Usage links each limited item to the Extra uses page, which lists the packs with their price per use and saving.
        $this->actingAs($member)->get(route('usage.index'))->assertSee('data-test="usage-buy-ai_writing"', false)->assertSee(route('packs.index').'#ai_writing', false);
        $this->actingAs($member)->get(route('packs.index'))->assertOk()->assertSee('data-test="packs-ai_writing"', false)
            ->assertSee('name="packs[]" value="'.$pack->id.'"', false)->assertSee($pack->formattedPerUse())->assertSee(__('public.pricing.save', ['percent' => 15]));
        $this->actingAs($member)->get(route('billing.packs.show', $pack))->assertRedirect(route('billing.packs.checkout', ['packs' => [$pack->id]]));
        $this->actingAs($member)->get(route('billing.packs.checkout', ['packs' => [$pack->id]]))->assertOk()->assertSee($pack->label())->assertSee($pack->formattedPrice())->assertSee('data-test="pack-discount"', false);

        $payment = $this->buyAndConfirm($member, 'billing.packs.pay', $pack);

        $this->assertSame([null, $pack->id, '29.00', Payment::PAID], [$payment->plan_id, $payment->usage_pack_id, $payment->amount, $payment->status]);
        $this->assertSame(13, $this->usage()->limit($member, 'ai_writing'));
        $this->assertSame(10, $this->usage()->remaining($member, 'ai_writing'));
        Notification::assertSentTo($member, MemberNotification::class, fn (MemberNotification $n) => $n->type === 'pack_received');
        $this->actingAs($member)->get(route('billing.index'))->assertSee($pack->label());
        $this->actingAs($member)->get(route('billing.payment', $payment))->assertSee('data-test="pack-added"', false);

        $this->actingAsStaff($this->billingStaff)->post(route('admin.payments.refund', $payment), ['refund_note' => 'Fixture refund.'])->assertRedirect();
        $this->assertSame(0, UsageCredit::query()->count());
        $this->assertSame(3, $this->usage()->limit($member, 'ai_writing'));
    }

    public function test_extra_uses_are_spent_after_the_monthly_allowance_and_carry_over_until_the_plan_ends(): void
    {
        $this->freezeSecond();
        $member = User::factory()->create();
        $plan = Subscription::query()->create(['user_id' => $member->id, 'plan_id' => $this->plus->id, 'status' => 'active', 'source' => 'transfer',
            'billing_period' => 'half_year', 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonthsNoOverflow(6)->subDay()]);
        $pack = UsagePack::factory()->create(['feature_code' => 'ai_writing', 'amount' => 10, 'price' => 29]);
        $this->buyAndConfirm($member, 'billing.packs.pay', $pack);
        $credit = UsageCredit::query()->sole();
        $this->assertTrue($credit->expires_at->equalTo($plan->ends_at));

        // The month's 3 first, then 2 from the balance.
        foreach (range(1, 5) as $i) {
            $this->usage()->record($member, 'ai_writing');
        }
        $this->assertSame(2, $credit->fresh()->used);
        $this->assertSame(8, $this->usage()->remaining($member, 'ai_writing'));

        // Next plan month: a fresh 3, and the 8 left are still there.
        $this->travel(32)->days();
        $this->assertSame(11, $this->usage()->remaining($member, 'ai_writing'));
        $this->usage()->record($member, 'ai_writing');
        $this->assertSame(2, $credit->fresh()->used);

        // Renewing carries the balance to the new end.
        $renewal = $this->buyAndConfirm($member, 'billing.pay', $this->plus)->subscription;
        $this->assertTrue($credit->fresh()->expires_at->equalTo($renewal->ends_at));

        // Once the paid plan ends, the balance ends with it.
        $this->travel(8)->months();
        $this->assertSame(0, $this->usage()->extra($member, 'ai_writing'));
    }

    public function test_a_pack_cannot_be_refunded_once_any_of_its_uses_was_spent(): void
    {
        $member = User::factory()->create();
        $this->subscribe($member, $this->plus, 1, 29);
        $this->useAutofill($member, 3);
        $payment = $this->buyAndConfirm($member, 'billing.packs.pay', UsagePack::factory()->create());
        $this->usage()->record($member, 'ai_writing');

        $this->actingAsStaff($this->billingStaff)->post(route('admin.payments.refund', $payment), ['refund_note' => 'Fixture.'])->assertSessionHasErrors('refund_note');
        $this->assertSame(Payment::PAID, $payment->fresh()->status);
        $this->assertSame(1, UsageCredit::query()->sole()->used);
    }

    public function test_the_free_plan_is_a_one_month_trial(): void
    {
        $member = User::factory()->create();
        $this->assertTrue($member->trial_ends_at->isFuture());
        $this->usage()->record($member, 'ai_basic');
        $this->actingAs($member)->get(route('usage.index'))->assertSee('data-test="trial-active"', false);

        $this->travel(32)->days();
        $this->assertSame(0, $this->usage()->remaining($member, 'ai_basic'));
        try {
            $this->usage()->record($member, 'ai_basic');
            $this->fail('The trial was not enforced.');
        } catch (ApiException $exception) {
            $this->assertTrue($exception->params['trial_ended']);
        }
        $this->actingAs($member)->get(route('usage.index'))->assertSee('data-test="trial-ended"', false)->assertDontSee('data-test="usage-buy-ai_writing"', false);
        $this->actingAs($member)->get(route('packs.index'))->assertSee('data-test="packs-empty"', false);

        // A paid plan opens the allowances again.
        $this->subscribe($member, $this->plus, 0, 30);
        $this->assertSame(3, $this->usage()->remaining($member, 'ai_writing'));
    }

    public function test_new_members_are_told_their_free_trial_starts_at_sign_up(): void
    {
        Notification::fake();
        $this->get(route('register'))->assertOk()->assertSee(__('auth.register.trial', ['days' => 30]));
        $this->get('/app')->assertOk()->assertSee('&quot;freeTrial&quot;:true', false);

        $this->post('/register', ['name' => 'Fixture Newcomer', 'email' => 'newcomer@example.test', 'password' => 'Fixture-Pass-123!', 'password_confirmation' => 'Fixture-Pass-123!', 'terms' => 1]);
        $newcomer = User::query()->where('email', 'newcomer@example.test')->sole();
        $endsOn = $newcomer->trial_ends_at->timezone(config('saas.business_timezone'))->format('Y-m-d');

        // The welcome says until when, and so does the app.
        Notification::assertSentTo($newcomer, MemberNotification::class, fn ($n) => $n->type === 'welcome' && $n->params['trial_ends'] === $endsOn);
        $this->assertStringContainsString($endsOn, app(NotificationPresenter::class)->text('welcome', ['trial_ends' => $endsOn])['body']);
        $this->getJson('/api/v1/me')->assertJsonPath('data.trial', ['ends_on' => $endsOn, 'ended' => false, 'plan' => null]);
        $this->travel(32)->days();
        $this->getJson('/api/v1/me')->assertJsonPath('data.trial.ended', true);

        // On a paid plan there is no trial.
        $this->subscribe($newcomer, $this->plus, 0, 30);
        $this->getJson('/api/v1/me')->assertJsonPath('data.trial', null);
    }

    public function test_sign_up_says_nothing_of_a_trial_when_new_accounts_start_on_a_paid_plan(): void
    {
        Plan::query()->update(['is_default' => false]);
        $this->plus->update(['is_default' => true]);

        $this->get(route('register'))->assertOk()->assertDontSee('data-test="register-trial"', false);
        $this->get('/app')->assertOk()->assertSee('&quot;freeTrial&quot;:false', false);
    }

    public function test_extra_personal_assistant_answers_are_spent_after_the_days_allowance(): void
    {
        $member = User::factory()->create();
        $this->subscribe($member, $this->plus, 1, 30);
        $this->plus->features()->updateExistingPivot(Feature::query()->where('code', 'chat_assistant')->value('id'), ['allowance' => 1]);
        $pack = UsagePack::query()->where('feature_code', 'chat_assistant')->where('amount', 10)->sole();
        $this->assertTrue($this->usage()->packsFor($member)->contains($pack), 'on sale on a paid plan');
        $this->buyAndConfirm($member, 'billing.packs.pay', $pack);

        // Today's one first, then the balance.
        $this->usage()->record($member, 'chat_assistant');
        $this->usage()->record($member, 'chat_assistant');
        $this->assertSame(1, UsageCredit::query()->sole()->used);
        $this->assertSame(9, $this->usage()->remaining($member, 'chat_assistant'));

        // Tomorrow: a fresh daily answer, and the 9 left are still there.
        $this->travel(1)->days();
        $this->assertSame(10, $this->usage()->remaining($member, 'chat_assistant'));
    }

    public function test_extra_uses_are_not_offered_on_the_free_plan_or_an_unlimited_plan(): void
    {
        UsagePack::factory()->create();
        $pro = User::factory()->create();
        Feature::query()->whereIn('code', FeatureCatalog::packable())->each(fn (Feature $feature) => $this->pro->features()->syncWithoutDetaching([$feature->id => ['allowance' => null]]));
        $this->subscribe($pro, $this->pro, 5, 25);

        // Pro: everything unlimited, so nothing to buy and nothing runs out.
        $this->actingAs($pro)->get(route('usage.index'))->assertDontSee('data-test="usage-more"', false)->assertDontSee('data-test="usage-buy-ai_writing"', false);
        $this->actingAs($pro)->get(route('packs.index'))->assertSee(__('billing.packs.unlimited'));
        $this->actingAs($pro)->get(route('billing.checkout', $this->pro))->assertSee('data-test="plan-change-note"', false)->assertDontSee('data-test="packs-instead-note"', false);

        // Free: upgrading is offered, extra uses are not.
        $free = User::factory()->create();
        $this->actingAs($free)->get(route('usage.index'))->assertSee('data-test="usage-more"', false)->assertDontSee('data-test="usage-more-packs"', false)
            ->assertDontSee('data-test="usage-buy-ai_writing"', false);
        $this->actingAs($free)->get(route('packs.index'))->assertSee(__('billing.packs.none'));
    }

    public function test_members_pick_several_packs_across_features_and_pay_once(): void
    {
        Notification::fake();
        $member = User::factory()->create();
        $this->subscribe($member, $this->plus, 1, 29);
        $this->plus->features()->syncWithoutDetaching([Feature::query()->where('code', 'ai_review')->value('id') => ['allowance' => 2]]);
        $autofill = UsagePack::factory()->create(['feature_code' => 'ai_writing', 'amount' => 10, 'discount_percent' => 10, 'price' => 27]);
        $moreAutofill = UsagePack::factory()->create(['feature_code' => 'ai_writing', 'amount' => 5, 'price' => 15]);
        $compare = UsagePack::factory()->create(['feature_code' => 'ai_review', 'amount' => 5, 'price' => 12]);

        $this->actingAs($member)->get(route('packs.index'))->assertSee('data-test="packs-bar"', false);
        $this->actingAs($member)->get(route('billing.packs.checkout', ['packs' => [$autofill->id, $compare->id, $moreAutofill->id]]))->assertOk()
            ->assertSee($autofill->label())->assertSee($compare->label())->assertSee(PlanPresenter::amount(54, 'SAR'));
        $this->actingAs($member)->get(route('billing.packs.checkout'))->assertRedirect(route('packs.index'));

        $payment = $this->buyAndConfirm($member, 'billing.packs.pay', [$autofill, $compare, $moreAutofill]);

        $this->assertSame(['54.00', null, Payment::PAID, 3], [$payment->amount, $payment->usage_pack_id, $payment->status, count($payment->packLines())]);
        $this->assertSame(['ai_writing' => 15, 'ai_review' => 5], UsageCredit::query()->get()->groupBy('feature_code')->map->sum('amount')->all());
        $this->assertSame(18, $this->usage()->remaining($member, 'ai_writing'));
        $this->assertSame($autofill->label().' + '.$compare->label().' + '.$moreAutofill->label(), $payment->itemLabel());
        Notification::assertSentTo($member, MemberNotification::class, fn (MemberNotification $n) => $n->type === 'pack_received');

        // Once any of the payment's uses is spent, none of it can be refunded.
        $this->usage()->record($member, 'ai_review');
        $this->usage()->record($member, 'ai_review');
        $this->usage()->record($member, 'ai_review');
        $this->actingAsStaff($this->billingStaff)->post(route('admin.payments.refund', $payment), ['refund_note' => 'Fixture.'])->assertSessionHasErrors('refund_note');
    }

    public function test_extra_uses_are_sold_only_for_features_the_plan_limits(): void
    {
        $member = User::factory()->create();
        $this->subscribe($member, $this->pro, 5, 25);
        $autofill = UsagePack::factory()->create();
        $hidden = UsagePack::factory()->create(['is_active' => false]);

        // Pro has unlimited autofill: no pack for it.
        $this->actingAs($member)->get(route('billing.packs.checkout', ['packs' => [$autofill->id]]))->assertRedirect(route('packs.index'));
        $this->actingAs($member)->post(route('billing.packs.pay'), ['packs' => [$autofill->id], 'method' => 'bank_transfer', 'account' => $this->bank->id, 'mobile' => '0551234567', 'accept' => '1'])->assertNotFound();

        $onPlus = User::factory()->create();
        $this->subscribe($onPlus, $this->plus, 5, 25);
        $this->actingAs($onPlus)->get(route('billing.packs.checkout', ['packs' => [$hidden->id]]))->assertRedirect(route('packs.index'));
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_members_ask_for_a_refund_while_the_policy_allows_and_staff_confirm_it_was_sent(): void
    {
        Notification::fake();
        $member = User::factory()->create();
        $payment = $this->buyAndConfirm($member, 'billing.pay', $this->plus);
        $this->useAutofill($member, 2, now());

        $this->actingAs($member)->get(route('billing.index'))->assertSee('data-test="refund-form"', false)->assertDontSee('data-test="cancellation-form"', false);
        $this->actingAs($member)->post(route('billing.refund.store'), ['reason' => 'other'])->assertSessionHasErrors('details');
        $this->actingAs($member)->post(route('billing.refund.store'), ['reason' => 'not_needed', 'details' => 'Fixture details.'])
            ->assertRedirect(route('billing.index'))->assertSessionHas('billing-status', 'refund-requested');
        $this->actingAs($member)->post(route('billing.refund.store'), ['reason' => 'not_needed'])->assertSessionHas('billing-error', 'refund_open');
        $request = CancellationRequest::query()->sole();
        $this->assertSame([CancellationRequest::OPEN, $payment->id, 2], [$request->status, $request->payment_id, $request->uses_at_request]);
        Notification::assertSentTo($this->billingStaff, MemberNotification::class, fn (MemberNotification $n) => $n->type === 'staff_cancellation_request' && $n->params['reference'] === $payment->reference());
        $this->actingAs($member)->get(route('billing.index'))->assertSee('data-test="refund-open"', false);

        $this->actingAsStaff($this->billingStaff)->get(route('admin.cancellations.index'))->assertOk()->assertSee($member->name);
        $this->actingAsStaff($this->billingStaff)->get(route('admin.cancellations.show', $request))->assertOk()->assertSee('Fixture details.')->assertSee('data-test="refund-uses"', false);
        $this->actingAsStaff($this->billingStaff)->post(route('admin.cancellations.handle', $request), ['outcome' => 'refunded'])->assertSessionHasErrors('refund_note');
        $this->actingAsStaff($this->billingStaff)->post(route('admin.cancellations.handle', $request), ['outcome' => 'ended', 'staff_note' => 'Fixture.'])->assertSessionHasErrors('outcome');
        $this->actingAsStaff($this->billingStaff)->post(route('admin.cancellations.handle', $request), ['outcome' => 'refunded', 'refund_note' => 'Fixture bank refund.'])
            ->assertRedirect(route('admin.cancellations.show', $request));

        $this->assertSame(CancellationRequest::REFUNDED, $request->fresh()->status);
        $this->assertSame(Payment::REFUNDED, $payment->fresh()->status);
        $this->assertSame(Subscription::CANCELLED, $payment->subscription->fresh()->status);
        $this->assertFalse(Subscription::query()->current()->where('user_id', $member->id)->exists());
        Notification::assertSentTo($member, MemberNotification::class, fn (MemberNotification $n) => $n->type === 'cancellation_answered' && $n->params['outcome'] === 'refunded');
        $this->actingAsStaff($this->billingStaff)->post(route('admin.cancellations.handle', $request), ['outcome' => 'declined', 'staff_note' => 'Again.'])->assertNotFound();
    }

    public function test_a_refund_is_offered_only_within_three_days_and_two_applications(): void
    {
        // Used for more applications than the policy allows: no form, a line about the end date and the contact form.
        $busy = User::factory()->create();
        $this->buyAndConfirm($busy, 'billing.pay', $this->plus);
        $this->useAutofill($busy, 3, now());
        $this->actingAs($busy)->get(route('billing.index'))->assertSee('data-test="refund-closed"', false)->assertDontSee('data-test="refund-form"', false)
            ->assertSee(route('contact', ['topic' => 'refund']), false);
        $this->actingAs($busy)->post(route('billing.refund.store'), ['reason' => 'not_needed'])->assertSessionHas('billing-error', 'refund_too_many_uses');

        // More than 3 days after paying.
        $late = User::factory()->create();
        $this->buyAndConfirm($late, 'billing.pay', $this->plus);
        $this->travel(4)->days();
        $this->actingAs($late)->post(route('billing.refund.store'), ['reason' => 'not_needed'])->assertSessionHas('billing-error', 'refund_too_late');
        $this->actingAs($late)->get(route('billing.index'))->assertSee('data-test="refund-closed"', false);

        // A plan given by staff has no payment to refund.
        $given = User::factory()->create();
        $this->subscribe($given, $this->plus, 1, 29);
        $this->actingAs($given)->post(route('billing.refund.store'), ['reason' => 'not_needed'])->assertSessionHas('billing-error', 'nothing_to_refund');
        $this->assertSame(0, CancellationRequest::query()->count());
    }

    public function test_only_the_member_withdraws_their_open_refund_request(): void
    {
        $member = User::factory()->create();
        $payment = $this->buyAndConfirm($member, 'billing.pay', $this->plus);
        $this->actingAs($member)->post(route('billing.refund.store'), ['reason' => 'too_expensive']);
        $request = CancellationRequest::query()->sole();

        $this->actingAs(User::factory()->create())->delete(route('billing.refund.destroy', $request))->assertNotFound();
        $this->actingAs($member)->delete(route('billing.refund.destroy', $request))->assertRedirect(route('billing.index'));
        $this->assertSame(CancellationRequest::WITHDRAWN, $request->fresh()->status);
        $this->assertSame([Payment::PAID, Subscription::ACTIVE], [$payment->fresh()->status, $payment->subscription->fresh()->status]);
    }

    public function test_buying_more_is_offered_even_before_any_pack_is_on_sale(): void
    {
        $member = User::factory()->create();
        $this->subscribe($member, $this->plus, 20, 10);

        $this->actingAs($member)->get(route('usage.index'))->assertSee('data-test="usage-buy-ai_writing"', false)->assertSee('data-test="usage-more-packs"', false);
        $this->actingAs($member)->get(route('packs.index'))->assertOk()->assertSee('data-test="packs-none-ai_writing"', false);
        $this->actingAs($member)->get(route('billing.checkout', $this->plus))->assertSee('data-test="packs-instead-note"', false);
    }

    public function test_billing_staff_manage_packs_and_other_staff_cannot_see_billing_requests(): void
    {
        $support = $this->staff('support');
        $this->actingAsStaff($support)->get(route('admin.cancellations.index'))->assertForbidden();
        $this->actingAsStaff($support)->get(route('admin.usage-packs.index'))->assertForbidden();

        $this->actingAsStaff($this->billingStaff)->post(route('admin.usage-packs.store'), ['feature_code' => 'tasks', 'amount' => 5])->assertSessionHasErrors('feature_code');
        // No price per use yet: no pack can be priced.
        $this->actingAsStaff($this->billingStaff)->post(route('admin.usage-packs.store'), ['feature_code' => 'ai_review', 'amount' => 5])->assertSessionHasErrors('feature_code');

        $this->actingAsStaff($this->billingStaff)->put(route('admin.usage-packs.prices'), ['prices' => ['ai_review' => '3']])->assertRedirect(route('admin.usage-packs.index'));
        $this->actingAsStaff($this->billingStaff)->post(route('admin.usage-packs.store'), ['feature_code' => 'ai_review', 'amount' => 10, 'discount_percent' => 20, 'is_active' => '1'])->assertRedirect(route('admin.usage-packs.index'));
        $pack = UsagePack::query()->where('feature_code', 'ai_review')->sole();
        $this->assertSame(['ai_review', 10, 20, '24.00', true], [$pack->feature_code, $pack->amount, $pack->discount_percent, $pack->price, $pack->is_active]);
        $this->actingAsStaff($this->billingStaff)->get(route('admin.usage-packs.index'))->assertOk()->assertSee($pack->label());

        // A new price per use reprices the packs; no price takes them off sale.
        $this->actingAsStaff($this->billingStaff)->put(route('admin.usage-packs.prices'), ['prices' => ['ai_review' => '2.5']]);
        $this->assertSame('20.00', $pack->fresh()->price);
        $this->actingAsStaff($this->billingStaff)->put(route('admin.usage-packs.update', $pack), ['feature_code' => 'ai_review', 'amount' => 8])->assertRedirect();
        $this->assertSame([8, 0, '20.00', false], [$pack->fresh()->amount, $pack->fresh()->discount_percent, $pack->fresh()->price, $pack->fresh()->is_active]);
        $this->actingAsStaff($this->billingStaff)->put(route('admin.usage-packs.prices'), ['prices' => ['ai_review' => '']]);
        $this->assertNull(Feature::query()->where('code', 'ai_review')->value('extra_use_price'));
        $this->actingAsStaff($this->billingStaff)->delete(route('admin.usage-packs.destroy', $pack))->assertRedirect();
        $this->assertSame(0, UsagePack::query()->where('feature_code', 'ai_review')->count());
    }

    public function test_refunding_an_upgrade_gives_back_the_plan_it_replaced_with_its_days_left(): void
    {
        $this->freezeSecond();
        Notification::fake();
        $member = User::factory()->create();
        $plus = $this->subscribe($member, $this->plus, 20, 10);
        $payment = $this->buyAndConfirm($member, 'billing.pay', $this->pro);
        $this->travel(2)->days();

        app(Refunds::class)->refund($payment->fresh(), 'Fixture refund', true, User::factory()->create());

        $this->assertSame(Subscription::CANCELLED, $payment->subscription->fresh()->status);
        $this->assertTrue($plus->fresh()->ends_at->equalTo(now()->addDays(10)), 'the 10 days carried over come back');
        app(Entitlements::class)->forget($member);
        $this->assertSame($this->plus->code, app(Entitlements::class)->planFor($member)->code);
    }

    public function test_refunding_a_plan_starts_the_plan_bought_for_later_now(): void
    {
        $this->freezeSecond();
        Notification::fake();
        $member = User::factory()->create();
        $pro = $this->subscribe($member, $this->pro, 5, 25);
        $later = $this->buyAndConfirm($member, 'billing.pay', $this->plus)->subscription;
        $length = (int) $later->starts_at->diffInSeconds($later->ends_at);

        app(Refunds::class)->endPlan($pro->fresh());

        $later->refresh();
        $this->assertTrue($later->starts_at->equalTo(now()));
        $this->assertSame($length, (int) $later->starts_at->diffInSeconds($later->ends_at));
    }
}
