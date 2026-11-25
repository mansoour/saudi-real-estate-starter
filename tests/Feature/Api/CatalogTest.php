<?php

namespace Tests\Feature\Api;

use App\Localization\LocaleRegistry;
use App\Models\Locale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_arabic_catalog_is_converted_for_vue_i18n(): void
    {
        $this->getJson('/api/v1/catalogs/ar')
            ->assertOk()
            ->assertHeader('ETag')
            ->assertJsonPath('data.locale', 'ar')
            ->assertJsonPath('data.direction', 'rtl')
            ->assertJsonPath('data.plural_forms', 6)
            ->assertJsonPath('data.messages.app.home.signed_in_as', 'مسجل الدخول باسم {name}')
            ->assertJsonPath('data.messages.errors.not_found', __('errors.not_found', [], 'ar'));
    }

    public function test_only_client_groups_are_published(): void
    {
        $messages = $this->getJson('/api/v1/catalogs/en')->json('data.messages');

        $this->assertSame(['app', 'errors', 'validation', 'extension', 'notifications'], array_keys($messages));
        $this->assertArrayNotHasKey('admin', $messages);
    }

    public function test_an_unchanged_catalog_answers_304(): void
    {
        $etag = $this->getJson('/api/v1/catalogs/en')->headers->get('ETag');

        $this->withHeader('If-None-Match', $etag)->get('/api/v1/catalogs/en')->assertStatus(304);
    }

    public function test_unknown_and_disabled_locales_are_not_found(): void
    {
        $this->getJson('/api/v1/catalogs/xx')->assertNotFound()->assertJsonPath('error.code', 'not_found');

        Locale::query()->whereKey('ar')->update(['is_active' => false]);
        app(LocaleRegistry::class)->flush();

        $this->getJson('/api/v1/catalogs/ar')->assertNotFound();
    }

    public function test_a_third_locale_added_as_data_is_served_without_code_changes(): void
    {
        Locale::create(['code' => 'fr', 'name' => 'French', 'native_name' => 'Français', 'direction' => 'ltr', 'plural_forms' => 2, 'is_active' => true, 'sort_order' => 3]);

        $this->getJson('/api/v1/catalogs/fr')->assertOk()->assertJsonPath('data.locale', 'fr');

        // The site immediately offers it; untranslated keys fall back to English.
        $this->post('/locale', ['locale' => 'fr']);
        $this->get('/')->assertSee('<html lang="fr" dir="ltr">', false)->assertSee(__('public.hero.scenes.workspace.title', [], 'en'));
    }
}
