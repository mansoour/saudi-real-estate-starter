<?php

namespace Tests\Feature;

use App\Billing\Payments\PaymentMethods;
use App\Billing\Payments\PaymobClient;
use App\Models\AuditLog;
use App\Models\CancellationRequest;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Settings\SettingsService;
use App\Store\Orders\OrderManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * Paymob as the online payment in use: an intention and Paymob's Unified Checkout at checkout,
 * the plan started only by a transaction callback our HMAC secret signs and that matches the
 * payment, Tuwaiq Pay kept but switched off. All keys and data are fictional.
 */
class PaymobTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private const API = 'https://ksa.paymob.com';

    private const HMAC_SECRET = 'fixture-hmac-secret';

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->plan = Plan::query()->where('code', 'pro')->firstOrFail();
        $this->plan->update(['prices' => ['month' => ['price' => 39, 'active' => true]], 'discount' => null, 'on_sale' => true, 'is_public' => true, 'currency' => 'SAR']);
        config([
            'services.paymob.base_url' => self::API,
            'services.paymob.secret_key' => 'sk_test_fixture',
            'services.paymob.public_key' => 'pk_test_fixture',
            'services.paymob.hmac_secret' => self::HMAC_SECRET,
        ]);
        app(SettingsService::class)->update([
            'payments.provider' => 'paymob', 'paymob.enabled' => true, 'paymob.card_integration_id' => '4097558',
            'payments.methods_enabled' => ['mada', 'visa', 'mastercard', 'apple_pay'],
        ], User::factory()->create());
        Http::fake([self::API.'/v1/intention/' => Http::response(['id' => 'pi_test_1', 'client_secret' => 'csk_test_fixture', 'intention_order_id' => 217503754], 201)]);
    }

    /** @return array<string, mixed> a transaction as Paymob sends it (fictional) */
    private function transaction(Payment $payment, array $changes = []): array
    {
        return array_replace_recursive([
            'id' => 192036465, 'amount_cents' => 3900, 'created_at' => '2026-11-22T11:33:44.592345', 'currency' => 'SAR',
            'error_occured' => false, 'has_parent_transaction' => false, 'integration_id' => 4097558, 'is_3d_secure' => true,
            'is_auth' => false, 'is_capture' => false, 'is_refunded' => false, 'is_standalone_payment' => true, 'is_voided' => false,
            'order' => ['id' => 217503754, 'merchant_order_id' => $payment->merchant_transaction_id], 'owner' => 302852, 'pending' => false,
            'source_data' => ['pan' => '2346', 'sub_type' => 'MADA', 'type' => 'card'], 'success' => true,
        ], $changes);
    }

    private function sendCallback(array $transaction, ?string $hmac = null)
    {
        $hmac ??= PaymobClient::hmac($transaction, self::HMAC_SECRET);

        return $this->postJson(route('webhooks.paymob').'?hmac='.$hmac, ['type' => 'TRANSACTION', 'obj' => $transaction]);
    }

    private function checkout(User $member): Payment
    {
        $this->actingAs($member)->post(route('billing.pay', $this->plan), ['period' => 'month', 'mobile' => '0551234567', 'accept' => '1']);

        return Payment::query()->sole();
    }

    public function test_checkout_creates_a_paymob_intention_and_sends_the_member_to_its_page(): void
    {
        $payment = $this->checkout(User::factory()->create());

        $this->assertSame(['paymob', 'pending', '217503754'], [$payment->provider, $payment->status, $payment->bill_id]);
        $this->assertSame(self::API.'/unifiedcheckout/?publicKey=pk_test_fixture&clientSecret=csk_test_fixture', $payment->payment_link);
        Http::assertSent(fn (Request $request) => $request->url() === self::API.'/v1/intention/'
            && $request->hasHeader('Authorization', 'Token sk_test_fixture')
            && $request['amount'] === 3900 && $request['currency'] === 'SAR' && $request['payment_methods'] === [4097558]
            && $request['billing_data']['phone_number'] === '+966551234567'
            && $request['special_reference'] === $payment->merchant_transaction_id
            && $request['notification_url'] === route('webhooks.paymob')
            && $request['redirection_url'] === route('billing.payment', $payment));
    }

    public function test_a_signed_matching_callback_starts_the_plan_once(): void
    {
        $member = User::factory()->create();
        $payment = $this->checkout($member);
        Notification::fake();

        $this->sendCallback($this->transaction($payment))->assertOk();
        $this->sendCallback($this->transaction($payment))->assertOk();

        $payment->refresh();
        $this->assertSame([Payment::PAID, '192036465', 'MADA'], [$payment->status, $payment->transaction_id, $payment->payment_method]);
        $this->assertSame('paymob', Subscription::query()->where('user_id', $member->id)->sole()->source);
        // One confirmation, by email too (payments are always emailed), with the invoice.
        Notification::assertSentToTimes($member, MemberNotification::class, 1);
        Notification::assertSentTo($member, MemberNotification::class, fn (MemberNotification $n) => $n->type === 'payment_received' && in_array('mail', $n->via($member), true));
    }

    public function test_unsigned_failed_or_mismatched_callbacks_start_nothing(): void
    {
        $member = User::factory()->create();
        $payment = $this->checkout($member);

        // Not signed with our secret.
        $this->sendCallback($this->transaction($payment), str_repeat('0', 128))->assertForbidden();
        // A declined try leaves the payment open to try again.
        $this->sendCallback($this->transaction($payment, ['success' => false]))->assertOk();
        $this->assertSame(Payment::PENDING, $payment->refresh()->status);
        // Signed, but for another amount: refused.
        $this->sendCallback($this->transaction($payment, ['amount_cents' => 100]))->assertOk();
        $this->assertSame([Payment::FAILED, 'mismatch_amount'], [$payment->refresh()->status, $payment->failure_reason]);
        $this->assertSame(0, Subscription::query()->where('user_id', $member->id)->count());
    }

    public function test_the_hmac_joins_paymobs_twenty_fields_in_order(): void
    {
        // Paymob's documented sample: its fields joined as Paymob lists them.
        $sample = [
            'amount_cents' => 100000, 'created_at' => '2024-06-13T11:33:44.592345', 'currency' => 'EGP', 'error_occured' => false,
            'has_parent_transaction' => false, 'id' => 192036465, 'integration_id' => 4097558, 'is_3d_secure' => true, 'is_auth' => false,
            'is_capture' => false, 'is_refunded' => false, 'is_standalone_payment' => true, 'is_voided' => false, 'order' => ['id' => 217503754],
            'owner' => 302852, 'pending' => false, 'source_data' => ['pan' => '2346', 'sub_type' => 'MasterCard', 'type' => 'card'], 'success' => true,
        ];
        $joined = '1000002024-06-13T11:33:44.592345EGPfalsefalse1920364654097558truefalsefalsefalsetruefalse217503754302852false2346MasterCardcardtrue';

        $this->assertSame(hash_hmac('sha512', $joined, 'any-secret'), PaymobClient::hmac($sample, 'any-secret'));
    }

    public function test_apple_pay_is_offered_only_with_its_integration_and_tuwaiq_pay_stays_off(): void
    {
        $methods = app(PaymentMethods::class);
        $this->assertTrue($methods->available('mada'));
        $this->assertFalse($methods->available('apple_pay'));

        app(SettingsService::class)->update(['paymob.applepay_integration_id' => '5100200'], User::factory()->create());
        $this->assertTrue($methods->available('apple_pay'));

        // Switching to Tuwaiq Pay (not set up here) takes online payment off.
        app(SettingsService::class)->update(['payments.provider' => 'tuwaiqpay'], User::factory()->create());
        $this->assertFalse($methods->available('mada'));
    }

    private function paid(User $member): Payment
    {
        $payment = $this->checkout($member);
        $this->sendCallback($this->transaction($payment))->assertOk();

        return $payment->refresh();
    }

    public function test_the_payment_page_shows_paymobs_form_inside_it_for_an_hour_with_paymobs_page_as_the_fallback(): void
    {
        $member = User::factory()->create();
        $payment = $this->checkout($member);

        $page = $this->actingAs($member)->get(route('billing.payment', $payment))->assertOk()
            ->assertSee('data-test="paymob-pixel"', false)->assertSee(PaymobClient::PIXEL_SCRIPT, false)
            ->assertSee('csk_test_fixture')->assertSee('pk_test_fixture')
            ->assertSee('data-test="pay-link"', false);
        $this->assertDoesNotMatchRegularExpression('/(?<![a-z])sk_test_fixture/', $page->getContent(), 'the secret key never reaches the browser');

        // An hour on, the client secret has expired: Paymob's own page.
        $this->travel(56)->minutes();
        $this->get(route('billing.payment', $payment))->assertOk()->assertDontSee('data-test="paymob-pixel"', false)->assertSee('data-test="pay-link"', false);
        $this->travelBack();

        app(SettingsService::class)->update(['paymob.embedded' => false], User::factory()->create());
        $this->get(route('billing.payment', $payment))->assertOk()->assertDontSee('data-test="paymob-pixel"', false);
    }

    public function test_staff_send_a_refund_back_through_paymob_and_nothing_is_recorded_when_paymob_refuses(): void
    {
        $owner = $this->staff('owner');
        $member = User::factory()->create();
        $payment = $this->paid($member);
        Http::fake([self::API.'/api/acceptance/void_refund/refund' => Http::sequence()
            ->push(['message' => 'Requested Refund Amount is greater than the maximum refund amount permissible.'], 400)
            ->push(['id' => 555001, 'success' => false, 'data' => ['message' => 'Declined']])
            ->push(['id' => 555002, 'success' => true, 'is_refund' => true, 'amount_cents' => 3900])]);

        $this->actingAsStaff($owner)->get(route('admin.payments.show', $payment))->assertOk()->assertSee('data-test="refund-send-back"', false);
        // Paymob's own message reaches staff; nothing is recorded.
        $this->post(route('admin.payments.refund', $payment), ['send_back' => '1', 'end_plan' => '1'])->assertSessionHasErrors('refund_note');
        $this->assertStringContainsString('greater than the maximum refund amount', session('errors')->first('refund_note'));
        $this->post(route('admin.payments.refund', $payment), ['send_back' => '1', 'end_plan' => '1'])->assertSessionHasErrors('refund_note');
        $this->assertSame(Payment::PAID, $payment->fresh()->status);

        $this->post(route('admin.payments.refund', $payment), ['send_back' => '1', 'end_plan' => '1'])->assertSessionHasNoErrors();

        $payment->refresh();
        $this->assertSame('refunded', $payment->status);
        $this->assertStringContainsString('555002', (string) $payment->refund_note);
        Http::assertSent(fn (Request $request) => $request->url() === self::API.'/api/acceptance/void_refund/refund'
            && $request->hasHeader('Authorization', 'Token sk_test_fixture')
            && $request['transaction_id'] === '192036465' && $request['amount_cents'] === '3900' && ! isset($request['auth_token']));
    }

    public function test_a_refund_request_is_answered_with_the_money_sent_back_through_paymob(): void
    {
        $member = User::factory()->create();
        $payment = $this->paid($member);
        $request = CancellationRequest::query()->create(['user_id' => $member->id, 'subscription_id' => $payment->subscription_id, 'payment_id' => $payment->id, 'reason' => 'too_expensive', 'status' => CancellationRequest::OPEN]);
        Http::fake([self::API.'/api/acceptance/void_refund/refund' => Http::response(['id' => 777001, 'success' => true, 'is_refund' => true])]);

        $this->actingAsStaff($this->staff('owner'))->get(route('admin.cancellations.show', $request))->assertOk()->assertSee('data-test="refund-send-back"', false);
        $this->post(route('admin.cancellations.handle', $request), ['outcome' => CancellationRequest::REFUNDED, 'send_back' => '1'])->assertSessionHasNoErrors();

        $this->assertSame([CancellationRequest::REFUNDED, 'refunded'], [$request->fresh()->status, $payment->fresh()->status]);
        $this->assertStringContainsString('777001', (string) $payment->fresh()->refund_note);
    }

    public function test_an_order_refund_paymob_sent_back_stays_on_record_when_saving_the_order_fails(): void
    {
        $owner = $this->staff('owner');
        $order = Order::factory()->create(['total' => 39, 'subtotal' => 39]);
        $payment = $this->paid(User::factory()->create());
        $payment->update(['order_id' => $order->id]);
        Http::fake([self::API.'/api/acceptance/void_refund/refund' => Http::response(['id' => 888001, 'success' => true, 'is_refund' => true])]);
        Order::updating(fn () => throw new RuntimeException('The database went away.'));

        try {
            app(OrderManager::class)->refund($order, 39, [], 'Fixture refund', $owner, sendBack: true);
            $this->fail('Saving the order should have failed.');
        } catch (RuntimeException) {
        }

        $this->assertSame('0.00', $order->fresh()->refunded_amount);
        $entry = AuditLog::query()->where('action', 'payments.refund_sent')->sole();
        $this->assertSame(['888001', $order->number], [$entry->metadata['refund_transaction'], $entry->metadata['order']]);
    }

    public function test_apple_pay_goes_with_every_payment_and_its_domain_file_is_served_once_uploaded(): void
    {
        app(SettingsService::class)->update(['paymob.applepay_integration_id' => '4097600'], User::factory()->create());
        $this->checkout(User::factory()->create());
        Http::assertSent(fn (Request $request) => $request->url() === self::API.'/v1/intention/' && $request['payment_methods'] === [4097558, 4097600]);

        $this->get('/.well-known/apple-developer-merchantid-domain-association')->assertNotFound();
        $this->actingAsStaff($this->staff('owner'))->put(route('admin.integrations.paymob'), [
            'enabled' => '1', 'embedded' => '1', 'provider' => 'paymob', 'card_integration_id' => '4097558', 'applepay_integration_id' => '4097600',
            'apple_domain_file' => UploadedFile::fake()->createWithContent('apple-developer-merchantid-domain-association', "7B227073704964223A2246697874757265227D\n"),
        ])->assertRedirect();
        $this->assertFalse(session('errors')?->getBag('paymob')->any() ?? false);
        $this->get('/.well-known/apple-developer-merchantid-domain-association')->assertOk()->assertSee('7B227073704964223A2246697874757265227D');

        $this->put(route('admin.integrations.paymob'), [
            'enabled' => '1', 'provider' => 'paymob', 'card_integration_id' => '4097558',
            'apple_domain_file' => UploadedFile::fake()->createWithContent('file.bin', "\x00\x01binary"),
        ])->assertSessionHasErrorsIn('paymob', 'apple_domain_file');
    }
}
