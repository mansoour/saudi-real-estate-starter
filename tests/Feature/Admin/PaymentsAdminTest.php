<?php

namespace Tests\Feature\Admin;

use App\Models\Payment;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class PaymentsAdminTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private const API = 'https://onboarding-uat.tuwaiqpay.com.sa/api/v1';

    public function test_staff_with_billing_access_see_payments_and_takings(): void
    {
        $owner = $this->staff('owner');
        $payment = Payment::factory()->paid()->create(['customer_name' => 'Fixture Payer', 'customer_email' => 'payer@example.test']);

        $this->actingAsStaff($owner)->get(route('admin.payments.index'))->assertOk()->assertSee('Fixture Payer')->assertSee($payment->reference());
        $this->actingAsStaff($owner)->get(route('admin.payments.index', ['search' => $payment->reference()]))->assertSee('Fixture Payer');
        $this->actingAsStaff($owner)->get(route('admin.payments.index', ['status' => 'failed']))->assertDontSee('Fixture Payer');
        $this->actingAsStaff($owner)->get(route('admin.payments.show', $payment))->assertOk()->assertSee($payment->transaction_id);
    }

    public function test_staff_without_billing_access_are_refused(): void
    {
        $support = $this->staff('support');
        $payment = Payment::factory()->paid()->create();

        $this->actingAsStaff($support)->get(route('admin.payments.index'))->assertForbidden();
        $this->actingAsStaff($support)->post(route('admin.payments.check', $payment))->assertForbidden();
    }

    public function test_payment_options_are_saved_from_integrations(): void
    {
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->put(route('admin.integrations.payments'), [
            'enabled' => '1', 'environment' => 'production', 'username_type' => 'EMAIL', 'methods' => ['MADA', 'APPLE_PAY'],
            'bill_days' => 3, 'include_vat' => '0',
        ])->assertSessionHas('status', 'payments-saved');

        $settings = app(SettingsService::class);
        $this->assertSame([true, 'production', 'EMAIL', 'MADA,APPLE_PAY', 3], [
            $settings->get('payments.enabled'), $settings->get('payments.environment'), $settings->get('payments.username_type'), $settings->get('payments.methods'), $settings->get('payments.bill_days'),
        ]);

        $this->actingAsStaff($owner)->put(route('admin.integrations.payments'), ['environment' => 'live', 'username_type' => 'MOBILE', 'methods' => ['CASH'], 'bill_days' => 0])
            ->assertSessionHasErrorsIn('payments', ['environment', 'methods.0', 'bill_days']);
    }

    public function test_the_webhook_address_is_shown_once_and_then_only_masked(): void
    {
        $owner = $this->staff('owner');

        $response = $this->actingAsStaff($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('admin.integrations.payments-webhook'))->assertSessionHas('status', 'payments-webhook-created');

        $url = $response->getSession()->get('payments-webhook-url');
        $token = (string) config('services.tuwaiqpay.webhook_token');
        $this->assertSame(48, strlen($token));
        $this->assertSame(route('webhooks.tuwaiqpay', $token), $url);
        $this->actingAsStaff($owner)->get(route('admin.integrations.index'))->assertOk()->assertSee($url);
        $this->actingAsStaff($owner)->get(route('admin.integrations.index'))->assertOk()->assertDontSee($token);
    }

    public function test_the_connection_test_explains_why_sign_in_failed(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::API.'/auth/authenticate' => Http::response(['message' => 'Forbidden'], 403)]);
        config(['services.tuwaiqpay.username' => '+966500000001', 'services.tuwaiqpay.password' => 'test-only-password']);

        $this->actingAsStaff($this->staff('owner'))->post(route('admin.integrations.payments-test'))
            ->assertSessionHas('status', 'payments-test-failed')
            ->assertSessionHas('payments-reason', 'api_not_enabled');
        $this->assertDatabaseHas('audit_logs', ['action' => 'integrations.payments_test', 'result' => 'failure']);
    }

    public function test_tuwaiq_pay_login_is_entered_as_masked_secrets(): void
    {
        config(['services.tuwaiqpay.password' => 'test-only-password-1234']);

        $this->actingAsStaff($this->staff('owner'))->get(route('admin.integrations.index'))->assertOk()
            ->assertSee(__('admin.integrations.payments.title'))
            ->assertSee('••••1234')
            ->assertDontSee('test-only-password-1234');
    }
}
