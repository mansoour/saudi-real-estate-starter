<?php

namespace Tests\Feature\Admin;

use App\Branding\Branding;
use App\Branding\Footer;
use App\Branding\Hero;
use App\Branding\SealTint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class FooterTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return array_replace(app(Footer::class)->all(), $overrides);
    }

    public function test_the_footer_links_to_the_office_accounts_with_their_own_marks_by_default(): void
    {
        $page = $this->get('/')->assertOk()->assertSee('https://x.com/Teezaar', false)->assertSee('https://www.instagram.com/teezaar', false)
            ->assertSee('https://www.tiktok.com/@teezaar', false)->assertSee('https://www.youtube.com/@Teezaar', false)->getContent();
        $this->assertSame('si-x', Footer::iconComponent('x'));
        $this->assertSame('lucide-globe', Footer::iconComponent('globe'));
        $this->assertStringContainsString('aria-label="TikTok"', $page);
    }

    public function test_the_verification_badge_shows_only_on_the_pages_chosen(): void
    {
        $this->actingAsStaff($this->staff())->put(route('admin.branding.footer.update'), $this->form([
            'seal_enabled' => '1', 'seal_token' => 'Rml4dHVyZVNlYWxUb2tlbjEyMzQ=', 'seal_pages' => ['about', 'help'], 'seal_mobile' => '1', 'seal_desktop' => '0',
        ]))->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();

        $this->get(route('about'))->assertSee('data-test="footer-sbc-seal"', false)->assertSee('data-seal-hide-desktop', false);
        $this->get(route('blog.index'))->assertDontSee('data-test="footer-sbc-seal"', false);
        $this->get('/')->assertDontSee('data-test="footer-sbc-seal"', false);
        $this->assertSame('start', Footer::sealPageFor('dashboard', false));
        $this->assertNull(Footer::sealPageFor('dashboard', true));
    }

    public function test_the_verification_badge_follows_the_hero_button_colours(): void
    {
        $staff = $this->staff();
        $this->actingAsStaff($staff)->put(route('admin.branding.footer.update'), $this->form([
            'seal_enabled' => '1', 'seal_token' => 'Rml4dHVyZVNlYWxUb2tlbjEyMzQ=', 'seal_pages' => ['about'],
        ]))->assertSessionHasNoErrors();
        $this->get(route('about'))->assertSee('--seal-filter: '.SealTint::filter(Hero::COLORS['primary_bg'], Hero::COLORS['primary_text']), false);

        $hero = app(Hero::class);
        $hero->save(array_replace_recursive($hero->all(), ['colors' => ['primary_bg' => '#123456', 'primary_text' => '#FEDCBA']]), $staff);

        $this->get(route('about'))->assertSee('--seal-filter: '.SealTint::filter('#123456', '#FEDCBA'), false);
        $this->get(route('blog.index'))->assertDontSee('footer-seal-colors', false);
    }

    public function test_on_phones_the_badge_floats_where_people_pay_and_sits_in_the_footer_elsewhere(): void
    {
        $this->actingAsStaff($this->staff())->put(route('admin.branding.footer.update'), $this->form([
            'seal_enabled' => '1', 'seal_token' => 'Rml4dHVyZVNlYWxUb2tlbjEyMzQ=', 'seal_pages' => ['about', 'help', 'start'], 'seal_mobile' => '1', 'seal_desktop' => '1',
        ]))->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();

        $this->assertSame('float', app(Footer::class)->sealOnPhone('requests.payment', true));
        $this->get(route('about'))->assertSee('data-phone="footer"', false)->assertSee("removeAttribute('data-position')", false);
        // The visitors' finder is in the app, which has no footer for it.
        $this->get(route('dashboard'))->assertSee('data-test="footer-sbc-seal"', false)->assertSee('data-seal-hide-mobile', false)->assertSee('--seal-filter: ', false);

        $this->actingAsStaff($this->staff())->put(route('admin.branding.footer.update'), $this->form(['seal_enabled' => '1', 'seal_token' => 'Rml4dHVyZVNlYWxUb2tlbjEyMzQ=', 'seal_mobile' => '0']))->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $this->get(route('about'))->assertSee('data-phone="off"', false)->assertSee('data-seal-hide-mobile', false);
    }

    public function test_footer_settings_are_localized_escaped_and_independent_of_identity(): void
    {
        $before = app(Branding::class)->all();
        $this->actingAsStaff($this->staff())->put(route('admin.branding.footer.update'), $this->form([
            'show_logo' => '0', 'show_tagline' => '0',
            'description' => ['en' => 'Fixture <script>alert(1)</script>', 'ar' => 'Fixture Arabic footer'],
            'legal_text' => ['en' => 'Fixture company details'], 'legal_url' => 'https://example.test/company',
            'contact_text' => ['en' => 'Fixture registration and contact'],
        ]))->assertSessionHasNoErrors()->assertRedirect(route('admin.branding.edit').'#footer');

        $this->assertSame($before, app(Branding::class)->all());
        $this->assertFalse(app(Footer::class)->all()['show_logo']);
        $this->get('/')->assertSee('Fixture &lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('data-test="footer-logo"', false)->assertDontSee('data-test="footer-tagline"', false)
            ->assertSeeInOrder(['data-test="footer-rights"', 'Fixture company details', 'Fixture registration and contact'], false)
            ->assertSee(__('ui.footer.disclaimer'))->assertSee(__('ui.footer.rights', ['year' => now()->year]));
        $this->withSession(['locale' => 'ar'])->get('/')->assertSee('Fixture Arabic footer');
        $this->assertDatabaseHas('audit_logs', ['action' => 'footer.updated']);
    }

    public function test_many_social_links_and_each_store_are_editable_and_toggleable(): void
    {
        $socials = array_map(fn (int $index): array => ['label' => 'Fixture social '.$index, 'url' => 'https://example.test/social/'.$index, 'icon' => 'globe'], range(1, 12));
        $settings = $this->form(['socials' => $socials, 'stores' => [
            'chrome' => ['enabled' => '1', 'url' => 'https://example.test/chrome'],
            'apple' => ['enabled' => '1', 'url' => 'https://example.test/apple'],
            'android' => ['enabled' => '1', 'url' => 'https://example.test/android'],
        ]]);
        $this->actingAsStaff($this->staff())->put(route('admin.branding.footer.update'), $settings)->assertSessionHasNoErrors();

        $this->assertCount(12, app(Footer::class)->all()['socials']);
        $this->get('/about')->assertSee('aria-label="Fixture social 12"', false)
            ->assertSee('data-test="footer-store-chrome"', false)->assertSee('data-test="footer-store-apple"', false)->assertSee('data-test="footer-store-android"', false);
        $settings['socials'] = [];
        foreach ($settings['stores'] as &$store) {
            $store['enabled'] = '0';
        }
        unset($store);
        $this->put(route('admin.branding.footer.update'), $settings)->assertSessionHasNoErrors();
        $this->get('/')->assertDontSee('Fixture social 12')->assertDontSee('data-test="footer-store-', false);
    }

    public function test_payment_and_verification_images_upload_replace_toggle_and_remove(): void
    {
        Storage::fake('media');
        $this->actingAsStaff($this->staff())->put(route('admin.branding.footer.update'), $this->form(['assets' => [
            ['id' => '', 'kind' => 'payment', 'label' => 'Fixture payment', 'url' => '', 'enabled' => '1', 'upload' => UploadedFile::fake()->image('payment.png', 120, 48)],
            ['id' => '', 'kind' => 'verification', 'label' => 'Fixture verification', 'url' => 'https://example.test/verify', 'enabled' => '1', 'upload' => UploadedFile::fake()->image('verify.png', 120, 48)],
        ]]))->assertSessionHasNoErrors();

        $assets = app(Footer::class)->all()['assets'];
        $oldUrl = app(Footer::class)->assetUrl($assets[0]['file']);
        $this->get('/')->assertSee('alt="Fixture payment"', false)->assertSee('alt="Fixture verification"', false);
        $this->get($oldUrl)->assertOk()->assertHeader('Content-Type', 'image/png');
        $assets[0]['upload'] = UploadedFile::fake()->image('new.png', 160, 48);
        $assets[1]['enabled'] = '0';
        foreach ($assets as &$asset) {
            unset($asset['file']);
        }
        unset($asset);
        $this->put(route('admin.branding.footer.update'), $this->form(['assets' => $assets]))->assertSessionHasNoErrors();
        $this->get($oldUrl)->assertNotFound();
        $this->get('/')->assertSee('alt="Fixture payment"', false)->assertDontSee('alt="Fixture verification"', false);
        $this->put(route('admin.branding.footer.update'), $this->form(['assets' => []]))->assertSessionHasNoErrors();
        $this->assertSame([], Storage::disk('media')->allFiles('branding/footer'));
    }

    public function test_seal_snippet_extracts_only_the_token_and_loads_the_official_script_when_active(): void
    {
        // Off by default: a new installation has no seal.
        $this->get('/')->assertDontSee('EAuthSealApi/seal.js', false);
        $this->actingAsStaff($this->staff())->put(route('admin.branding.footer.update'), $this->form([
            'seal_enabled' => '1', 'seal_token' => '<div class="sbc-verify-seal" data-token="WnBsQ3BMYldnTXVMVDBsTVVCc0hJUT09"></div><script>alert(12345)</script>',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('WnBsQ3BMYldnTXVMVDBsTVVCc0hJUT09', app(Footer::class)->all()['seal_token']);
        $this->get('/')->assertSee('data-test="footer-sbc-seal"', false)->assertSee('https://eauthenticate.saudibusiness.gov.sa/EAuthSealApi/seal.js', false)
            ->assertDontSee('alert(12345)', false);
        $this->withSession(['locale' => 'en'])->get('/')->assertSee('data-position="bottom-right"', false);
        $this->withSession(['locale' => 'ar'])->get('/')->assertSee('data-position="bottom-left"', false);
        $this->put(route('admin.branding.footer.update'), $this->form(['seal_enabled' => '0']))->assertSessionHasNoErrors();
        $this->get('/')->assertDontSee('EAuthSealApi/seal.js', false);
    }

    public function test_registered_official_svg_assets_are_served_but_svg_admin_uploads_are_rejected(): void
    {
        Storage::fake('media');
        $staff = $this->staff();
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="48"><rect width="120" height="48" fill="#183D32"/></svg>';
        $asset = ['kind' => 'verification', 'label' => 'Fixture official logo', 'url' => '', 'enabled' => true,
            'upload' => UploadedFile::fake()->createWithContent('official.svg', $svg)];
        app(Footer::class)->save($this->form(['assets' => [$asset]]), $staff);
        $file = app(Footer::class)->all()['assets'][0]['file'];

        $this->get(route('media.footer', $file))->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->get(route('media.footer', str_repeat('a', 24).'.svg'))->assertNotFound();
        $this->actingAsStaff($staff)->put(route('admin.branding.footer.update'), $this->form(['assets' => [$asset]]))
            ->assertSessionHasErrors('assets.0.upload');
    }

    public function test_certificate_identifiers_link_to_the_configured_certificate_in_both_languages(): void
    {
        $url = 'https://eauthenticate.saudibusiness.gov.sa/certificate-details/0000333930?vt=fixture';
        $this->actingAsStaff($this->staff())->put(route('admin.branding.footer.update'), $this->form([
            'legal_text' => ['en' => 'Certificate: 0000333930 | Establishment: FL-561622176', 'ar' => 'شهادة: 0000333930 | منشأة: FL-561622176'],
            'legal_url' => $url,
        ]))->assertSessionHasNoErrors();

        foreach (['en', 'ar'] as $locale) {
            $this->withSession(['locale' => $locale])->get('/')
                ->assertSee('href="'.$url.'" class="underline" target="_blank" rel="noopener noreferrer">0000333930</a>', false)
                ->assertSee('href="'.$url.'" class="underline" target="_blank" rel="noopener noreferrer">FL-561622176</a>', false);
        }
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidSettings(): array
    {
        return [
            'unsafe company URL' => [['legal_url' => 'javascript:alert(1)'], 'legal_url'],
            'unsafe social URL' => [['socials' => [['label' => 'Bad', 'url' => '//example.test', 'icon' => 'globe']]], 'socials.0.url'],
            'unrecognized social icon' => [['socials' => [['label' => 'Bad', 'url' => '/about', 'icon' => '../script']]], 'socials.0.icon'],
            'missing active store URL' => [['stores' => ['chrome' => ['enabled' => 1, 'url' => ''], 'apple' => ['enabled' => 0, 'url' => ''], 'android' => ['enabled' => 0, 'url' => '']]], 'stores.chrome.url'],
            'missing active seal token' => [['seal_enabled' => 1, 'seal_token' => ''], 'seal_token'],
            'unknown asset' => [['assets' => [['id' => 'unknown', 'kind' => 'payment', 'label' => 'Bad', 'enabled' => 1]]], 'assets.0.id'],
        ];
    }

    #[DataProvider('invalidSettings')]
    public function test_invalid_footer_settings_do_not_save(array $overrides, string $field): void
    {
        $this->actingAsStaff($this->staff())->put(route('admin.branding.footer.update'), $this->form($overrides))->assertSessionHasErrors($field);
        $this->assertDatabaseMissing('settings', ['key' => 'footer']);
    }

    public function test_footer_images_reject_executable_formats_and_unprivileged_updates(): void
    {
        Storage::fake('media');
        $this->actingAsStaff($this->staff())->put(route('admin.branding.footer.update'), $this->form(['assets' => [
            ['id' => '', 'kind' => 'payment', 'label' => 'Bad file', 'enabled' => 1, 'upload' => UploadedFile::fake()->create('script.svg', 1, 'image/svg+xml')],
        ]]))->assertSessionHasErrors('assets.0.upload');
        $this->assertSame([], Storage::disk('media')->allFiles());
        $this->actingAsStaff($this->staff('support'))->put(route('admin.branding.footer.update'), $this->form())->assertForbidden();
        $this->assertDatabaseMissing('settings', ['key' => 'footer']);
        $this->get('/media/footer/not-a-file.png')->assertNotFound();
    }
}
