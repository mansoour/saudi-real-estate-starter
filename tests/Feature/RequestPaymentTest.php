<?php

namespace Tests\Feature;

use App\Mail\RequestInvoiceMail;
use App\Models\PaymentAccount;
use App\Models\PropertyRequest;
use App\Models\User;
use App\Settings\SettingsService;
use App\Support\UploadStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * Paying a request by bank or wallet transfer: a valuation's 50 SAR deposit on a 2,000 SAR price,
 * the office's accounts on the payment page, the receipt the visitor uploads, and staff confirming
 * it or asking for another. Fictional people and accounts.
 */
class RequestPaymentTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    /** @return array<string, string> */
    private function valuation(): array
    {
        return ['name' => 'Fixture Visitor', 'phone' => '0551234567', 'email' => 'visitor@example.test', 'type' => 'villa', 'city' => 'riyadh', 'reason' => 'sale', 'area' => '600'];
    }

    public function test_a_valuation_asks_for_a_deposit_on_its_full_price_and_lists_the_accounts_to_pay_into(): void
    {
        PaymentAccount::factory()->create(['provider' => 'alrajhi', 'iban' => 'SA0000000000000000000001', 'account_number' => '000111222']);
        PaymentAccount::factory()->create(['kind' => 'wallet', 'provider' => 'stcpay', 'iban' => null, 'phone' => '0500000001']);
        PaymentAccount::factory()->create(['provider' => 'riyad', 'is_active' => false]);

        $this->get(route('requests.valuation'))->assertOk()->assertSee('data-test="pricing-due"', false)->assertSee('2,000')->assertSee('1,950')
            ->assertSee(asset('images/banks/alrajhi.svg'), false);
        $response = $this->post(route('requests.valuation.store'), $this->valuation())->assertSessionHasNoErrors();
        $request = PropertyRequest::query()->sole();

        $this->assertSame(['pending', 'deposit', '50.00', '2000.00'], [$request->payment_status, $request->payment_mode, $request->payment_amount, $request->payment_total]);
        $response->assertRedirect($request->paymentUrl());
        $this->get($request->paymentUrl())->assertOk()
            ->assertSee('data-test="payment-account-alrajhi"', false)->assertSee('SA0000000000000000000001')->assertSee(asset('images/banks/alrajhi.svg'), false)
            ->assertSee('data-test="payment-account-stcpay"', false)->assertSee('0500000001')->assertSee(asset('images/wallets/stcpay.webp'), false)
            ->assertDontSee('data-test="payment-account-riyad"', false)->assertSee('data-test="payment-total"', false);
    }

    public function test_a_paid_form_shows_its_price_beside_it_with_the_one_button_and_a_free_one_keeps_its_own(): void
    {
        $this->get(route('requests.valuation'))->assertOk()
            ->assertSee('data-test="request-pricing"', false)->assertSee('form="request-form"', false)->assertSee('data-test="pricing-submit"', false)
            ->assertDontSee('data-test="request-submit"', false)->assertDontSee('data-test="request-cost"', false);
        $this->get(route('requests.wanted'))->assertOk()->assertSee('data-test="request-submit"', false)->assertDontSee('data-test="request-pricing"', false);
    }

    public function test_staff_see_every_payment_with_receipts_first_and_members_see_their_own_in_the_app(): void
    {
        $member = User::factory()->create();
        $account = PaymentAccount::factory()->create(['provider' => 'alrajhi']);
        $review = PropertyRequest::factory()->create(['user_id' => $member->id, 'name' => 'Fixture Payer', 'payment_status' => 'review', 'payment_mode' => 'deposit', 'payment_amount' => 50, 'payment_account_id' => $account->id]);
        $paid = PropertyRequest::factory()->create(['name' => 'Fixture Other', 'payment_status' => 'paid', 'payment_mode' => 'full', 'payment_amount' => 100, 'paid_amount' => 100, 'paid_at' => now()]);
        PropertyRequest::factory()->create(['name' => 'Fixture Free']);

        // Admin > Payments: requests that cost something, receipts to check first, filtered by status; staff who handle requests only.
        $this->actingAsStaff($this->staff('property_manager'))->get(route('admin.payments.index'))->assertOk()
            ->assertSeeInOrder(['data-test="payment-row-'.$review->id.'"', 'data-test="payment-row-'.$paid->id.'"'], false)
            ->assertDontSee('Fixture Free')->assertSee(__('partners.methods.alrajhi'));
        $this->get(route('admin.payments.index', ['status' => 'paid']))->assertSee('Fixture Other')->assertDontSee('Fixture Payer');
        $this->actingAsStaff($this->staff('translator'))->get(route('admin.payments.index'))->assertForbidden();

        // The member's own payments in the app, with the payment page while a receipt is being checked.
        auth()->logout();
        Sanctum::actingAs($member);
        $payments = $this->getJson(route('api.v1.payments.index'))->assertOk()->json('data');
        $this->assertCount(1, $payments);
        $this->assertSame([$review->reference(), 'review', __('partners.methods.alrajhi')], [$payments[0]['reference'], $payments[0]['status'], $payments[0]['paid_into']]);
        $this->assertNotNull($payments[0]['url']);
    }

    public function test_switching_language_on_the_payment_page_keeps_its_signed_address(): void
    {
        $this->post(route('requests.valuation.store'), $this->valuation());
        $url = PropertyRequest::query()->sole()->paymentUrl();

        $this->from($url)->post(route('locale.update'), ['locale' => 'ar'])->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee(__('requests.payment.title', [], 'ar'));
    }

    public function test_a_confirmed_payment_gets_an_invoice_emailed_to_the_member_and_the_office_as_a_pdf(): void
    {
        Mail::fake();
        app(SettingsService::class)->update(['contact.email' => 'office@example.test'], $this->staff());
        $this->post(route('requests.valuation.store'), [...$this->valuation(), 'email' => 'payer@example.test']);
        $request = PropertyRequest::query()->sole();
        $staff = $this->staff();

        $this->actingAsStaff($staff)->post(route('admin.requests.action', $request), ['action' => 'mark_paid', 'amount' => '50'])->assertRedirect();
        $request->refresh();
        $this->assertSame('INV-'.now(config('saas.business_timezone'))->year.'-0001', $request->invoice_number);
        Mail::assertQueued(RequestInvoiceMail::class, fn (RequestInvoiceMail $mail) => $mail->hasTo('payer@example.test') && ! $mail->forOffice);
        Mail::assertQueued(RequestInvoiceMail::class, fn (RequestInvoiceMail $mail) => $mail->hasTo('office@example.test') && $mail->forOffice);

        // Staff open it, save it and email it again; the number never changes.
        $this->get(route('admin.requests.show', $request))->assertSee('data-test="request-invoice"', false)->assertSee($request->invoice_number);
        $this->post(route('admin.requests.invoice.resend', $request))->assertRedirect();
        Mail::assertQueued(RequestInvoiceMail::class, 4);
        auth()->logout();

        // Only through its signed link: a PDF, in either language, to open or save.
        $this->get(route('invoices.show', $request))->assertForbidden();
        $pdf = $this->get($request->invoiceUrl(false, 'en'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringStartsWith('attachment', (string) $this->get($request->invoiceUrl(true, 'ar'))->assertOk()->headers->get('Content-Disposition'));

        // A second confirmed payment takes the next number.
        $this->post(route('requests.valuation.store'), $this->valuation());
        $second = PropertyRequest::query()->latest('id')->first();
        $this->actingAsStaff($staff)->post(route('admin.requests.action', $second), ['action' => 'mark_paid', 'amount' => '50']);
        $this->assertStringEndsWith('-0002', (string) $second->fresh()->invoice_number);
    }

    public function test_the_receipt_waits_for_staff_who_confirm_it_or_ask_for_another(): void
    {
        Storage::fake(UploadStorage::DISK);
        $account = PaymentAccount::factory()->create(['provider' => 'alrajhi']);
        $this->post(route('requests.valuation.store'), $this->valuation());
        $request = PropertyRequest::query()->sole();

        // Only through the signed link, into an active account, with a picture or a PDF.
        $this->post(route('requests.payment.receipt', $request), ['payment_account_id' => $account->id, 'receipt' => UploadedFile::fake()->image('receipt.jpg')])->assertForbidden();
        $this->post($request->receiptUrl(), ['payment_account_id' => $account->id, 'receipt' => UploadedFile::fake()->create('receipt.exe', 10)])->assertSessionHasErrors('receipt');
        $this->post($request->receiptUrl(), ['payment_account_id' => $account->id, 'receipt' => UploadedFile::fake()->image('receipt.jpg')])
            ->assertRedirect($request->paymentUrl());

        $request->refresh();
        $this->assertSame(['review', $account->id], [$request->payment_status, $request->payment_account_id]);
        Storage::disk(UploadStorage::DISK)->assertExists($request->receipt_path);
        $this->get($request->paymentUrl())->assertSee('data-test="receipt-in-review"', false);

        // Staff see it, open it, and send it back with a reason the visitor reads.
        $staff = $this->staff();
        $this->actingAsStaff($staff)->get(route('admin.requests.show', $request))->assertOk()
            ->assertSee('data-test="request-receipt-link"', false)->assertSee(__('partners.methods.alrajhi'));
        $this->get(route('admin.requests.receipt', $request))->assertOk();
        $this->post(route('admin.requests.action', $request), ['action' => 'reject_receipt', 'note' => 'The amount is missing.'])->assertRedirect();
        $this->assertSame('pending', $request->fresh()->payment_status);
        auth()->logout();
        $this->get($request->paymentUrl())->assertSee('data-test="receipt-rejected"', false)->assertSee('The amount is missing.');

        // A new receipt, then staff confirm the payment.
        $this->post($request->receiptUrl(), ['payment_account_id' => $account->id, 'receipt' => UploadedFile::fake()->create('receipt.pdf', 50, 'application/pdf')]);
        $this->assertSame('review', $request->fresh()->payment_status);
        $this->actingAsStaff($staff)->post(route('admin.requests.action', $request), ['action' => 'mark_paid', 'amount' => '50'])->assertRedirect();
        $this->assertSame('paid', $request->fresh()->payment_status);
        $this->post(route('admin.requests.action', $request), ['action' => 'reject_receipt'])->assertNotFound();
    }
}
