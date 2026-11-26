<?php

namespace Tests\Feature\Admin;

use App\Branding\Homepage;
use App\Localization\CatalogService;
use App\Localization\LocaleRegistry;
use App\Models\Locale;
use App\Models\TranslationDraft;
use App\Models\TranslationPublication;
use App\Models\User;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class TranslationWorkflowTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private function saveDraft(User $staff, string $locale, string $group, string $key, string $value): TestResponse
    {
        return $this->actingAsStaff($staff)
            ->from(route('admin.translations.edit', $locale))
            ->post(route('admin.translations.drafts', $locale), ['drafts' => [$group => [$key => $value]]]);
    }

    private function freshTranslation(string $key, string $locale): string
    {
        // The translator caches loaded groups for the life of the app (one request in production).
        app('translator')->setLoaded([]);

        return __($key, [], $locale);
    }

    public function test_drafts_are_not_live_until_published(): void
    {
        // A store's homepage leaves plans out until staff switch the section on.
        app(Homepage::class)->saveSection('pricing', ['enabled' => true], $this->staff());
        $translator = $this->staff('translator');
        $owner = $this->staff('owner');

        $this->saveDraft($translator, 'ar', 'public', 'home.cta_start', 'ابدأ رحلتك الآن')->assertSessionHas('status', 'drafts-saved');
        $this->assertDatabaseHas('translation_drafts', ['locale' => 'ar', 'group' => 'public', 'key' => 'home.cta_start']);
        $this->assertSame('ابدأ الآن', $this->freshTranslation('public.home.cta_start', 'ar'));

        $this->actingAsStaff($owner)->post(route('admin.translations.publish', 'ar'))->assertSessionHas('status', 'published');

        $this->assertDatabaseCount('translation_drafts', 0);
        $this->assertDatabaseHas('translation_publications', ['locale' => 'ar', 'version' => 1, 'change_count' => 1]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'translations.published']);

        app('translator')->setLoaded([]);
        $this->withSession(['locale' => 'ar'])->get('/')->assertSee('ابدأ رحلتك الآن');
    }

    public function test_publishing_changes_the_vue_catalog_version_and_content(): void
    {
        $before = app(CatalogService::class)->version('ar');

        $this->saveDraft($this->staff('translator'), 'ar', 'app', 'home.signed_in_as', 'أهلًا :name');
        $this->actingAsStaff($this->staff('owner'))->post(route('admin.translations.publish', 'ar'));

        $this->getJson('/api/v1/catalogs/ar')
            ->assertJsonPath('data.messages.app.home.signed_in_as', 'أهلًا {name}');
        $this->assertNotSame($before, $this->getJson('/api/v1/catalogs/ar')->json('data.version'));
    }

    public function test_invalid_drafts_are_rejected_with_reasons(): void
    {
        $translator = $this->staff('translator');

        $this->saveDraft($translator, 'ar', 'app', 'home.signed_in_as', 'مسجل الدخول')
            ->assertSessionHasErrors('drafts.app.home.signed_in_as');

        $this->saveDraft($translator, 'ar', 'app', 'home.saved_items', ':count عنصر|:count عناصر')
            ->assertSessionHasErrors('drafts.app.home.saved_items');

        $this->saveDraft($translator, 'ar', 'app', 'home.signed_in_as', 'مرحبًا :Name')
            ->assertSessionHasErrors('drafts.app.home.signed_in_as');

        $this->actingAsStaff($translator)->post(route('admin.translations.drafts', 'ar'), ['drafts' => ['not_a_group' => ['x' => 'y']]])
            ->assertSessionHasErrors('drafts');

        $this->assertDatabaseCount('translation_drafts', 0);
    }

    public function test_clearing_a_field_or_matching_the_live_text_removes_the_draft(): void
    {
        $translator = $this->staff('translator');

        $this->saveDraft($translator, 'ar', 'ui', 'nav.home', 'الصفحة الرئيسية');
        $this->saveDraft($translator, 'ar', 'ui', 'nav.home', '');
        $this->assertDatabaseCount('translation_drafts', 0);

        $this->saveDraft($translator, 'ar', 'ui', 'nav.home', 'الرئيسية'); // same as live
        $this->assertDatabaseCount('translation_drafts', 0);
    }

    public function test_restoring_an_earlier_version_creates_a_new_live_version(): void
    {
        $translator = $this->staff('translator');
        $owner = $this->staff('owner');

        $this->saveDraft($translator, 'ar', 'ui', 'nav.home', 'النسخة الأولى');
        $this->actingAsStaff($owner)->post(route('admin.translations.publish', 'ar'));
        $this->saveDraft($translator, 'ar', 'ui', 'nav.home', 'النسخة الثانية');
        $this->actingAsStaff($owner)->post(route('admin.translations.publish', 'ar'));

        $this->assertSame('النسخة الثانية', $this->freshTranslation('ui.nav.home', 'ar'));

        $this->actingAsStaff($owner)->post(route('admin.translations.restore', ['ar', 1]))->assertSessionHas('status', 'restored');

        $this->assertDatabaseHas('translation_publications', ['locale' => 'ar', 'version' => 3, 'restored_from_version' => 1]);
        $this->assertSame(3, TranslationPublication::query()->where('locale', 'ar')->count());
        $this->assertSame('النسخة الأولى', $this->freshTranslation('ui.nav.home', 'ar'));
    }

    public function test_a_draft_that_became_invalid_blocks_publishing(): void
    {
        TranslationDraft::create(['locale' => 'ar', 'group' => 'app', 'key' => 'home.signed_in_as', 'value' => 'بدون عنصر نائب']);

        $this->actingAsStaff($this->staff('owner'))->post(route('admin.translations.publish', 'ar'))
            ->assertSessionHas('status', 'publish-blocked');

        $this->assertDatabaseCount('translation_publications', 0);
    }

    public function test_nothing_to_publish_is_reported(): void
    {
        $this->actingAsStaff($this->staff('owner'))->post(route('admin.translations.publish', 'ar'))
            ->assertSessionHas('status', 'nothing-to-publish');
    }

    public function test_english_is_the_source_and_cannot_be_edited_in_admin(): void
    {
        $this->actingAsStaff($this->staff('owner'))->get(route('admin.translations.edit', 'en'))->assertRedirect(route('admin.translations.index'));
    }

    public function test_english_can_be_hidden_leaving_one_language_and_the_last_one_stays_on(): void
    {
        $owner = $this->staff('owner');
        $member = User::factory()->create(['locale' => 'en']);

        // Hiding English, the main language, makes Arabic the main language.
        $this->actingAsStaff($owner)->patch(route('admin.locales.update', 'en'), ['active' => 0])->assertSessionHas('status', 'main-locale-moved');
        $this->assertFalse(Locale::find('en')->is_active);
        $this->assertSame('ar', app(SettingsService::class)->get('appearance.default_locale'));
        auth()->logout();

        // Visitors get Arabic at the plain address, with no language switch to offer.
        $this->get('/')->assertOk()->assertSee('<html lang="ar" dir="rtl">', false)->assertDontSee('action="'.route('locale.update').'"', false);
        $this->get('/?lang=en')->assertSee('<html lang="ar" dir="rtl">', false);
        // A member who had chosen English gets Arabic emails.
        $this->assertSame('ar', $member->fresh()->preferredLocale());

        // The last language on cannot be hidden.
        $this->actingAsStaff($owner)->patch(route('admin.locales.update', 'ar'), ['active' => 0])->assertSessionHas('status', 'last-locale');
        $this->assertTrue(Locale::find('ar')->is_active);
    }

    public function test_export_and_import_round_trip_into_drafts(): void
    {
        $translator = $this->staff('translator');

        $export = $this->actingAsStaff($translator)->get(route('admin.translations.export', 'ar'));
        $export->assertOk()->assertHeader('Content-Type', 'application/json; charset=utf-8');
        $payload = json_decode($export->streamedContent(), true);
        $this->assertSame('الرئيسية', $payload['groups']['ui']['nav.home']);

        $payload['groups']['ui']['nav.home'] = 'من الاستيراد';
        $payload['groups']['app']['home.signed_in_as'] = 'بدون عنصر نائب'; // rejected
        $file = UploadedFile::fake()->createWithContent('ar.json', json_encode($payload));

        $this->actingAsStaff($translator)->from(route('admin.translations.edit', 'ar'))
            ->post(route('admin.translations.import', 'ar'), ['file' => $file])
            ->assertSessionHas('status', 'imported')
            ->assertSessionHas('saved_count', 1)
            ->assertSessionHas('import_problems');

        $this->assertDatabaseHas('translation_drafts', ['locale' => 'ar', 'group' => 'ui', 'key' => 'nav.home', 'value' => 'من الاستيراد']);
        $this->assertDatabaseCount('translation_drafts', 1);
    }

    public function test_a_file_that_is_not_an_export_is_refused(): void
    {
        $file = UploadedFile::fake()->createWithContent('bad.json', '"just a string"');

        $this->actingAsStaff($this->staff('translator'))->post(route('admin.translations.import', 'ar'), ['file' => $file])
            ->assertSessionHasErrors('file');
    }

    public function test_a_third_language_goes_from_hidden_to_translated_to_active_without_code_changes(): void
    {
        // A store's homepage leaves plans out until staff switch the section on.
        app(Homepage::class)->saveSection('pricing', ['enabled' => true], $this->staff());
        $owner = $this->staff('owner');
        $translator = $this->staff('translator');

        $this->actingAsStaff($owner)->post(route('admin.locales.store'), [
            'code' => 'fr', 'name' => 'French', 'native_name' => 'Français', 'direction' => 'ltr', 'plural_forms' => 3,
        ])->assertRedirect(route('admin.translations.edit', 'fr'));

        $this->assertFalse(app(LocaleRegistry::class)->isActive('fr'));
        $this->post('/locale', ['locale' => 'fr'])->assertSessionHasErrors('locale'); // hidden from visitors

        $this->saveDraft($translator, 'fr', 'public', 'home.faq_title', 'Ce que vous pouvez faire aujourd’hui');
        $this->actingAsStaff($owner)->post(route('admin.translations.publish', 'fr'));
        $this->actingAsStaff($owner)->patch(route('admin.locales.update', 'fr'), ['active' => 1])->assertSessionHas('status', 'locale-activated');

        app('translator')->setLoaded([]);
        $this->post('/locale', ['locale' => 'fr']);
        $this->get('/')
            ->assertSee('<html lang="fr" dir="ltr">', false)
            ->assertSee('Ce que vous pouvez faire aujourd’hui')
            ->assertSee(__('public.home.cta_start', [], 'en')); // untranslated keys fall back to English
    }

    public function test_translation_staff_can_preview_a_hidden_language(): void
    {
        Locale::create(['code' => 'fr', 'name' => 'French', 'native_name' => 'Français', 'direction' => 'ltr', 'plural_forms' => 3, 'is_active' => false]);
        $translator = $this->staff('translator');

        $this->actingAsStaff($translator)->post(route('admin.translations.preview', 'fr'))->assertRedirect(route('home'));
        $this->get('/')->assertSee('<html lang="fr" dir="ltr">', false)->assertSee(__('admin.translations.preview_stop', [], 'fr'));

        $this->post(route('admin.translations.preview.stop'));
        $this->get('/')->assertSee('<html lang="en" dir="ltr">', false);
    }

    public function test_a_preview_flag_is_ignored_for_accounts_without_translation_rights(): void
    {
        Locale::create(['code' => 'fr', 'name' => 'French', 'native_name' => 'Français', 'direction' => 'ltr', 'plural_forms' => 3, 'is_active' => false]);

        $this->actingAs(User::factory()->create())
            ->withSession(['locale_preview' => 'fr'])
            ->get('/')
            ->assertSee('<html lang="en" dir="ltr">', false);
    }

    public function test_translators_cannot_publish_restore_or_manage_languages(): void
    {
        $translator = $this->staff('translator');

        $this->actingAsStaff($translator)->post(route('admin.translations.publish', 'ar'))->assertForbidden();
        $this->actingAsStaff($translator)->post(route('admin.translations.restore', ['ar', 1]))->assertForbidden();
        $this->actingAsStaff($translator)->post(route('admin.locales.store'), ['code' => 'fr'])->assertForbidden();
        $this->actingAsStaff($translator)->patch(route('admin.locales.update', 'ar'), ['active' => 0])->assertForbidden();
    }

    public function test_other_staff_cannot_reach_translations(): void
    {
        $this->actingAsStaff($this->staff('support'))->get(route('admin.translations.index'))->assertForbidden();
    }

    public function test_the_overview_and_editor_render_with_completion(): void
    {
        $translator = $this->staff('translator');

        $this->actingAsStaff($translator)->get(route('admin.translations.index'))
            ->assertOk()
            ->assertSee('data-test="locale-ar"', false)
            ->assertSee('100%');

        $this->actingAsStaff($translator)->get(route('admin.translations.edit', ['ar', 'group' => 'ui', 'search' => 'nav.home']))
            ->assertOk()
            ->assertSee('data-test="row-ui.nav.home"', false);
    }
}
