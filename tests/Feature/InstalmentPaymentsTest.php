<?php

namespace Tests\Feature;

use App\Billing\Instalments\InstalmentTesting;
use App\Mail\RequestInvoiceMail;
use App\Models\InstalmentPayment;
use App\Models\PaymentAccount;
use App\Models\PropertyRequest;
use App\Models\RequestForm;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * Paying a request with Tabby or Tamara: the session, the payment read back and captured, second
 * payments released, refunds sent back, and test keys kept away from the live site's visitors. All
 * keys, ids and people are fictional; the providers are faked.
 */
class InstalmentPaymentsTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private const TABBY = 'https://api.tabby.sa';

    private const TAMARA = 'https://api-sandbox.tamara.co';

    private const NOTIFICATION_TOKEN = 'fixture-notification-token';

    private PropertyRequest $request;

    /** @var array<string, string> Tabby payment id => its status there */
    private array $tabby = [];

    private string $tamara = 'approved';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Notification::fake();
        Http::preventStrayRequests();
        config(['services.tabby.secret_key' => 'sk_fixture_live', 'services.tamara.api_token' => 'fixture-api-token', 'services.tamara.notification_token' => self::NOTIFICATION_TOKEN]);
        app(SettingsService::class)->update([
            'tabby.enabled' => true, 'tabby.merchant_code' => 'fixture_sa', 'tamara.enabled' => true, 'tamara.environment' => 'sandbox',
        ], User::factory()->create());
        $this->request = PropertyRequest::factory()->create(['kind' => 'valuation', 'email' => 'buyer@example.test', 'payment_status' => 'pending', 'payment_mode' => 'deposit', 'payment_amount' => 50]);
    }

    public function test_a_request_paid_with_tabby_is_captured_invoiced_and_told_to_staff(): void
    {
        $owner = $this->staff();
        $this->fakeProviders();

        $this->get($this->request->paymentUrl())->assertOk()->assertSee('data-test="pay-tabby"', false)->assertSee('data-test="pay-tamara"', false);
        $this->pay('tabby')->assertRedirect('https://checkout.tabby.sa/?fixture=pay-1');

        $payment = InstalmentPayment::query()->sole();
        Http::assertSent(fn (Request $sent) => $sent->url() === self::TABBY.'/api/v2/checkout' && isset($sent['merchant_urls'])
            && $sent->hasHeader('Authorization', 'Bearer sk_fixture_live') && $sent['merchant_code'] === 'fixture_sa'
            && $sent['payment']['amount'] === '50.00' && $sent['payment']['currency'] === 'SAR'
            && $sent['payment']['order']['reference_id'] === $payment->reference
            && $sent['payment']['order']['items'][0]['unit_price'] === '50.00');

        $this->tabby['pay-1'] = 'AUTHORIZED';
        // Tabby adds the payment's id to the address it sends the visitor back to.
        $this->get($this->backUrl($payment, 'success').'?payment_id=pay-1')->assertRedirect($this->request->paymentUrl());
        $this->postJson(route('webhooks.tabby'), ['id' => 'pay-1'])->assertOk();

        $this->request->refresh();
        $this->assertSame(['paid', '50.00', 'pay-1', 'Tabby'], [$this->request->payment_status, $this->request->paid_amount, $this->request->payment_reference, $this->request->paidInto()]);
        $this->assertNotNull($this->request->invoice_number);
        $this->assertCount(1, Http::recorded(fn (Request $sent) => str_ends_with($sent->url(), '/captures')));
        Mail::assertQueued(RequestInvoiceMail::class, fn (RequestInvoiceMail $mail) => $mail->hasTo('buyer@example.test'));
        Notification::assertSentToTimes($owner, MemberNotification::class, 1);
        $this->get($this->request->paymentUrl())->assertOk()->assertDontSee('data-test="instalments"', false);
        $this->actingAsStaff($owner)->get(route('admin.requests.show', $this->request))->assertOk()->assertSee(__('requests.manage.paid_with'));
        $this->get(route('admin.payments.index'))->assertOk()->assertSee('Tabby');
        // Staff cannot record another payment over it.
        $this->post(route('admin.requests.action', $this->request), ['action' => 'mark_paid', 'amount' => 50])->assertNotFound();
    }

    public function test_a_webhook_or_return_address_alone_never_marks_a_request_paid(): void
    {
        $this->fakeProviders();
        $this->pay('tabby');

        $this->postJson(route('webhooks.tabby'), ['id' => 'unknown', 'status' => 'authorized'])->assertNotFound();
        $this->postJson(route('webhooks.tabby'), ['id' => 'pay-1', 'status' => 'authorized'])->assertOk();
        $this->get($this->backUrl(InstalmentPayment::query()->sole(), 'success'))->assertSessionHas('instalment-message', __('requests.instalments.waiting', ['provider' => 'Tabby']));

        $this->assertSame('pending', $this->request->refresh()->payment_status);
        $this->post(route('requests.instalments.start', $this->request), ['provider' => 'tabby'])->assertForbidden();
    }

    public function test_a_payment_for_another_amount_is_not_accepted(): void
    {
        $this->fakeProviders(amount: '1.00');
        $this->pay('tabby');
        $this->tabby['pay-1'] = 'AUTHORIZED';

        $this->postJson(route('webhooks.tabby'), ['id' => 'pay-1'])->assertOk();

        $this->assertSame('pending', $this->request->refresh()->payment_status);
        $this->assertSame(['failed', 'mismatch_amount'], [InstalmentPayment::query()->sole()->status, InstalmentPayment::query()->sole()->failure_reason]);
        Http::assertNotSent(fn (Request $sent) => str_ends_with($sent->url(), '/captures'));
    }

    public function test_cancelling_leaves_the_request_to_pay_another_way_but_never_undoes_a_payment(): void
    {
        $this->fakeProviders();
        $this->pay('tabby');
        $payment = InstalmentPayment::query()->sole();
        $this->tabby['pay-1'] = 'AUTHORIZED';

        // The address says cancelled, Tabby says paid.
        $this->get($this->backUrl($payment, 'cancel'))->assertRedirect();
        $this->assertSame('paid', $this->request->refresh()->payment_status);

        $this->request = PropertyRequest::factory()->create(['payment_status' => 'pending', 'payment_mode' => 'full', 'payment_amount' => 50]);
        $this->pay('tabby');
        $this->tabby['pay-2'] = 'EXPIRED';
        $this->get($this->backUrl(InstalmentPayment::query()->latest('id')->first(), 'cancel'))->assertSessionHas('instalment-message', __('requests.instalments.cancelled'));
        $this->assertSame('pending', $this->request->refresh()->payment_status);
        $this->get($this->request->paymentUrl())->assertSee('data-test="instalments"', false)->assertSee(__('requests.instalments.cancelled'));
    }

    public function test_a_second_session_paid_as_well_is_released_not_captured(): void
    {
        $this->fakeProviders();
        $this->pay('tabby');
        $this->pay('tabby')->assertRedirect('https://checkout.tabby.sa/?fixture=pay-2');
        $this->tabby = ['pay-1' => 'AUTHORIZED', 'pay-2' => 'AUTHORIZED'];

        $this->postJson(route('webhooks.tabby'), ['id' => 'pay-2'])->assertOk();
        $this->postJson(route('webhooks.tabby'), ['id' => 'pay-1'])->assertOk();

        $this->assertSame(['cancelled', 'paid'], InstalmentPayment::query()->orderBy('id')->pluck('status')->all());
        Http::assertSent(fn (Request $sent) => str_ends_with($sent->url(), 'pay-1/close'));
        Http::assertNotSent(fn (Request $sent) => str_ends_with($sent->url(), 'pay-1/captures'));
    }

    public function test_a_payment_already_taken_for_a_waived_request_is_flagged_to_staff(): void
    {
        $this->fakeProviders();
        $this->pay('tabby');
        $this->request->update(['payment_status' => 'waived']);
        $this->tabby['pay-1'] = 'CAPTURED';

        $this->postJson(route('webhooks.tabby'), ['id' => 'pay-1'])->assertOk();

        $this->assertSame(['waived', 'duplicate'], [$this->request->refresh()->payment_status, InstalmentPayment::query()->sole()->status]);
        $this->actingAsStaff($this->staff())->get(route('admin.requests.show', $this->request))->assertOk()
            ->assertSee('Paid once more with Tabby (50')->assertDontSee('requests.manage.events.');
    }

    public function test_tamara_is_authorised_and_captured_from_its_signed_notification_only(): void
    {
        $this->fakeProviders();
        $this->pay('tamara')->assertRedirect('https://checkout-sandbox.tamara.co/fixture');
        $payment = InstalmentPayment::query()->sole();
        Http::assertSent(fn (Request $sent) => $sent->url() === self::TAMARA.'/checkout' && $sent['order_reference_id'] === $payment->reference
            && $sent['total_amount'] == ['amount' => 50, 'currency' => 'SAR'] && $sent['consumer']['phone_number'] === '+966500000001');

        $this->postJson(route('webhooks.tamara'), ['order_id' => 'tamara-1'])->assertForbidden();
        $this->postJson(route('webhooks.tamara').'?tamaraToken='.$this->jwt('another-token'), ['order_id' => 'tamara-1'])->assertForbidden();
        $this->assertSame('pending', $this->request->refresh()->payment_status);

        $this->postJson(route('webhooks.tamara').'?tamaraToken='.$this->jwt(self::NOTIFICATION_TOKEN), ['order_id' => 'tamara-1'])->assertOk();

        $this->assertSame('paid', $this->request->refresh()->payment_status);
        Http::assertSent(fn (Request $sent) => $sent->url() === self::TAMARA.'/payments/capture' && $sent['order_id'] === 'tamara-1');
        // The sandbox moves no money: no invoice, and staff read so.
        $this->assertNull($this->request->invoice_number);
        $this->assertTrue($this->request->events()->where('type', 'instalment_note')->exists());
    }

    public function test_a_refund_goes_back_through_the_provider_and_a_refused_one_records_nothing(): void
    {
        $this->fakeProviders();
        $this->pay('tabby');
        $this->tabby['pay-1'] = 'AUTHORIZED';
        $this->postJson(route('webhooks.tabby'), ['id' => 'pay-1']);
        $this->actingAsStaff($this->staff());

        $this->post(route('admin.requests.action', $this->request), ['action' => 'refund', 'amount' => 20, 'message' => 'Fixture refund'])->assertSessionHasNoErrors();
        $this->assertSame(['20.00', 'partly_refunded'], [$this->request->refresh()->refunded_amount, $this->request->payment_status]);
        Http::assertSent(fn (Request $sent) => str_ends_with($sent->url(), 'pay-1/refunds') && $sent['amount'] === '20.00');

        $this->tabby['refunds'] = 'refused';
        $this->post(route('admin.requests.action', $this->request), ['action' => 'refund', 'amount' => 30])->assertSessionHasErrors('amount');
        $this->assertSame('20.00', $this->request->refresh()->refunded_amount);
    }

    public function test_a_paid_listing_goes_up_by_itself_when_its_form_says_so(): void
    {
        RequestForm::query()->updateOrCreate(['key' => 'listing'], ['is_enabled' => true, 'auto_publish' => true, 'payment_mode' => 'full', 'payment_amount' => 50]);
        $this->fakeProviders();
        $this->post(route('requests.listing.store'), ['name' => 'Fixture Owner', 'phone' => '0551234567', 'email' => 'owner@example.test', 'purpose' => 'sale', 'type' => 'villa', 'city' => 'riyadh', 'price' => 900000])->assertSessionHasNoErrors();
        $this->request = PropertyRequest::query()->latest('id')->first();
        $this->assertSame('draft', $this->request->listedProperty->status);

        $this->pay('tabby');
        $this->tabby['pay-1'] = 'AUTHORIZED';
        $this->postJson(route('webhooks.tabby'), ['id' => 'pay-1'])->assertOk();

        $this->assertSame('available', $this->request->listedProperty->refresh()->status);
    }

    public function test_a_provider_that_would_turn_the_visitor_down_is_hidden_with_its_reason(): void
    {
        Http::fake([
            self::TABBY.'/api/v2/checkout' => Http::response(['status' => 'rejected', 'configuration' => ['products' => ['installments' => ['rejection_reason' => 'order_amount_too_low']]]]),
            // No answer: offered.
            self::TAMARA.'/pre-checkout/v1/eligibility' => Http::response([], 500),
        ]);

        $this->get($this->request->paymentUrl())->assertOk()->assertDontSee('data-test="pay-tabby"', false)
            ->assertSee(__('requests.instalments.tabby.order_amount_too_low'))->assertSee('data-test="pay-tamara"', false);
        $this->pay('tabby')->assertRedirect($this->request->paymentUrl())->assertSessionHas('instalment-message', __('requests.instalments.tabby.order_amount_too_low'));
        $this->assertSame('pending', $this->request->refresh()->payment_status);
    }

    public function test_an_email_is_asked_for_when_the_request_has_none(): void
    {
        $this->fakeProviders();
        $this->request->update(['email' => null]);

        $this->get($this->request->paymentUrl())->assertOk()->assertSee('id="instalments-email"', false);
        $this->pay('tabby')->assertSessionHasErrors('email');
        $this->pay('tabby', ['email' => 'late@example.test'])->assertRedirect('https://checkout.tabby.sa/?fixture=pay-1');
        $this->assertSame('late@example.test', $this->request->refresh()->email);
    }

    public function test_a_receipt_is_not_needed_when_the_payment_just_came_through(): void
    {
        $this->fakeProviders();
        $this->pay('tabby');
        $this->tabby['pay-1'] = 'AUTHORIZED';

        $this->post($this->request->receiptUrl(), ['payment_account_id' => PaymentAccount::factory()->create()->id, 'receipt' => UploadedFile::fake()->image('receipt.jpg')])->assertRedirect($this->request->paymentUrl());

        $this->assertSame(['paid', null], [$this->request->refresh()->payment_status, $this->request->receipt_path]);
    }

    public function test_test_keys_on_the_live_site_are_offered_only_through_the_testing_link(): void
    {
        $this->fakeProviders();
        config(['services.tabby.secret_key' => 'sk_test_fixture']);
        $this->app['env'] = 'production';

        $this->get($this->request->paymentUrl())->assertOk()->assertDontSee('data-test="instalments"', false);
        $this->get(route('requests.instalments.test', 'wrong'))->assertNotFound();
        $this->get(app(InstalmentTesting::class)->link())->assertRedirect(route('requests.valuation'));
        $this->get($this->request->paymentUrl())->assertSee('data-test="pay-tabby"', false)->assertSee('data-test="pay-tamara"', false);
    }

    public function test_the_scheduled_check_finds_a_payment_whose_webhook_was_missed_and_closes_old_ones(): void
    {
        $this->fakeProviders();
        $this->pay('tabby');
        $this->tabby['pay-1'] = 'AUTHORIZED';
        $old = InstalmentPayment::query()->create(['provider' => 'tabby', 'status' => 'pending', 'amount' => 50, 'currency' => 'SAR', 'reference' => 'R-old', 'token' => 'old', 'transaction_id' => 'pay-old']);
        $old->forceFill(['created_at' => now()->subDays(2)])->save();

        $this->artisan('requests:check-instalments')->assertSuccessful();

        $this->assertSame(['paid', 'expired'], [$this->request->refresh()->payment_status, $old->refresh()->status]);
    }

    public function test_staff_set_the_providers_up_and_their_messages_show_with_the_public_keys(): void
    {
        $this->fakeProviders();
        Http::fake([self::TABBY.'/api/v1/webhooks' => Http::response(['url' => 'fixture'])]);
        $this->actingAsStaff($this->staff());
        $this->put(route('admin.integrations.instalments', 'tabby'), ['enabled' => 1, 'merchant_code' => 'fixture_sa', 'public_key' => 'sk_not_public'])->assertSessionHasErrorsIn('tabby', 'public_key');
        $this->put(route('admin.integrations.instalments', 'tabby'), ['enabled' => 1, 'merchant_code' => 'fixture_sa', 'public_key' => 'pk_fixture'])->assertSessionHasNoErrors();
        $this->put(route('admin.integrations.instalments', 'tamara'), ['enabled' => 1, 'environment' => 'sandbox', 'public_key' => 'fixture-public'])->assertSessionHasNoErrors();
        $this->post(route('admin.integrations.instalments-webhook', 'tabby'))->assertSessionHas('status', 'tabby-webhook-ok');
        $this->get(route('admin.integrations.index'))->assertOk()->assertSee('pk_fixture')->assertSee(app(InstalmentTesting::class)->link())->assertDontSee('sk_fixture_live');
        auth()->logout();

        $this->get(route('requests.valuation'))->assertOk()->assertSee('tabby-promo.js', false)->assertSee('images/payments/tamara.svg', false);
        $this->get($this->request->paymentUrl())->assertOk()->assertSee('tabby-card.js', false)->assertSee('data-public-key="fixture-public"', false)->assertDontSee('sk_fixture_live', false);
    }

    /** @param array<string, string> $data */
    private function pay(string $provider, array $data = []): TestResponse
    {
        return $this->post($this->request->instalmentsUrl(), ['provider' => $provider, ...$data]);
    }

    private function backUrl(InstalmentPayment $payment, string $result): string
    {
        return route('requests.instalments.back', ['token' => $payment->token, 'result' => $result]);
    }

    /** Both providers answering as $this->tabby and $this->tamara say at the time. */
    private function fakeProviders(string $amount = '50.00'): void
    {
        $sessions = 0;
        Http::fake([
            self::TABBY.'/api/v2/checkout' => function (Request $sent) use (&$sessions) {
                if (! isset($sent['merchant_urls'])) {
                    return Http::response(['status' => 'created']);
                }
                $id = 'pay-'.(++$sessions);
                $this->tabby[$id] = 'CREATED';

                return Http::response(['id' => 'session-'.$sessions, 'status' => 'created', 'payment' => ['id' => $id],
                    'configuration' => ['available_products' => ['installments' => [['web_url' => 'https://checkout.tabby.sa/?fixture='.$id]]]]]);
            },
            self::TABBY.'/api/v2/payments/*' => function (Request $sent) use ($amount) {
                preg_match('~/payments/([^/]+)(?:/(\w+))?$~', $sent->url(), $match);
                if (($match[2] ?? '') === 'refunds' && isset($this->tabby['refunds'])) {
                    return Http::response(['error' => 'fixture'], 400);
                }
                $status = match ($match[2] ?? '') {
                    'captures' => $this->tabby[$match[1]] = 'CAPTURED',
                    'close' => $this->tabby[$match[1]] = 'CLOSED',
                    default => $this->tabby[$match[1]],
                };

                return Http::response([
                    'id' => $match[1], 'status' => $status === 'CAPTURED' ? 'CLOSED' : $status, 'amount' => $amount, 'currency' => 'SAR',
                    'order' => ['reference_id' => InstalmentPayment::query()->where('transaction_id', $match[1])->value('reference')],
                    'captures' => $status === 'CAPTURED' ? [['id' => 'capture-1', 'amount' => $amount]] : [], 'refunds' => [],
                ]);
            },
            self::TAMARA.'/pre-checkout/v1/eligibility' => Http::response(['is_eligible' => true]),
            self::TAMARA.'/checkout' => Http::response(['order_id' => 'tamara-1', 'checkout_id' => 'checkout-1', 'checkout_url' => 'https://checkout-sandbox.tamara.co/fixture']),
            self::TAMARA.'/orders/tamara-1' => fn () => Http::response(['order_id' => 'tamara-1', 'status' => $this->tamara, 'order_reference_id' => InstalmentPayment::query()->where('provider', 'tamara')->value('reference'), 'total_amount' => ['amount' => 50, 'currency' => 'SAR']]),
            self::TAMARA.'/orders/tamara-1/authorise' => Http::response(['status' => 'authorised']),
            self::TAMARA.'/payments/capture' => Http::response(['status' => 'fully_captured']),
        ]);
    }

    /** A notification token as Tamara signs it (HS256). */
    private function jwt(string $secret): string
    {
        $encode = fn (string $part) => rtrim(strtr(base64_encode($part), '+/', '-_'), '=');
        $unsigned = $encode((string) json_encode(['typ' => 'JWT', 'alg' => 'HS256'])).'.'.$encode((string) json_encode(['exp' => now()->addMinutes(15)->getTimestamp()]));

        return $unsigned.'.'.$encode(hash_hmac('sha256', $unsigned, $secret, true));
    }
}
