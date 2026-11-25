<?php

namespace Tests\Feature;

use App\Billing\PlanPresenter;
use App\Billing\Promos;
use App\Models\Partner;
use App\Models\PartnerCommission;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\PromoCode;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class PromoCodesAndPartnersTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private const API = 'https://onboarding-uat.tuwaiqpay.com.sa/api/v1';

    private Plan $plus;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->plus = Plan::query()->where('code', 'pro')->firstOrFail();
        $this->plus->update(['prices' => ['month' => ['price' => 100, 'active' => true], 'year' => ['price' => 500, 'active' => true]], 'discount' => null, 'on_sale' => true, 'is_public' => true, 'currency' => 'SAR']);
        config(['services.tuwaiqpay.username' => '+966500000001', 'services.tuwaiqpay.password' => 'test-only-password']);
        app(SettingsService::class)->update(['payments.enabled' => true, 'payments.methods_enabled' => ['mada', 'visa']], User::factory()->create());
    }

    /** @param array<string, mixed> $transaction */
    private function fakeApi(array $transaction = []): void
    {
        Http::fake([
            self::API.'/auth/authenticate' => Http::response(['data' => ['access_token' => 'test-token', 'expires_in' => 3600]]),
            self::API.'/integration/bills' => Http::response(['data' => ['transactionId' => 'txn-1', 'merchantTransactionId' => 'MERCHANT_1', 'billId' => 1, 'link' => 'https://pay.test/1', 'status' => 'PENDING']]),
            self::API.'/integration/bills/transaction/*' => Http::response(['data' => $transaction + ['transactionStatus' => 'PENDING', 'merchantTransactionId' => 'MERCHANT_1', 'bill' => ['amount' => 80, 'currency' => 'SAR']]]),
        ]);
    }

    private function partner(string $status = 'approved'): Partner
    {
        return Partner::query()->create(['user_id' => User::factory()->create()->id, 'status' => $status, 'full_name' => 'Fixture Partner', 'phone' => '+966500000000', 'channels' => 'Fixture channel', 'plan' => 'Fixture plan', 'terms_accepted_at' => now()]);
    }

    public function test_staff_create_codes_and_checkout_applies_them_with_their_rules(): void
    {
        $this->fakeApi();
        $this->actingAsStaff($this->staff('owner'))->post(route('admin.promo-codes.store'), [
            'code' => ' welcome 20 ', 'discount_percent' => 20, 'max_uses_per_member' => 1, 'is_active' => '1', 'periods' => ['month'],
        ])->assertRedirect(route('admin.promo-codes.index'));
        $this->assertSame('WELCOME20', PromoCode::query()->sole()->code);
        $member = User::factory()->create();

        $this->actingAs($member)->get(route('billing.checkout', [$this->plus, 'period' => 'month', 'promo' => 'welcome20']))->assertOk()
            ->assertSee('data-test="promo-applied"', false)->assertSee(PlanPresenter::amount(80, 'SAR'));
        $this->actingAs($member)->get(route('billing.checkout', [$this->plus, 'period' => 'year', 'promo' => 'WELCOME20']))
            ->assertSee(__('billing.promo.problems.period'));
        $this->actingAs($member)->get(route('billing.checkout', [$this->plus, 'promo' => 'NOPE']))->assertSee(__('billing.promo.problems.unknown'));

        $this->actingAs($member)->post(route('billing.pay', $this->plus), ['period' => 'month', 'mobile' => '+15551234567', 'accept' => '1', 'promo' => 'welcome20'])->assertRedirect();
        $payment = Payment::query()->sole();
        $this->assertSame(['80.00', '100.00', '20.00', PromoCode::query()->sole()->id], [$payment->amount, $payment->original_amount, $payment->promo_discount, $payment->promo_code_id]);
    }

    public function test_a_used_up_or_own_code_is_refused_at_payment(): void
    {
        $this->fakeApi();
        $partner = $this->partner();
        PromoCode::query()->create(['code' => 'ONCE', 'discount_percent' => 10, 'partner_id' => $partner->id, 'max_uses' => 1, 'max_uses_per_member' => 1, 'is_active' => true]);
        Payment::factory()->create(['plan_id' => $this->plus->id, 'promo_code_id' => PromoCode::query()->sole()->id, 'status' => Payment::PAID]);

        $this->actingAs(User::factory()->create())->post(route('billing.pay', $this->plus), ['period' => 'month', 'mobile' => '+15551234567', 'accept' => '1', 'promo' => 'ONCE'])
            ->assertSessionHas('billing-error', 'promo_used_up');
        PromoCode::query()->sole()->update(['max_uses' => null]);
        $this->actingAs($partner->user)->post(route('billing.pay', $this->plus), ['period' => 'month', 'mobile' => '+15551234567', 'accept' => '1', 'promo' => 'ONCE'])
            ->assertSessionHas('billing-error', 'promo_own_code');
    }

    public function test_a_paid_payment_with_a_partner_code_earns_commission_and_a_refund_cancels_it(): void
    {
        Notification::fake();
        $this->fakeApi(['transactionStatus' => 'SETTLED', 'paymentMethod' => ['code' => 'MADA']]);
        $partner = $this->partner();
        $code = PromoCode::query()->create(['code' => 'LAYLA20', 'discount_percent' => 20, 'partner_id' => $partner->id, 'commission_percent' => 15, 'max_uses_per_member' => 1, 'is_active' => true]);
        $member = User::factory()->create();
        $payment = Payment::factory()->for($member)->create(['plan_id' => $this->plus->id, 'amount' => 80, 'promo_code_id' => $code->id, 'transaction_id' => 'txn-1', 'merchant_transaction_id' => 'MERCHANT_1']);

        $this->actingAs($member)->getJson(route('billing.status', $payment))->assertExactJson(['status' => 'paid']);

        $commission = PartnerCommission::query()->sole();
        $this->assertSame(['12.00', 15, 'earned', 'pending'], [$commission->amount, $commission->percent, $commission->status, $commission->state()]);
        Notification::assertSentTo($partner->user, MemberNotification::class, fn ($n) => $n->type === 'partner_commission');

        $this->actingAsStaff($this->staff('owner'))->post(route('admin.payments.refund', $payment), ['refund_note' => 'Fixture refund'])->assertRedirect();
        $this->assertSame('reversed', $commission->fresh()->status);
    }

    public function test_ready_commissions_are_paid_out_and_a_later_refund_is_taken_off_the_next_payout(): void
    {
        Notification::fake();
        $partner = $this->partner();
        $payment = Payment::factory()->create(['plan_id' => $this->plus->id, 'amount' => 100, 'status' => Payment::PAID]);
        PartnerCommission::query()->create(['partner_id' => $partner->id, 'payment_id' => $payment->id, 'base_amount' => 100, 'percent' => 20, 'amount' => 20, 'currency' => 'SAR', 'available_at' => now()->subDay()]);
        PartnerCommission::query()->create(['partner_id' => $partner->id, 'base_amount' => 50, 'percent' => 20, 'amount' => 10, 'currency' => 'SAR', 'available_at' => now()->addDays(5)]);
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->post(route('admin.partners.payout', $partner), ['reference' => 'TRF-1', 'currency' => 'SAR'])->assertRedirect();
        $payout = $partner->payouts()->sole();
        $this->assertSame('20.00', $payout->amount);
        $this->assertSame(['available' => [], 'pending' => ['SAR' => 10.0], 'paid' => ['SAR' => 20.0]], ['available' => $partner->balances()['available'], 'pending' => $partner->balances()['pending'], 'paid' => $partner->balances()['paid']]);
        Notification::assertSentTo($partner->user, MemberNotification::class, fn ($n) => $n->type === 'partner_payout');

        app(Promos::class)->refunded($payment);
        $this->assertSame(['SAR' => -20.0], $partner->balances()['available']);
    }

    public function test_the_partner_page_works_out_earnings_with_the_commission_rule(): void
    {
        app(SettingsService::class)->update(['partners.default_percent' => 10], User::factory()->create());

        // Plus monthly is 100: a student pays 90 with the code, and the partner earns 10% of that.
        $response = $this->get(route('partners.show'))->assertOk()->assertSee('data-test="partners-calculator"', false)->assertSee('data-test="partners-examples"', false);
        $plus = collect($response->viewData('calculator'))->firstWhere('code', 'pro');
        $this->assertEquals(['pays' => 90, 'earns' => 9], $plus['periods']['month']);
        // The first example, 5 students on Plus monthly: 45.
        $response->assertSee(PlanPresenter::amount(45, 'SAR'));
    }

    public function test_members_apply_on_the_unlisted_page_and_approval_creates_their_first_code(): void
    {
        Notification::fake();
        $this->get(route('partners.show'))->assertOk()->assertSee('noindex', false)->assertSee(__('partners.terms.title'))->assertSee(__('partners.apply.sign_in'));
        $this->get('/')->assertDontSee(route('partners.show'));

        $member = User::factory()->create(['name' => 'Layla Fixture']);
        $this->actingAs($member)->post(route('partners.apply'), ['full_name' => 'Layla Fixture', 'phone' => '12345', 'channels' => 'Fixture channels', 'plan' => 'Fixture plan', 'terms' => '1'])
            ->assertSessionHasErrors('phone');
        $this->actingAs($member)->post(route('partners.apply'), ['full_name' => 'Layla Fixture', 'phone' => '050 949 2070', 'channels' => 'Fixture channels', 'plan' => 'Fixture plan', 'terms' => '1'])
            ->assertRedirect(route('partners.show'));
        $partner = Partner::query()->sole();
        $this->assertSame(['pending', '0509492070'], [$partner->status, $partner->phone]);
        // In the account tabs whatever the state of the application.
        $this->actingAs($member)->get(route('profile.edit'))->assertSee(route('partners.dashboard'));
        $this->actingAs(User::factory()->create())->get(route('profile.edit'))->assertDontSee(route('partners.dashboard'));

        $this->actingAsStaff($this->staff('owner'))->post(route('admin.partners.decide', $partner), ['status' => 'approved'])->assertRedirect();
        $code = $partner->promoCodes()->sole();
        $this->assertSame(['LAYLA20', 20, 20], [$code->code, $code->discount_percent, $code->commission_percent]);
        Notification::assertSentTo($member, MemberNotification::class, fn ($n) => $n->type === 'partner_status');

        $this->actingAs($member)->get(route('partners.dashboard'))->assertOk()->assertSee('LAYLA20')->assertSee(route('partners.link', 'LAYLA20'));
    }

    public function test_bank_details_are_encrypted_and_staff_see_the_iban_only_when_they_reveal_it(): void
    {
        $partner = $this->partner();
        $this->actingAs($partner->user)->put(route('partners.bank'), ['payout_method' => 'bank', 'account_holder' => 'Fixture Partner', 'iban' => 'SA12 3456'])->assertSessionHasErrors('iban');
        $this->actingAs($partner->user)->put(route('partners.bank'), ['payout_method' => 'bank', 'account_holder' => 'Fixture Partner', 'iban' => 'gb82 west 1234 5698 7654 32'])->assertRedirect();

        $this->assertSame('GB82WEST12345698765432', $partner->fresh()->iban);
        $this->assertStringNotContainsString('5698', (string) \DB::table('partners')->value('iban'));
        $owner = $this->staff('owner');
        $partner->update(['phone' => '0509492070']);
        $this->actingAsStaff($owner)->get(route('admin.partners.show', $partner))->assertOk()->assertSee('5432')->assertDontSee('GB82WEST12345698765432')->assertSee('https://wa.me/966509492070', false);
        $this->actingAsStaff($owner)->followingRedirects()->post(route('admin.partners.reveal-iban', $partner))->assertSee('GB82WEST12345698765432');
        $this->assertDatabaseHas('audit_logs', ['action' => 'partners.iban_revealed']);

        $this->actingAsStaff($this->staff('translator'))->get(route('admin.partners.show', $partner))->assertForbidden();
    }

    public function test_wallets_take_a_mobile_number_and_partners_ask_for_a_transfer_once_ready(): void
    {
        $partner = $this->partner();
        $this->actingAs($partner->user)->put(route('partners.bank'), ['payout_method' => 'wallet', 'account_holder' => 'Fixture Partner', 'iban' => ''])->assertSessionHasErrors('payout_phone');
        $this->actingAs($partner->user)->put(route('partners.bank'), ['payout_method' => 'wallet', 'account_holder' => 'Fixture Partner', 'payout_phone' => '055 123 4567'])->assertRedirect();
        $this->assertSame(['wallet', '0551234567', null], [$partner->fresh()->payout_method, $partner->fresh()->payout_phone, $partner->fresh()->iban]);

        // Below the minimum: refused.
        PartnerCommission::query()->create(['partner_id' => $partner->id, 'base_amount' => 100, 'percent' => 20, 'amount' => 20, 'currency' => 'SAR', 'available_at' => now()->subDay()]);
        $this->actingAs($partner->user)->post(route('partners.request-payout'))->assertSessionHas('status', 'request-refused');

        PartnerCommission::query()->create(['partner_id' => $partner->id, 'base_amount' => 500, 'percent' => 20, 'amount' => 100, 'currency' => 'SAR', 'available_at' => now()->subDay()]);
        $this->actingAs($partner->user)->post(route('partners.request-payout'))->assertSessionHas('status', 'requested');
        $this->assertNotNull($partner->fresh()->payout_requested_at);
        $this->actingAsStaff($this->staff('owner'))->get(route('admin.partners.show', $partner))->assertSee('data-test="payout-requested"', false);

        Notification::fake();
        Storage::fake('uploads');
        $this->actingAsStaff($this->staff('owner'))->post(route('admin.partners.payout', $partner), ['reference' => 'STC-1', 'currency' => 'SAR', 'receipt' => UploadedFile::fake()->image('receipt.jpg')]);
        $this->assertNull($partner->fresh()->payout_requested_at);
        $payout = $partner->payouts()->sole();
        $this->assertNotNull($payout->receipt_path);
        $this->actingAs($partner->user)->get(route('partners.receipt', $payout))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('partners.receipt', $payout))->assertNotFound();
        // Commission dates do not move when a row is saved again.
        $this->assertTrue(PartnerCommission::query()->where('status', 'paid')->get()->every(fn ($row) => $row->available_at->isPast()));
    }

    public function test_a_share_link_carries_the_code_to_checkout(): void
    {
        PromoCode::query()->create(['code' => 'SHARE10', 'discount_percent' => 10, 'max_uses_per_member' => 1, 'is_active' => true]);

        $this->get(route('partners.link', 'share10'))->assertRedirect(route('pricing', ['promo' => 'SHARE10']))->assertSessionHas('promo', 'SHARE10');
        $this->actingAs(User::factory()->create())->withSession(['promo' => 'SHARE10'])->get(route('billing.checkout', $this->plus))->assertSee('data-test="promo-applied"', false);
    }
}
