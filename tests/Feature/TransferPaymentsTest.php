<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Support\UploadStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class TransferPaymentsTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private Plan $plus;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(UploadStorage::DISK);
        $this->plus = Plan::query()->where('code', 'pro')->firstOrFail();
        $this->plus->update([
            'prices' => ['month' => ['price' => 39, 'active' => true], 'half_year' => ['price' => 211, 'active' => true]],
            'discount' => null, 'on_sale' => true, 'is_public' => true, 'currency' => 'SAR',
        ]);
    }

    /** A member's payment by transfer, started from checkout. */
    private function startTransfer(User $member, PaymentAccount $account, string $period = 'month'): Payment
    {
        $this->actingAs($member)->post(route('billing.pay', $this->plus), ['period' => $period, 'method' => $account->kind.'_transfer', 'account' => $account->id, 'mobile' => '+15551234567', 'accept' => '1']);

        return Payment::query()->latest('id')->firstOrFail();
    }

    public function test_with_only_a_bank_account_members_buy_by_transfer_and_staff_confirm_the_receipt(): void
    {
        Notification::fake();
        $staff = $this->staff();
        $account = PaymentAccount::factory()->create();
        $member = User::factory()->create();

        // Without online payment, the plan can still be bought: pricing links to checkout, which offers the account.
        $this->get(route('pricing'))->assertOk()->assertSee(route('billing.checkout', $this->plus), false);
        $this->actingAs($member)->get(route('billing.checkout', $this->plus))->assertOk()
            ->assertSee(__('partners.methods.bank'))->assertSee(__('billing.pay_methods.bank_transfer'))
            ->assertSee(__('billing.checkout.one_time.month'));

        $payment = $this->startTransfer($member, $account, 'half_year');
        $this->assertSame([Payment::TRANSFER, Payment::PENDING, '211.00', $account->id], [$payment->provider, $payment->status, $payment->amount, $payment->payment_account_id]);
        $this->actingAs($member)->get(route('billing.payment', $payment))->assertOk()
            ->assertSee('GB82WEST12345698765432')->assertSee($payment->reference());

        // The receipt: kept privately, the payment waits for staff, who are alerted.
        $this->actingAs($member)->post(route('billing.transfer-receipt', $payment), ['receipt' => UploadedFile::fake()->image('receipt.jpg')])
            ->assertRedirect(route('billing.payment', $payment));
        $payment->refresh();
        $this->assertSame(Payment::REVIEW, $payment->status);
        Storage::disk(UploadStorage::DISK)->assertExists($payment->receipt_path);
        Notification::assertSentTo($staff, MemberNotification::class, fn (MemberNotification $notification) => $notification->type === 'staff_payment_receipt');
        $this->actingAs($member)->get(route('billing.payment', $payment))->assertSee(__('billing.transfer.received', ['hours' => 6]));

        // Staff look at the receipt and confirm: the plan runs for the period bought.
        $this->actingAsStaff($staff)->get(route('admin.payments.transfer-receipt', $payment))->assertOk();
        $this->actingAsStaff($staff)->post(route('admin.payments.approve', $payment))->assertRedirect();

        $subscription = Subscription::query()->sole();
        $this->assertSame([$member->id, Payment::TRANSFER, 'half_year'], [$subscription->user_id, $subscription->source, $subscription->billing_period]);
        $this->assertTrue($subscription->ends_at->equalTo($subscription->starts_at->copy()->addMonthsNoOverflow(6)));
        $this->assertSame([Payment::PAID, $staff->id], [$payment->fresh()->status, $payment->fresh()->reviewed_by]);
        Notification::assertSentTo($member, MemberNotification::class, fn (MemberNotification $notification) => $notification->type === 'payment_received');
    }

    public function test_visitors_fill_the_checkout_then_sign_up_and_come_back_with_their_choices(): void
    {
        $wallet = PaymentAccount::factory()->wallet('mobilypay')->create();

        // Open to visitors, with the plan, the methods and the order summary; no promo code filled in.
        $this->get(route('billing.checkout', $this->plus))->assertOk()
            ->assertSee(__('billing.checkout.summary_title'))->assertSee(__('partners.methods.mobilypay'))
            ->assertSee('data-test="guest-register"', false)->assertDontSee('data-test="promo-applied"', false);

        $this->post(route('billing.checkout.continue', $this->plus), ['period' => 'half_year', 'method' => 'wallet_transfer', 'account' => $wallet->id, 'mobile' => '+15551234567', 'next' => 'register'])
            ->assertRedirect(route('register'));
        $this->get(route('register'))->assertSee(__('billing.checkout.notice', ['plan' => $this->plus->localized('name')]));

        // After signing up they are back at the checkout, as they left it.
        $this->post(route('register'), ['name' => 'Fixture Member', 'email' => 'fixture-member@example.test', 'password' => 'a-Fixture-passw0rd!', 'password_confirmation' => 'a-Fixture-passw0rd!', 'terms' => '1'])
            ->assertRedirect(route('billing.checkout', [$this->plus, 'period' => 'half_year']));
        $this->get(route('billing.checkout', [$this->plus, 'period' => 'half_year']))->assertOk()
            ->assertSee('value="+15551234567"', false)->assertSee("method: 'wallet_transfer'", false)->assertSee("account: '".$wallet->id."'", false)->assertSee('data-test="checkout-submit"', false);
    }

    public function test_a_rejected_receipt_tells_the_member_why_and_starts_nothing(): void
    {
        Notification::fake();
        $member = User::factory()->create();
        $payment = $this->startTransfer($member, PaymentAccount::factory()->wallet()->create());
        $this->actingAs($member)->post(route('billing.transfer-receipt', $payment), ['receipt' => UploadedFile::fake()->image('receipt.png')]);

        $this->actingAsStaff($this->staff())->post(route('admin.payments.reject', $payment), ['review_note' => 'The amount on the receipt is different.'])->assertRedirect();

        $this->assertSame([Payment::FAILED, 'receipt_rejected'], [$payment->fresh()->status, $payment->fresh()->failure_reason]);
        $this->assertSame(0, Subscription::query()->count());
        Notification::assertSentTo($member, MemberNotification::class, fn (MemberNotification $notification) => $notification->type === 'payment_rejected');
        $this->actingAs($member)->get(route('billing.payment', $payment))->assertSee('The amount on the receipt is different.');
    }

    public function test_receipts_are_checked_and_payments_stay_private(): void
    {
        $member = User::factory()->create();
        $payment = $this->startTransfer($member, PaymentAccount::factory()->create());

        $this->actingAs($member)->post(route('billing.transfer-receipt', $payment), ['receipt' => UploadedFile::fake()->create('receipt.exe', 10)])
            ->assertSessionHasErrors('receipt');
        $this->actingAs(User::factory()->create())->post(route('billing.transfer-receipt', $payment), ['receipt' => UploadedFile::fake()->image('receipt.jpg')])
            ->assertNotFound();
        $this->actingAs($member)->post(route('admin.payments.approve', $payment))->assertForbidden();
        // A hidden account cannot be chosen.
        $hidden = PaymentAccount::factory()->create(['is_active' => false]);
        $this->actingAs(User::factory()->create())->post(route('billing.pay', $this->plus), ['period' => 'month', 'method' => 'bank_transfer', 'account' => $hidden->id, 'mobile' => '+15551234567', 'accept' => '1'])
            ->assertSessionHas('billing-error', 'choose_account');
    }

    public function test_a_transfer_waits_for_its_receipt_for_the_days_set_then_lapses(): void
    {
        $payment = $this->startTransfer(User::factory()->create(), PaymentAccount::factory()->create());

        $this->travel(2)->hours();
        $this->artisan('saas:check-payments')->assertSuccessful();
        $this->assertSame(Payment::PENDING, $payment->fresh()->status, 'not expired like an online bill after an hour');

        $this->travel(4)->days();
        $this->artisan('saas:check-payments')->assertSuccessful();
        $this->assertSame(Payment::EXPIRED, $payment->fresh()->status);
    }

    public function test_staff_list_bank_accounts_and_wallets_for_checkout(): void
    {
        $staff = $this->staff();

        $this->actingAsStaff($staff)->post(route('admin.payment-accounts.store'), [
            'kind' => 'bank', 'provider' => 'bank', 'account_name' => 'Fixture Company LLC', 'iban' => 'gb82 west 1234 5698 7654 32', 'is_active' => '1',
        ])->assertRedirect(route('admin.payment-accounts.index'));
        $this->assertSame('GB82WEST12345698765432', PaymentAccount::query()->sole()->iban);

        $this->actingAsStaff($staff)->post(route('admin.payment-accounts.store'), ['kind' => 'wallet', 'provider' => 'wallet', 'account_name' => 'Fixture Company', 'phone' => '12345'])
            ->assertSessionHasErrors('phone');
        $this->actingAsStaff($staff)->post(route('admin.payment-accounts.store'), ['kind' => 'wallet', 'provider' => 'bank', 'account_name' => 'Fixture Company', 'phone' => '0500000000'])
            ->assertSessionHasErrors('provider');

        $this->actingAsStaff($staff)->get(route('admin.payment-accounts.index'))->assertOk()->assertSee(__('partners.methods.bank'));
        $this->actingAs(User::factory()->create())->get(route('admin.payment-accounts.index'))->assertForbidden();
    }
}
