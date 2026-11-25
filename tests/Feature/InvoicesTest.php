<?php

namespace Tests\Feature;

use App\Billing\Invoices\InvoicePdf;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\MemberNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class InvoicesTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_each_paid_payment_gets_the_next_invoice_number_of_its_year(): void
    {
        $pending = Payment::factory()->create();
        $first = Payment::factory()->paid()->create();
        $second = Payment::factory()->paid()->create();
        $year = now(config('saas.business_timezone'))->year;

        $this->assertNull($pending->fresh()->invoice_number);
        $this->assertSame(['INV-'.$year.'-00001', 'INV-'.$year.'-00002'], [$first->fresh()->invoice_number, $second->fresh()->invoice_number]);

        $pending->update(['status' => Payment::PAID, 'paid_at' => now()]);
        $first->update(['status' => Payment::REFUNDED, 'refunded_at' => now()]);
        $this->assertSame('INV-'.$year.'-00003', $pending->fresh()->invoice_number);
        $this->assertSame('INV-'.$year.'-00001', $first->fresh()->invoice_number, 'a refunded payment keeps its invoice');
        $this->assertTrue($first->fresh()->hasInvoice());
    }

    public function test_members_view_and_download_their_own_invoice_in_arabic_or_english(): void
    {
        $member = User::factory()->create(['name' => 'Fixture Member']);
        $payment = Payment::factory()->paid()->create(['user_id' => $member->id, 'customer_name' => 'Fixture Member', 'customer_email' => 'fixture@example.test']);
        $number = $payment->fresh()->invoice_number;

        $this->actingAs($member)->get(route('billing.index'))->assertOk()->assertSee('data-test="invoice-links"', false);
        $this->actingAs($member)->get(route('billing.receipt', $payment))->assertSee(e(route('billing.invoice', [$payment, 'in' => 'en', 'download' => 1])), false);

        $shown = $this->actingAs($member)->get(route('billing.invoice', [$payment, 'in' => 'ar']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $shown->getContent());
        $this->assertStringStartsWith('inline;', $shown->headers->get('Content-Disposition'));
        $this->actingAs($member)->get(route('billing.invoice', [$payment, 'in' => 'en', 'download' => 1]))->assertOk()
            ->assertDownload('saas-'.strtolower($number).'-en.pdf');

        $this->actingAs(User::factory()->create())->get(route('billing.invoice', $payment))->assertNotFound();
        $unpaid = Payment::factory()->create(['user_id' => $member->id]);
        $this->actingAs($member)->get(route('billing.invoice', $unpaid))->assertNotFound();
    }

    public function test_staff_who_see_billing_open_any_invoice_from_the_payments_pages(): void
    {
        $payment = Payment::factory()->paid()->create();

        $this->actingAsStaff($this->staff('owner'))->get(route('admin.payments.index'))->assertSee(route('admin.payments.invoice', $payment), false);
        $this->actingAsStaff($this->staff('owner'))->get(route('admin.payments.show', $payment))->assertSee($payment->fresh()->invoice_number);
        $this->actingAsStaff($this->staff('owner'))->get(route('admin.payments.invoice', $payment))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs(User::factory()->create())->get(route('admin.payments.invoice', $payment))->assertForbidden();
    }

    public function test_the_payment_email_brings_the_invoice_as_a_pdf_with_a_link_to_download_it(): void
    {
        $member = User::factory()->create();
        $payment = Payment::factory()->paid()->create(['user_id' => $member->id]);
        $number = $payment->fresh()->invoice_number;

        $mail = (new MemberNotification('payment_received', ['payment' => $payment->id, 'plan' => 'Fixture plan', 'amount' => '29.00 SAR', 'until' => '1 December 2026'], route('billing.index')))->toMail($member);

        $this->assertCount(1, $mail->rawAttachments);
        $this->assertSame(app(InvoicePdf::class)->filename($payment->fresh(), 'en'), $mail->rawAttachments[0]['name']);
        $this->assertStringStartsWith('%PDF', $mail->rawAttachments[0]['data']);
        $this->assertStringContainsString(e(route('billing.invoice', [$payment, 'in' => 'en', 'download' => 1])), (string) $mail->render());
        $this->assertStringContainsString($number, (string) $mail->render());

        // Someone else's payment, or one not paid: no invoice.
        $other = Payment::factory()->paid()->create();
        $mail = (new MemberNotification('payment_received', ['payment' => $other->id, 'plan' => 'Fixture plan', 'amount' => '29.00 SAR', 'until' => '1 December 2026'], route('billing.index')))->toMail($member);
        $this->assertSame([], $mail->rawAttachments);
    }
}
