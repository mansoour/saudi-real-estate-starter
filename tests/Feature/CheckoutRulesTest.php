<?php

namespace Tests\Feature;

use App\Billing\Payments\PaymentSync;
use App\Models\Feature;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Settings\SettingsService;
use App\Support\UploadStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class CheckoutRulesTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private Plan $plus;

    private Plan $pro;

    private PaymentAccount $bank;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(UploadStorage::DISK);
        foreach (['pro' => 39, 'team' => 69] as $code => $price) {
            Plan::query()->where('code', $code)->firstOrFail()->update(['prices' => ['month' => ['price' => $price, 'active' => true]], 'discount' => null, 'on_sale' => true, 'is_public' => true, 'currency' => 'SAR']);
        }
        $this->plus = Plan::query()->where('code', 'pro')->firstOrFail();
        $this->pro = Plan::query()->where('code', 'team')->firstOrFail();
        $this->bank = PaymentAccount::factory()->create();
    }

    /** @param array<string, mixed> $overrides */
    private function pay(User $member, Plan $plan, array $overrides = []): TestResponse
    {
        return $this->actingAs($member)->post(route('billing.pay', $plan), ['period' => 'month', 'method' => 'bank_transfer', 'account' => $this->bank->id, 'mobile' => '0551234567', 'accept' => '1', ...$overrides]);
    }

    public function test_one_order_at_a_time_until_it_is_paid_or_cancelled(): void
    {
        $member = User::factory()->create();
        $this->pay($member, $this->plus);
        $first = Payment::query()->sole();

        // A second order (any plan) is refused: back to the open one, which says how to cancel it.
        $this->pay($member, $this->pro)->assertRedirect(route('billing.payment', $first))->assertSessionHas('billing-error', 'pending_exists');
        $this->assertSame(1, Payment::query()->count());
        $this->actingAs($member)->get(route('billing.checkout', $this->pro))->assertOk()->assertSee('data-test="checkout-blocked"', false)->assertDontSee('data-test="checkout-submit"', false);
        $this->actingAs($member)->get(route('billing.payment', $first))->assertSee('data-test="cancel-payment"', false);

        // Cancelled: a new order can start.
        $this->actingAs($member)->post(route('billing.cancel', $first))->assertRedirect(route('billing.index'));
        $this->assertSame([Payment::CANCELLED, 'cancelled_by_member'], [$first->fresh()->status, $first->fresh()->failure_reason]);
        $this->pay($member, $this->pro);
        $this->assertSame(2, Payment::query()->count());
    }

    public function test_an_order_with_a_receipt_cannot_be_cancelled_by_the_member_or_by_anyone_else(): void
    {
        $member = User::factory()->create();
        $this->pay($member, $this->plus);
        $payment = Payment::query()->sole();

        $this->actingAs(User::factory()->create())->post(route('billing.cancel', $payment))->assertNotFound();

        $this->actingAs($member)->post(route('billing.transfer-receipt', $payment), ['receipt' => UploadedFile::fake()->image('receipt.jpg')]);
        $this->actingAs($member)->post(route('billing.cancel', $payment))->assertNotFound();
        $this->actingAs($member)->get(route('billing.payment', $payment))->assertSee('data-test="cancel-review"', false);
        $this->pay($member, $this->pro)->assertSessionHas('billing-error', 'pending_exists');
    }

    public function test_with_a_plan_running_members_can_renew_or_upgrade_now_but_only_one_plan_waits_for_later(): void
    {
        $member = User::factory()->create();
        $pro = Subscription::query()->create(['user_id' => $member->id, 'plan_id' => $this->pro->id, 'status' => 'active', 'source' => 'transfer', 'starts_at' => now()->subDays(5), 'ends_at' => now()->addDays(25)]);

        // Renewing the same plan is open at any time, and says the days left are kept.
        $this->actingAs($member)->get(route('billing.checkout', $this->pro))->assertSee('data-test="plan-change-note"', false)
            ->assertSee(trans_choice('billing.checkout.change.renew_now', 25, ['days' => 25]))
            // One short note for a member with a plan: the "one payment" note and the start-date rule are left out.
            ->assertSee(__('billing.checkout.change.no_auto'))->assertDontSee(__('billing.checkout.starts_on_confirmation'));
        $this->pay($member, $this->pro)->assertSessionMissing('billing-error');
        $this->actingAs($member)->post(route('billing.cancel', Payment::query()->sole()));

        // A lower plan starts when the current one ends; once bought, nothing else can be until it starts.
        $this->actingAs($member)->get(route('billing.checkout', $this->plus))
            ->assertSee(__('billing.checkout.change.later', ['current' => $this->pro->localized('name'), 'plan' => $this->plus->localized('name'), 'date' => $pro->ends_at->timezone(config('saas.business_timezone'))->format('Y-m-d')]));
        Subscription::query()->create(['user_id' => $member->id, 'plan_id' => $this->plus->id, 'status' => 'active', 'source' => 'transfer', 'starts_at' => $pro->ends_at, 'ends_at' => $pro->ends_at->copy()->addMonth()]);
        $this->pay($member, $this->pro)->assertRedirect(route('billing.index'))->assertSessionHas('billing-error', 'queued_plan');
        $this->actingAs($member)->get(route('billing.checkout', $this->pro))->assertSee('data-test="checkout-blocked"', false);
        $this->assertSame(1, Payment::query()->count());
    }

    public function test_a_method_not_switched_on_is_refused_and_not_shown(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member)->get(route('billing.checkout', $this->plus))->assertOk()
            ->assertSee('images/payments/bank_transfer.svg', false)->assertDontSee('images/payments/mada.svg', false);
        $this->pay($member, $this->plus, ['method' => 'mada', 'account' => null])->assertSessionHas('billing-error', 'unavailable');
        $this->pay($member, $this->plus, ['method' => 'wallet_transfer'])->assertSessionHas('billing-error', 'unavailable');
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_staff_choose_the_ways_to_pay(): void
    {
        $staff = $this->staff();

        $this->actingAsStaff($staff)->put(route('admin.payment-accounts.methods'), ['methods' => ['bank_transfer', 'mada', 'tabby']])->assertRedirect();
        $this->assertSame(['bank_transfer', 'mada', 'tabby'], app(SettingsService::class)->get('payments.methods_enabled'));
        $this->actingAsStaff($staff)->put(route('admin.payment-accounts.methods'), ['methods' => ['bitcoin']])->assertSessionHasErrors('methods.0');
        $this->actingAs(User::factory()->create())->put(route('admin.payment-accounts.methods'), ['methods' => []])->assertForbidden();
    }

    public function test_an_online_order_cancelled_then_paid_on_tuwaiq_pay_still_starts_the_plan(): void
    {
        config(['services.tuwaiqpay.username' => '+966500000001', 'services.tuwaiqpay.password' => 'test-only-password']);
        app(SettingsService::class)->update(['payments.provider' => 'tuwaiqpay', 'payments.enabled' => true], User::factory()->create());
        Http::fake([
            '*/auth/authenticate' => Http::response(['data' => ['access_token' => 'test-token', 'expires_in' => 3600]]),
            '*/integration/bills/transaction/*' => Http::response(['data' => ['transactionStatus' => 'SETTLED', 'merchantTransactionId' => 'MERCHANT_TEST_1', 'bill' => ['amount' => 39, 'currency' => 'SAR']]]),
        ]);
        $member = User::factory()->create();
        $payment = Payment::factory()->for($member)->create(['plan_id' => $this->plus->id, 'amount' => 39, 'currency' => 'SAR', 'period' => 'month', 'status' => Payment::CANCELLED, 'transaction_id' => 'txn-test-1', 'merchant_transaction_id' => 'MERCHANT_TEST_1']);

        app(PaymentSync::class)->refresh($payment);

        $this->assertSame(Payment::PAID, $payment->fresh()->status);
        $this->assertSame(1, Subscription::query()->where('user_id', $member->id)->count());
    }

    public function test_filling_applications_automatically_leads_every_plans_list(): void
    {
        $html = $this->get(route('pricing'))->assertOk()->getContent();
        preg_match_all('/data-test="plan-([a-z]+)".*?<li[^>]*>.*?<span class="min-w-0">\s*([^<]+?)\s*</s', $html, $cards, PREG_SET_ORDER);

        $this->assertNotEmpty($cards);
        foreach ($cards as [, $plan, $first]) {
            $this->assertSame(trim(Feature::query()->where('code', 'tasks')->sole()->localized('name')), trim(html_entity_decode($first)), "first feature of {$plan}");
        }
    }
}
