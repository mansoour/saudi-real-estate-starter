<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PaymentsTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://onboarding-uat.tuwaiqpay.com.sa/api/v1';

    private Plan $plus;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->plus = Plan::query()->where('code', 'pro')->firstOrFail();
        $this->plus->update([
            'prices' => ['month' => ['price' => 29, 'active' => true], 'year' => ['price' => 149, 'active' => true]],
            'discount' => null, 'on_sale' => true, 'is_public' => true, 'currency' => 'SAR',
        ]);
    }

    private function enablePayments(array $settings = []): void
    {
        config(['services.tuwaiqpay.username' => '+966500000001', 'services.tuwaiqpay.password' => 'test-only-password']);
        app(SettingsService::class)->update(['payments.provider' => 'tuwaiqpay', 'payments.enabled' => true, 'payments.methods_enabled' => ['mada', 'visa', 'mastercard', 'apple_pay']] + $settings, User::factory()->create());
    }

    /** @param array<string, mixed> $transaction */
    private function fakeApi(array $transaction = []): void
    {
        Http::fake([
            self::API.'/auth/authenticate' => Http::response(['data' => ['access_token' => 'test-token', 'expires_in' => 3600]]),
            self::API.'/integration/bills' => Http::response(['data' => [
                'transactionId' => 'txn-test-1', 'merchantTransactionId' => 'MERCHANT_TEST_1', 'billId' => 501,
                'link' => 'https://uat-payment.tuwaiqpay.com.sa/pay/test', 'status' => 'PENDING',
            ]]),
            self::API.'/integration/bills/transaction/*' => Http::response(['data' => $transaction + [
                'transactionStatus' => 'PENDING', 'merchantTransactionId' => 'MERCHANT_TEST_1', 'bill' => ['amount' => 29, 'currency' => 'SAR'],
            ]]),
        ]);
    }

    private function pendingPayment(User $member, array $attributes = []): Payment
    {
        return Payment::factory()->for($member)->create(['plan_id' => $this->plus->id, 'transaction_id' => 'txn-test-1', 'merchant_transaction_id' => 'MERCHANT_TEST_1'] + $attributes);
    }

    public function test_checkout_creates_a_tuwaiq_pay_bill_and_reuses_it_when_paying_again(): void
    {
        $this->enablePayments();
        $this->fakeApi();
        $member = User::factory()->create();

        $response = $this->actingAs($member)->post(route('billing.pay', $this->plus), ['period' => 'year', 'mobile' => '0551234567', 'accept' => '1']);

        $payment = Payment::query()->sole();
        $response->assertRedirect(route('billing.payment', $payment));
        $this->assertSame(['pending', '149.00', 'year', '+966551234567', 'txn-test-1'], [$payment->status, $payment->amount, $payment->period, $payment->customer_mobile, $payment->transaction_id]);
        Http::assertSent(fn (Request $request) => $request->url() === self::API.'/integration/bills'
            && $request['amount'] == 149 && $request['currencyId'] === 1 && $request['customerMobilePhone'] === '+966551234567'
            && $request->hasHeader('Authorization', 'Bearer test-token'));

        $this->actingAs($member)->post(route('billing.pay', $this->plus), ['period' => 'year', 'mobile' => '0551234567', 'accept' => '1']);
        $this->assertSame(1, Payment::query()->count());
    }

    public function test_the_discounted_price_is_charged(): void
    {
        $this->enablePayments();
        $this->fakeApi();
        $this->plus->update(['discount' => ['percent' => 20]]);

        $this->actingAs(User::factory()->create())->post(route('billing.pay', $this->plus), ['period' => 'month', 'mobile' => '+966551234567', 'accept' => '1']);

        $this->assertSame('23.20', Payment::query()->sole()->amount);
    }

    public function test_checkout_needs_a_valid_mobile_and_consent(): void
    {
        $this->enablePayments();
        $member = User::factory()->create();

        $this->actingAs($member)->post(route('billing.pay', $this->plus), ['period' => 'month', 'mobile' => '12345', 'accept' => '1'])
            ->assertSessionHasErrors('mobile');
        $this->actingAs($member)->post(route('billing.pay', $this->plus), ['period' => 'month', 'mobile' => '0551234567'])
            ->assertSessionHasErrors('accept');
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_checkout_is_closed_while_online_payment_is_off(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member)->get(route('billing.checkout', $this->plus))->assertOk()->assertSee(__('billing.checkout.unavailable'));
        $this->actingAs($member)->post(route('billing.pay', $this->plus), ['period' => 'month', 'mobile' => '0551234567', 'accept' => '1'])
            ->assertSessionHas('billing-error', 'unavailable');
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_a_plan_not_on_sale_cannot_be_bought(): void
    {
        $this->enablePayments();
        $this->plus->update(['on_sale' => false]);

        $this->actingAs(User::factory()->create())->get(route('billing.checkout', $this->plus))->assertRedirect(route('pricing'));
    }

    public function test_a_provider_error_fails_the_payment_and_tells_the_member(): void
    {
        $this->enablePayments();
        Http::fake([
            self::API.'/auth/authenticate' => Http::response(['data' => ['access_token' => 'test-token', 'expires_in' => 3600]]),
            self::API.'/integration/bills' => Http::response(['message' => 'error'], 500),
        ]);

        $this->actingAs(User::factory()->create())->post(route('billing.pay', $this->plus), ['period' => 'month', 'mobile' => '0551234567', 'accept' => '1'])
            ->assertSessionHas('billing-error', 'provider');

        $this->assertSame(['failed', 'provider_error'], [Payment::query()->sole()->status, Payment::query()->sole()->failure_reason]);
    }

    public function test_a_confirmed_payment_starts_the_plan_once_and_notifies_the_member(): void
    {
        Notification::fake();
        $this->enablePayments();
        $this->fakeApi(['transactionStatus' => 'SETTLED', 'paymentMethod' => ['code' => 'MADA']]);
        $member = User::factory()->create();
        $payment = $this->pendingPayment($member);

        $this->actingAs($member)->getJson(route('billing.status', $payment))->assertExactJson(['status' => 'paid']);
        $this->travel(1)->minute();
        $this->artisan('saas:check-payments')->assertSuccessful();

        $subscription = Subscription::query()->sole();
        $this->assertSame([$member->id, $this->plus->id, 'tuwaiqpay', $payment->id], [$subscription->user_id, $subscription->plan_id, $subscription->source, $subscription->payment_id]);
        $this->assertTrue($subscription->ends_at->between(now()->addMonthNoOverflow()->subMinutes(2), now()->addMonthNoOverflow()));
        $this->assertSame(['paid', 'MADA', $subscription->id], [$payment->fresh()->status, $payment->fresh()->payment_method, $payment->fresh()->subscription_id]);
        Notification::assertSentToTimes($member, MemberNotification::class, 1);
        // Within the refund window, the receipt's refund link opens the request on Billing.
        $this->actingAs($member)->get(route('billing.receipt', $payment))->assertOk()->assertSee($payment->reference())
            ->assertSee(route('billing.index').'#refund', false);
    }

    public function test_six_months_can_be_bought_and_last_six_months(): void
    {
        $this->plus->update(['prices' => ['month' => ['price' => 29, 'active' => true], 'half_year' => ['price' => 157, 'active' => true]]]);
        $this->enablePayments();
        $member = User::factory()->create();

        // Pricing offers the period with its saving, and checkout takes it.
        $this->get(route('pricing'))->assertOk()->assertSee('data-test="plan-toggle-half_year"', false)->assertSee(__('public.pricing.half_yearly'));
        $this->actingAs($member)->get(route('billing.checkout', ['plan' => $this->plus, 'period' => 'half_year']))->assertOk()->assertSee(__('billing.periods.half_year'));

        $this->fakeApi(['transactionStatus' => 'SETTLED']);
        $payment = $this->pendingPayment($member, ['period' => 'half_year']);
        $this->actingAs($member)->getJson(route('billing.status', $payment))->assertExactJson(['status' => 'paid']);

        $subscription = Subscription::query()->sole();
        $this->assertSame('half_year', $subscription->billing_period);
        $this->assertTrue($subscription->ends_at->equalTo($subscription->starts_at->copy()->addMonthsNoOverflow(6)));
    }

    public function test_paying_again_while_on_the_plan_starts_a_new_period_now_and_keeps_the_days_left(): void
    {
        $this->freezeSecond();
        $this->enablePayments();
        $this->fakeApi(['transactionStatus' => 'SETTLED']);
        $member = User::factory()->create();
        $current = Subscription::query()->create(['user_id' => $member->id, 'plan_id' => $this->plus->id, 'status' => 'active', 'source' => 'tuwaiqpay', 'starts_at' => now()->subDays(20), 'ends_at' => now()->addDays(10)]);

        $this->actingAs($member)->getJson(route('billing.status', $this->pendingPayment($member)));

        $next = Subscription::query()->whereKeyNot($current->id)->sole();
        $this->assertTrue($next->starts_at->equalTo(now()));
        $this->assertTrue($next->ends_at->equalTo(now()->addMonthNoOverflow()->addDays(10)));
        $this->assertTrue($current->fresh()->ends_at->equalTo(now()));
    }

    public function test_a_payment_whose_amount_does_not_match_is_not_activated(): void
    {
        $this->enablePayments();
        $this->fakeApi(['transactionStatus' => 'SETTLED', 'bill' => ['amount' => 1, 'currency' => 'SAR']]);
        $member = User::factory()->create();
        $payment = $this->pendingPayment($member);

        $this->actingAs($member)->getJson(route('billing.status', $payment))->assertExactJson(['status' => 'failed']);

        $this->assertSame('mismatch_amount', $payment->fresh()->failure_reason);
        $this->assertSame(0, Subscription::query()->count());
    }

    public function test_declined_payments_are_marked_failed(): void
    {
        $this->enablePayments();
        $this->fakeApi(['transactionStatus' => 'DECLINED']);
        $member = User::factory()->create();

        $this->actingAs($member)->getJson(route('billing.status', $this->pendingPayment($member)))->assertExactJson(['status' => 'failed']);
        $this->assertSame(0, Subscription::query()->count());
    }

    public function test_members_only_see_their_own_payments(): void
    {
        $payment = $this->pendingPayment(User::factory()->create());
        $other = User::factory()->create();
        $this->get(route('billing.index'))->assertRedirect(route('login'));

        $this->actingAs($other)->get(route('billing.payment', $payment))->assertNotFound();
        $this->actingAs($other)->getJson(route('billing.status', $payment))->assertNotFound();
        $this->actingAs($other)->get(route('billing.receipt', $payment))->assertNotFound();
    }

    public function test_the_billing_page_lists_the_plan_and_payments(): void
    {
        $member = User::factory()->create();
        $payment = Payment::factory()->paid()->for($member)->create(['plan_id' => $this->plus->id]);
        Subscription::query()->create(['user_id' => $member->id, 'plan_id' => $this->plus->id, 'status' => 'active', 'source' => 'tuwaiqpay', 'billing_period' => 'month', 'payment_id' => $payment->id, 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth()]);

        $this->actingAs($member)->get(route('billing.index'))->assertOk()
            ->assertSee($this->plus->localized('name'))
            ->assertSee($payment->reference())
            ->assertSee(__('billing.index.coming_soon'));
    }

    public function test_the_webhook_needs_the_secret_address_and_trusts_only_the_api(): void
    {
        $this->enablePayments();
        $this->fakeApi(['transactionStatus' => 'PENDING']);
        config(['services.tuwaiqpay.webhook_token' => str_repeat('a', 48)]);
        $payment = $this->pendingPayment(User::factory()->create());
        $body = ['transactionDetails' => ['transactionId' => 'txn-test-1', 'merchantTransactionId' => 'MERCHANT_TEST_1', 'transactionStatus' => 'SETTLED']];

        $this->postJson(route('webhooks.tuwaiqpay', str_repeat('b', 48)), $body)->assertNotFound();
        $this->postJson(route('webhooks.tuwaiqpay', str_repeat('a', 48)), $body)->assertOk()->assertExactJson(['success' => true]);

        // The body said SETTLED; the API says PENDING, so nothing is granted.
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertNotNull($payment->fresh()->last_checked_at);
        $this->assertSame(0, Subscription::query()->count());
    }

    public function test_unpaid_bills_expire(): void
    {
        $this->enablePayments();
        Http::fake([
            self::API.'/auth/authenticate' => Http::response(['data' => ['access_token' => 'test-token', 'expires_in' => 3600]]),
            self::API.'/integration/bills/transaction/*' => Http::response(['data' => ['transactionStatus' => 'PENDING']]),
        ]);
        $payment = $this->pendingPayment(User::factory()->create(), ['expires_at' => now()->subMinute()]);

        $this->artisan('saas:check-payments')->assertSuccessful();

        $this->assertSame('expired', $payment->fresh()->status);
    }

    public function test_members_are_reminded_once_before_a_paid_plan_ends(): void
    {
        Notification::fake();
        $member = User::factory()->create();
        Subscription::query()->create(['user_id' => $member->id, 'plan_id' => $this->plus->id, 'status' => 'active', 'source' => 'tuwaiqpay', 'billing_period' => 'month', 'auto_renew' => true, 'starts_at' => now()->subMonth(), 'ends_at' => now()->addDays(3)]);

        $this->artisan('saas:send-renewal-reminders')->assertSuccessful();
        $this->artisan('saas:send-renewal-reminders')->assertSuccessful();

        // Recurring payments are off, so even with auto-renew it is a reminder, not a bill.
        Notification::assertSentToTimes($member, MemberNotification::class, 1);
        Notification::assertSentTo($member, MemberNotification::class, fn (MemberNotification $n) => $n->type === 'subscription_ending');
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_with_recurring_payments_on_auto_renew_sends_the_next_bill(): void
    {
        Notification::fake();
        $this->enablePayments(['payments.recurring_enabled' => true]);
        $this->fakeApi();
        $member = User::factory()->create();
        $last = Payment::factory()->paid()->for($member)->create(['plan_id' => $this->plus->id, 'customer_mobile' => '+966551234567']);
        Subscription::query()->create(['user_id' => $member->id, 'plan_id' => $this->plus->id, 'status' => 'active', 'source' => 'tuwaiqpay', 'billing_period' => 'month', 'payment_id' => $last->id, 'auto_renew' => true, 'starts_at' => now()->subMonth(), 'ends_at' => now()->addDays(3)]);

        $this->artisan('saas:send-renewal-reminders')->assertSuccessful();

        $renewal = Payment::query()->where('is_renewal', true)->sole();
        $this->assertSame(['pending', '+966551234567'], [$renewal->status, $renewal->customer_mobile]);
        Notification::assertSentTo($member, MemberNotification::class, fn (MemberNotification $n) => $n->type === 'renewal_invoice');
    }

    public function test_auto_renew_cannot_be_switched_on_before_recurring_payments_exist(): void
    {
        $member = User::factory()->create();
        $subscription = Subscription::query()->create(['user_id' => $member->id, 'plan_id' => $this->plus->id, 'status' => 'active', 'source' => 'tuwaiqpay', 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth()]);

        $this->actingAs($member)->put(route('billing.auto-renew'), ['auto_renew' => 1])->assertSessionHas('billing-error', 'recurring_unavailable');
        $this->assertFalse($subscription->fresh()->auto_renew);

        $this->enablePayments(['payments.recurring_enabled' => true]);
        $this->actingAs($member)->put(route('billing.auto-renew'), ['auto_renew' => 1])->assertSessionHas('status', 'auto-renew-saved');
        $this->assertTrue($subscription->fresh()->auto_renew);
    }

    public function test_the_pricing_button_goes_to_checkout_only_when_online_payment_is_on(): void
    {
        $this->get(route('pricing'))->assertDontSee(route('billing.checkout', $this->plus));

        $this->enablePayments();
        $this->get(route('pricing'))->assertSee(route('billing.checkout', $this->plus));
    }

    public function test_payments_are_in_the_data_export_and_kept_when_the_account_is_deleted(): void
    {
        $member = User::factory()->create(['password' => 'Correct-Horse-9']);
        $payment = Payment::factory()->paid()->for($member)->create(['plan_id' => $this->plus->id]);

        $export = json_decode($this->actingAs($member)->get(route('account.export'))->streamedContent(), true);
        $this->assertSame($payment->reference(), $export['payments'][0]['reference']);

        $this->actingAs($member)->delete(route('profile.destroy'), ['password' => 'Correct-Horse-9']);

        $this->assertModelMissing($member);
        $this->assertNull($payment->fresh()->user_id);
        $this->assertSame('paid', $payment->fresh()->status);
    }
}
