<?php

namespace Tests\Feature;

use App\Billing\Promos;
use App\Models\Partner;
use App\Models\PartnerCommission;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Plan and promo limits from the security audit (run 1): a promo code's per-member limit counts
 * orders that can still be paid, an extra paid use earns no second commission, and a compare
 * answer refused at the allowance is not kept. Fictional data (test data).
 */
class BillingLimitsSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function partnerCode(): PromoCode
    {
        $partner = Partner::query()->create(['user_id' => User::factory()->create()->id, 'status' => 'approved', 'full_name' => 'Fixture Partner', 'phone' => '+966500000000', 'channels' => 'Fixture channel', 'plan' => 'Fixture plan', 'terms_accepted_at' => now()]);

        return PromoCode::query()->create(['code' => 'ONCE10', 'discount_percent' => 10, 'partner_id' => $partner->id, 'commission_percent' => 10, 'max_uses_per_member' => 1, 'is_active' => true]);
    }

    public function test_cancelling_and_reopening_does_not_give_a_promo_code_again(): void
    {
        $code = $this->partnerCode();
        $member = User::factory()->create();
        $plus = Plan::query()->where('code', 'pro')->firstOrFail();
        // An order with the code, cancelled while its bill can still be paid.
        Payment::factory()->for($member)->create(['promo_code_id' => $code->id, 'status' => Payment::CANCELLED, 'expires_at' => now()->addHour()]);

        $this->assertSame('used', app(Promos::class)->problem($code, $member, $plus, 'month'));
    }

    public function test_an_old_bill_paid_after_the_code_was_used_earns_no_second_commission(): void
    {
        $code = $this->partnerCode();
        $member = User::factory()->create();
        $first = Payment::factory()->for($member)->create(['promo_code_id' => $code->id, 'status' => Payment::PAID, 'paid_at' => now()]);
        // A second bill opened with the code before the first was paid.
        $second = Payment::factory()->for($member)->create(['promo_code_id' => $code->id, 'status' => Payment::PENDING]);
        app(Promos::class)->paid($first);

        $second->forceFill(['status' => Payment::PAID, 'paid_at' => now()])->save();
        app(Promos::class)->paid($second);

        $this->assertSame(1, PartnerCommission::query()->count());
        $this->assertSame($first->id, PartnerCommission::query()->sole()->payment_id);
    }
}
