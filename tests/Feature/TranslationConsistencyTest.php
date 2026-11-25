<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

/**
 * Guards the repository's own catalogs: every active locale is complete, and the
 * Vue app's bundled catalogs match the Laravel language files they come from.
 */
class TranslationConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_arabic_is_complete_with_matching_placeholders_and_plural_forms(): void
    {
        $this->artisan('translations:check')->assertSuccessful();
    }

    /**
     * A missing key renders as the key itself, so page tests comparing against __() pass
     * anyway; this catches literal keys in views and code that no language file has.
     */
    public function test_every_literal_key_used_in_views_and_code_exists_in_english_and_arabic(): void
    {
        $groups = array_map(fn (string $file) => basename($file, '.php'), glob(lang_path('en/*.php')));
        $files = [...File::allFiles(resource_path('views')), ...File::allFiles(app_path())];
        $missing = [];

        foreach ($files as $file) {
            preg_match_all("/(?:__|trans|trans_choice|@lang)\(\s*'([a-z_]+\.[A-Za-z0-9_.\-]+)'/", $file->getContents(), $matches);

            foreach ($matches[1] as $key) {
                if (str_ends_with($key, '.') || str_ends_with($key, '_') || ! in_array(strtok($key, '.'), $groups, true)) {
                    continue;
                }

                foreach (['en', 'ar'] as $locale) {
                    if (! Lang::has($key, $locale, false)) {
                        $missing[] = "{$locale} {$key} ({$file->getRelativePathname()})";
                    }
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)));
    }

    public function test_bundled_vue_catalogs_are_up_to_date(): void
    {
        $this->artisan('catalog:export', ['--check' => true])->assertSuccessful();
    }

    public function test_edits_published_in_administration_never_enter_the_bundled_catalogs(): void
    {
        DB::table('translation_publications')->insert([
            'locale' => 'ar', 'version' => 1, 'lines' => json_encode(['app' => ['finder.title' => 'Fixture published title']]),
        ]);

        $this->artisan('catalog:export', ['--check' => true])->assertSuccessful();
    }
}
