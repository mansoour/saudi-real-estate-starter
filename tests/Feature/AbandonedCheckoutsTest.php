<?php

namespace Tests\Feature;

use App\Models\CheckoutAttempt;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Settings\SettingsService;
use App\Support\UploadStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class AbandonedCheckoutsTest extends TestCase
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

    private function change(string $token, string $type, string $value): void
    {
        $this->post(route('billing.checkout.activity'), ['attempt' => $token, 'type' => $type, 'value' => $value])->assertNoContent();
    }

    public function test_a_visitors_checkout_is_followed_change_by_change_without_their_starting_choices(): void
    {
        $wallet = PaymentAccount::factory()->create(['kind' => 'wallet']);
        $page = $this->withHeaders(['referer' => url('/pricing')])->get(route('billing.checkout', ['plan' => $this->plus, 'period' => 'month']))->assertOk();
        $attempt = CheckoutAttempt::query()->sole();
        $page->assertSee('data-checkout-attempt="'.$attempt->token.'"', false);
        $this->assertSame([null, 'pricing', 'checkout', 'month', []], [$attempt->user_id, $attempt->entry, $attempt->stage, $attempt->period, $attempt->events]);

        $this->change($attempt->token, 'period', 'half_year');
        $this->change($attempt->token, 'period', 'half_year');
        $this->change($attempt->token, 'method', 'wallet_transfer');
        $this->change($attempt->token, 'account', (string) $wallet->id);
        $this->change($attempt->token, 'mobile', 'valid');
        $this->change($attempt->token, 'mobile', '0551234567');
        $this->change($attempt->token, 'accept', 'on');
        $this->change($attempt->token, 'submit', 'register');

        $attempt->refresh();
        $this->assertSame(['period', 'method', 'account', 'mobile', 'accept', 'submit'], array_column($attempt->events, 'type'), 'the same choice twice and a phone number are not recorded');
        $this->assertSame(['month', 'half_year'], [$attempt->events[0]['from'], $attempt->events[0]['to']]);
        $this->assertSame(['half_year', 'wallet_transfer', $wallet->id, 'signup'], [$attempt->period, $attempt->method, $attempt->payment_account_id, $attempt->stage]);

        // The phone is kept once they send it to go on and sign up.
        $this->post(route('billing.checkout.continue', $this->plus), ['period' => 'half_year', 'method' => 'wallet_transfer', 'account' => $wallet->id, 'mobile' => '0551234567', 'next' => 'register']);
        $this->assertSame('+966551234567', $attempt->fresh()->mobile);

        // Another browser cannot add to it.
        $this->flushSession();
        $this->change($attempt->token, 'period', 'month');
        $this->assertSame('half_year', $attempt->fresh()->period);
    }

    public function test_a_members_checkout_leads_to_its_payment_and_leaves_the_list_once_paid(): void
    {
        $account = PaymentAccount::factory()->create();
        $member = User::factory()->create(['name' => 'Fixture Buyer']);
        $this->actingAs($member)->get(route('billing.checkout', $this->plus))->assertOk();
        $this->actingAs($member)->get(route('billing.checkout', $this->plus))->assertOk();
        $attempt = CheckoutAttempt::query()->sole();
        $this->assertSame([$member->id, 'outside'], [$attempt->user_id, $attempt->entry], 'opened again: the same checkout');

        $this->actingAs($member)->post(route('billing.pay', $this->plus), ['period' => 'month', 'method' => 'bank_transfer', 'account' => $account->id, 'mobile' => '0551234567', 'accept' => '1']);
        $payment = Payment::query()->sole();
        $this->assertSame(['payment', $payment->id, '+966551234567'], [$attempt->fresh()->stage, $attempt->fresh()->payment_id, $attempt->fresh()->mobile]);

        $owner = $this->staff('owner');
        $this->actingAsStaff($owner)->get(route('admin.checkouts.index'))->assertOk()->assertSee('Fixture Buyer')->assertSee(__('admin.checkouts.outcomes.payment'));
        $payment->update(['status' => Payment::PAID, 'paid_at' => now()]);
        $this->assertSame('paid', $attempt->fresh()->stage);
        $this->assertNotNull($attempt->fresh()->completed_at);
        $this->actingAsStaff($owner)->get(route('admin.checkouts.index'))->assertDontSee('Fixture Buyer');
    }

    public function test_staff_see_each_change_in_words_and_set_the_reminders(): void
    {
        $owner = $this->staff('owner');
        CheckoutAttempt::factory()->visitor()->create(['events' => [
            ['at' => now()->toIso8601String(), 'type' => 'method', 'from' => null, 'to' => 'bank_transfer'],
            ['at' => now()->toIso8601String(), 'type' => 'mobile', 'from' => null, 'to' => 'invalid'],
        ]]);

        $this->actingAsStaff($owner)->get(route('admin.checkouts.index'))->assertOk()
            ->assertSee(__('admin.checkouts.visitor'))->assertSee(__('billing.pay_methods.bank_transfer'))->assertSee(__('admin.checkouts.values.mobile.invalid'))
            ->assertSee('data-test="checkouts-settings"', false);
        $this->actingAsStaff($owner)->get(route('admin.checkouts.index', ['who' => 'members']))->assertDontSee(__('admin.checkouts.visitor').'</span>', false);

        $this->actingAsStaff($owner)->put(route('admin.settings.update'), ['back' => 'checkouts', 'settings' => [
            'checkouts_reminders' => '1', 'checkouts_reminder_count' => 3, 'checkouts_first_after_hours' => 1, 'checkouts_between_hours' => 12, 'checkouts_stop_after_days' => 5, 'checkouts_reminder_promo' => '',
        ]])->assertRedirect(route('admin.checkouts.index'));
        $this->assertSame([true, 3], [app(SettingsService::class)->get('checkouts.reminders'), app(SettingsService::class)->get('checkouts.reminder_count')]);
        $this->actingAs(User::factory()->create())->get(route('admin.checkouts.index'))->assertForbidden();
    }

    public function test_members_are_reminded_as_set_until_they_pay(): void
    {
        Notification::fake();
        $settings = app(SettingsService::class);
        $owner = $this->staff('owner');
        $attempt = CheckoutAttempt::factory()->create(['period' => 'half_year']);
        $visitor = CheckoutAttempt::factory()->visitor()->create();

        $this->artisan('saas:checkout-reminders')->assertSuccessful();
        Notification::assertNothingSent();

        $settings->update(['checkouts.reminders' => true, 'checkouts.reminder_count' => 2, 'checkouts.first_after_hours' => 2, 'checkouts.between_hours' => 24], $owner);
        $this->artisan('saas:checkout-reminders')->assertSuccessful();
        $this->artisan('saas:checkout-reminders')->assertSuccessful();
        Notification::assertSentToTimes($attempt->user, MemberNotification::class, 1);
        Notification::assertSentTo($attempt->user, MemberNotification::class, fn (MemberNotification $n) => $n->type === 'checkout_reminder'
            && $n->url === route('billing.checkout', [$this->plus, 'period' => 'half_year']));
        $this->assertSame(1, $attempt->fresh()->reminders_sent);
        $this->assertSame(0, $visitor->fresh()->reminders_sent, 'visitors have no email to send to');

        $this->travel(25)->hours();
        $this->artisan('saas:checkout-reminders')->assertSuccessful();
        $this->travel(25)->hours();
        $this->artisan('saas:checkout-reminders')->assertSuccessful();
        Notification::assertSentToTimes($attempt->user, MemberNotification::class, 2);

        // Paid since: no more, even with more reminders allowed.
        $settings->update(['checkouts.reminder_count' => 5], $owner);
        Payment::factory()->paid()->create(['user_id' => $attempt->user_id, 'plan_id' => $this->plus->id]);
        $this->travel(25)->hours();
        $this->artisan('saas:checkout-reminders')->assertSuccessful();
        Notification::assertSentToTimes($attempt->user, MemberNotification::class, 2);
    }
}
