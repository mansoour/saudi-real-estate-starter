<?php

namespace Tests\Feature;

use App\Billing\Payments\PaymentMethods;
use App\Billing\Payments\PaymobClient;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Settings\SettingsService;
use App\Store\Orders\OrderManager;
use App\Store\Orders\OrderPayments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * Paymob as the online payment in use: an intention and Paymob's Unified Checkout for a shop
 * order, the order marked paid only by a transaction callback our HMAC secret signs and that
 * matches the payment, Tuwaiq Pay kept but switched off. All keys and data are fictional.
 */
class PaymobTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private const API = 'https://ksa.paymob.com';

    private const HMAC_SECRET = 'fixture-hmac-secret';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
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

    /** A shop order of SAR 39 waiting to be paid online, and its Paymob payment. */
    private function checkout(?User $member = null): Payment
    {
        $order = Order::factory()->create([
            'user_id' => ($member ?? User::factory()->create())->id, 'status' => Order::PENDING, 'payment_status' => 'unpaid', 'payment_method' => 'online',
            'total' => 39, 'subtotal' => 39, 'paid_at' => null, 'customer_phone' => '+966551234567',
        ]);

        return app(OrderPayments::class)->online($order);
    }

    public function test_checkout_creates_a_paymob_intention_and_sends_the_customer_to_its_page(): void
    {
        $payment = $this->checkout();

        $this->assertSame(['paymob', 'pending', '217503754'], [$payment->provider, $payment->status, $payment->bill_id]);
        $this->assertSame(self::API.'/unifiedcheckout/?publicKey=pk_test_fixture&clientSecret=csk_test_fixture', $payment->payment_link);
        Http::assertSent(fn (Request $request) => $request->url() === self::API.'/v1/intention/'
            && $request->hasHeader('Authorization', 'Token sk_test_fixture')
            && $request['amount'] === 3900 && $request['currency'] === 'SAR' && $request['payment_methods'] === [4097558]
            && $request['billing_data']['phone_number'] === '+966551234567'
            && $request['special_reference'] === $payment->merchant_transaction_id
            && $request['notification_url'] === route('webhooks.paymob')
            && $request['redirection_url'] === route('orders.paid', ['order' => $payment->order->number, 'key' => $payment->order->access_token]));
    }

    public function test_a_signed_matching_callback_marks_the_order_paid_once(): void
    {
        $payment = $this->checkout();

        $this->sendCallback($this->transaction($payment))->assertOk();
        $this->sendCallback($this->transaction($payment))->assertOk();

        $payment->refresh();
        $this->assertSame([Payment::PAID, '192036465', 'MADA'], [$payment->status, $payment->transaction_id, $payment->payment_method]);
        $this->assertSame('paid', $payment->order->fresh()->payment_status);
    }

    public function test_unsigned_failed_or_mismatched_callbacks_pay_nothing(): void
    {
        $payment = $this->checkout();

        // Not signed with our secret.
        $this->sendCallback($this->transaction($payment), str_repeat('0', 128))->assertForbidden();
        // A declined try leaves the payment open to try again.
        $this->sendCallback($this->transaction($payment, ['success' => false]))->assertOk();
        $this->assertSame(Payment::PENDING, $payment->refresh()->status);
        // Signed, but for another amount: refused.
        $this->sendCallback($this->transaction($payment, ['amount_cents' => 100]))->assertOk();
        $this->assertSame([Payment::FAILED, 'mismatch_amount'], [$payment->refresh()->status, $payment->failure_reason]);
        $this->assertSame('unpaid', $payment->order->fresh()->payment_status);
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

    private function paid(?User $member = null): Payment
    {
        $payment = $this->checkout($member);
        $this->sendCallback($this->transaction($payment))->assertOk();

        return $payment->refresh();
    }

    public function test_an_order_refund_paymob_sent_back_stays_on_record_when_saving_the_order_fails(): void
    {
        $owner = $this->staff('owner');
        $payment = $this->paid();
        $order = $payment->order->fresh();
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
        $this->checkout();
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
