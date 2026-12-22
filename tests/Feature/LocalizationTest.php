<?php

namespace Tests\Feature;

use App\Models\User;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitors_get_english_left_to_right_by_default(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<html lang="en" dir="ltr">', false)
            ->assertSee(__('public.home.eyebrow', [], 'en'));
    }

    public function test_an_address_shows_its_own_language_and_another_browser_language_is_only_offered(): void
    {
        // Arabic is the main language, as on example.com: an Arabic result opened on an English computer.
        app(SettingsService::class)->update(['appearance.default_locale' => 'ar'], User::factory()->create());

        $this->withHeader('Accept-Language', 'en-US,en;q=0.9')->get('/opportunities')
            ->assertSee('<html lang="ar" dir="rtl">', false)
            ->assertSee(__('ui.locale.suggestion', [], 'en'));

        // An English result keeps English, whatever the browser prefers.
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9')->get('/opportunities?lang=en')
            ->assertSee('<html lang="en" dir="ltr">', false);

        // Staff can switch the offer off: the page stays in its language, with no bar.
        app(SettingsService::class)->update(['appearance.suggest_language' => false], User::factory()->create());
        $this->flushSession();
        $this->withHeader('Accept-Language', 'en-US,en;q=0.9')->get('/opportunities')
            ->assertSee('<html lang="ar" dir="rtl">', false)
            ->assertDontSee(__('ui.locale.suggestion', [], 'en'));
    }

    public function test_switching_on_a_page_opened_in_another_language_goes_to_its_address_in_the_chosen_one(): void
    {
        app(SettingsService::class)->update(['appearance.default_locale' => 'ar'], User::factory()->create());

        // Opened from a search result as English, then the Arabic button.
        $this->get('/opportunities?lang=en')->assertSee('<html lang="en" dir="ltr">', false);
        $this->from('/opportunities?lang=en')->post('/locale', ['locale' => 'ar'])->assertRedirect('/opportunities');
        $this->get('/opportunities')->assertSee('<html lang="ar" dir="rtl">', false);

        // And back to English: the English address.
        $this->from('/opportunities')->post('/locale', ['locale' => 'en'])->assertRedirect('/opportunities?lang=en');
    }

    public function test_a_choice_wins_over_the_browsers_language(): void
    {
        $this->post('/locale', ['locale' => 'en']);

        $this->withHeader('Accept-Language', 'ar')->get('/')->assertSee('<html lang="en" dir="ltr">', false);
    }

    public function test_choosing_arabic_switches_to_right_to_left_for_the_session(): void
    {
        // English is the tests' main language: Arabic has its own address.
        $this->from('/')->post('/locale', ['locale' => 'ar'])->assertHeader('Location', url('/').'/?lang=ar');

        $this->get('/')
            ->assertSee('<html lang="ar" dir="rtl">', false)
            ->assertSee(__('public.home.eyebrow', [], 'ar'))
            ->assertDontSee(__('ui.locale.suggestion', [], 'ar'));
    }

    public function test_an_explicit_choice_removes_the_suggestion(): void
    {
        $this->post('/locale', ['locale' => 'en']);

        $this->withHeader('Accept-Language', 'ar')
            ->get('/')
            ->assertDontSee(__('ui.locale.suggestion', [], 'ar'));
    }

    public function test_a_signed_in_choice_is_saved_on_the_account_and_wins_over_the_session(): void
    {
        $user = User::factory()->create(['locale' => null]);

        $this->actingAs($user)->post('/locale', ['locale' => 'ar']);
        $this->assertSame('ar', $user->fresh()->locale);

        $this->actingAs($user)->withSession(['locale' => 'en'])
            ->get('/account')
            ->assertSee('<html lang="ar" dir="rtl">', false)
            ->assertSee(__('account.title', [], 'ar'));
    }

    public function test_unknown_or_inactive_locales_are_rejected(): void
    {
        $this->from('/')->post('/locale', ['locale' => 'xx'])->assertSessionHasErrors('locale');

        $this->get('/')->assertSee('<html lang="en" dir="ltr">', false);
    }

    public function test_sign_in_pages_render_in_arabic(): void
    {
        $this->withSession(['locale' => 'ar'])
            ->get('/login')
            ->assertSee('dir="rtl"', false)
            ->assertSee(__('auth.login.submit', [], 'ar'));
    }
}
