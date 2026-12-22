<?php

namespace Tests\Feature\Admin;

use App\Branding\Branding;
use App\Branding\ShareImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class BrandingTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Branding::DISK);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return array_merge(['cookie_notice' => '0', 'name' => ['en' => '', 'ar' => '']], $overrides);
    }

    public function test_owner_sets_the_name_per_language_logo_and_tab_icon(): void
    {
        $this->actingAsStaff($this->staff('owner'))->put(route('admin.branding.update'), $this->form([
            'name' => ['en' => 'Fixture Brand', 'ar' => 'علامة تجريبية'],
            'logo' => UploadedFile::fake()->image('logo.png', 240, 60),
            'favicon' => UploadedFile::fake()->image('icon.png', 64, 64),
        ]))->assertRedirect(route('admin.branding.edit'));

        $branding = app(Branding::class);
        Storage::disk(Branding::DISK)->assertExists($branding->path('logo'));

        $this->get('/about')->assertOk()
            ->assertSee('<title>', false)->assertSee('Fixture Brand')
            ->assertSee($branding->faviconUrl(), false)
            ->assertSee('data-test="brand-logo"', false);
        $this->withSession(['locale' => 'ar'])->get('/about')->assertSee('علامة تجريبية');

        $this->get(route('media.branding', 'logo'))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('media.branding', 'favicon'))->assertOk();
    }

    public function test_shared_links_show_a_picture_made_from_the_current_logo(): void
    {
        // Without a logo: the picture shipped with the site.
        $this->get('/about')->assertSee('<meta property="og:image" content="'.asset('images/share/share.png').'">', false);

        $owner = $this->staff('owner');
        $this->actingAsStaff($owner)->put(route('admin.branding.update'), $this->form(['logo' => UploadedFile::fake()->image('logo.png', 240, 60)]));
        $first = app(ShareImage::class)->url();
        $this->assertStringContainsString(route('branding.share-image'), $first);
        $this->get('/about')->assertSee('<meta property="og:image" content="'.e($first).'">', false);

        $response = $this->get($first)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame([ShareImage::WIDTH, ShareImage::HEIGHT], array_slice(getimagesizefromstring($response->getContent()), 0, 2));

        // A new logo: a new address, so apps fetch the new picture.
        $this->actingAsStaff($owner)->put(route('admin.branding.update'), $this->form(['logo' => UploadedFile::fake()->image('new-logo.png', 300, 80)]));
        $this->app->forgetInstance(Branding::class);
        $this->assertNotSame($first, app(ShareImage::class)->url());

        // An uploaded share cover comes first, cut to 1200 x 630.
        $this->actingAsStaff($owner)->put(route('admin.branding.update'), $this->form(['share' => UploadedFile::fake()->image('cover.png', 1600, 900)]))->assertSessionHasNoErrors();
        $this->app->forgetInstance(Branding::class);
        $cover = app(ShareImage::class)->url();
        $this->assertStringContainsString(route('media.branding', 'share'), $cover);
        $this->get('/about')->assertSee('<meta property="og:image" content="'.e($cover).'">', false);
        $picture = $this->get($cover)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->streamedContent();
        $this->assertSame([ShareImage::WIDTH, ShareImage::HEIGHT], array_slice(getimagesizefromstring($picture), 0, 2));
        $this->actingAsStaff($owner)->put(route('admin.branding.update'), $this->form(['share' => UploadedFile::fake()->image('small.png', 600, 300)]))->assertSessionHasErrors('share');
    }

    public function test_sign_in_and_sign_up_pages_show_their_own_background_picture(): void
    {
        // Without a picture: the split page with a brand-coloured panel.
        $this->get('/login')->assertOk()->assertSee('data-test="auth-aside"', false)->assertDontSee('media/branding/login_bg', false);

        $this->actingAsStaff($this->staff('owner'))->put(route('admin.branding.update'), $this->form([
            'login_bg' => UploadedFile::fake()->image('login.jpg', 1200, 1600),
            'register_bg' => UploadedFile::fake()->image('small.jpg', 400, 400),
        ]))->assertSessionHasErrors('register_bg'); // too small

        $this->put(route('admin.branding.update'), $this->form(['login_bg' => UploadedFile::fake()->image('login.jpg', 1200, 1600)]))
            ->assertRedirect(route('admin.branding.edit'));
        auth()->logout();

        $branding = app(Branding::class);
        $this->get('/login')->assertSee($branding->authBackgroundUrl('login'), false);
        $this->get('/forgot-password')->assertOk()->assertSee('data-test="auth-aside"', false)->assertSee($branding->authBackgroundUrl('login'), false);
        $this->get('/register')->assertOk()->assertDontSee('media/branding/login_bg', false);
        $this->get(route('media.branding', 'login_bg'))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_removing_the_logo_falls_back_to_the_name_and_svg_is_refused(): void
    {
        $owner = $this->staff('owner');
        $this->actingAsStaff($owner)->put(route('admin.branding.update'), $this->form(['logo' => UploadedFile::fake()->image('logo.png', 240, 60)]));
        $path = app(Branding::class)->path('logo');

        $this->actingAsStaff($owner)->put(route('admin.branding.update'), $this->form(['remove_logo' => '1']));
        Storage::disk(Branding::DISK)->assertMissing($path);
        $this->assertNull(app(Branding::class)->logoUrl());
        $this->get(route('media.branding', 'logo'))->assertNotFound();

        $this->actingAsStaff($owner)->put(route('admin.branding.update'), $this->form([
            'logo' => UploadedFile::fake()->create('logo.svg', 2, 'image/svg+xml'),
        ]))->assertSessionHasErrors('logo');
    }

    public function test_the_cookie_notice_shows_by_default_until_accepted_or_switched_off(): void
    {
        // On by default, with the standard text and a link to the cookie policy.
        $this->get('/about')->assertSee('data-test="cookie-notice"', false)->assertSee(__('ui.cookies.title'))->assertSee(route('cookies'), false);

        $this->actingAsStaff($this->staff('owner'))->put(route('admin.branding.update'), $this->form([
            'cookie_notice' => '1',
            'cookie_text' => ['en' => 'Fixture cookie text.', 'ar' => 'نص تجريبي.'],
        ]));
        auth()->logout();

        $this->get('/about')->assertSee('data-test="cookie-notice"', false)->assertSee('Fixture cookie text.')->assertSee(route('cookies'), false);
        $this->get('/app')->assertSee('data-test="cookie-notice"', false);
        $this->withUnencryptedCookie('cookie_notice', 'accepted')->get('/about')->assertDontSee('data-test="cookie-notice"', false);

        $this->actingAsStaff($this->staff('owner'))->put(route('admin.branding.update'), $this->form(['cookie_notice' => '0']));
        auth()->logout();
        $this->get('/about')->assertDontSee('data-test="cookie-notice"', false);
    }

    public function test_english_pages_use_the_english_logo_and_arabic_keeps_the_default(): void
    {
        $this->actingAsStaff($this->staff('owner'))->put(route('admin.branding.update'), $this->form([
            'logo' => UploadedFile::fake()->image('arabic.png', 240, 60),
            'logo_en' => UploadedFile::fake()->image('english.png', 240, 60),
        ]))->assertRedirect(route('admin.branding.edit'));

        $branding = app(Branding::class);
        Storage::disk(Branding::DISK)->assertExists($branding->path('logo_en'));
        $englishUrl = $branding->logoUrl('en');
        $arabicUrl = $branding->logoUrl('ar');

        $this->withSession(['locale' => 'en'])->get('/about')->assertSee($englishUrl, false)->assertDontSee($arabicUrl, false);
        $this->get('/app')->assertSee($englishUrl, false);
        $this->withSession(['locale' => 'ar'])->get('/about')->assertSee($arabicUrl, false)->assertDontSee($englishUrl, false);
        $this->get(route('media.branding', 'logo_en'))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('admin.branding.edit'))->assertSee('name="logo_en"', false);
    }

    public function test_english_logo_replacement_and_removal_preserve_the_default_and_reject_svg(): void
    {
        $owner = $this->staff('owner');
        $this->actingAsStaff($owner)->put(route('admin.branding.update'), $this->form([
            'logo' => UploadedFile::fake()->image('arabic.png', 240, 60),
            'logo_en' => UploadedFile::fake()->image('english.png', 240, 60),
        ]));
        $branding = app(Branding::class);
        $defaultPath = $branding->path('logo');
        $oldEnglishPath = $branding->path('logo_en');

        $this->put(route('admin.branding.update'), $this->form([
            'logo_en' => UploadedFile::fake()->image('replacement.png', 240, 60),
        ]))->assertRedirect(route('admin.branding.edit'));
        Storage::disk(Branding::DISK)->assertMissing($oldEnglishPath);
        $englishPath = $branding->path('logo_en');
        Storage::disk(Branding::DISK)->assertExists($englishPath);

        $this->put(route('admin.branding.update'), $this->form([
            'logo_en' => UploadedFile::fake()->create('unsafe.svg', 2, 'image/svg+xml'),
        ]))->assertSessionHasErrors('logo_en');
        $this->assertSame($englishPath, $branding->path('logo_en'));

        $this->put(route('admin.branding.update'), $this->form(['remove_logo_en' => '1']))->assertRedirect(route('admin.branding.edit'));
        Storage::disk(Branding::DISK)->assertMissing($englishPath);
        Storage::disk(Branding::DISK)->assertExists($defaultPath);
        $this->assertNull($branding->path('logo_en'));
        $this->assertSame($branding->logoUrl('ar'), $branding->logoUrl('en'));
        $this->withSession(['locale' => 'en'])->get('/about')->assertSee($branding->logoUrl('ar'), false);
        $this->get(route('media.branding', 'logo_en'))->assertNotFound();
    }

    public function test_branding_needs_the_settings_permission(): void
    {
        $this->actingAsStaff($this->staff('support'))->get(route('admin.branding.edit'))->assertForbidden();
        $this->actingAsStaff($this->staff('owner'))->get(route('admin.branding.edit'))->assertOk()->assertSee(__('admin.branding.title'));
    }
}
