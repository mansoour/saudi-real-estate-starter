<?php

namespace Tests\Feature;

use App\Localization\MissingTranslationRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MissingTranslationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_key_missing_in_arabic_falls_back_to_english_and_is_recorded(): void
    {
        app('translator')->addLines(['testing.only_english' => 'English only'], 'en');
        app()->setLocale('ar');

        $this->assertSame('English only', __('testing.only_english'));

        app(MissingTranslationRecorder::class)->flush();

        $this->assertDatabaseHas('missing_translations', ['locale' => 'ar', 'key' => 'testing.only_english', 'occurrences' => 1]);
    }

    public function test_repeat_sightings_increment_the_counter(): void
    {
        app('translator')->addLines(['testing.only_english' => 'English only'], 'en');
        app()->setLocale('ar');
        $recorder = app(MissingTranslationRecorder::class);

        __('testing.only_english');
        $recorder->flush();
        __('testing.only_english');
        __('testing.only_english');
        $recorder->flush();

        $this->assertSame(2, DB::table('missing_translations')->where('key', 'testing.only_english')->value('occurrences'));
    }

    public function test_translated_keys_and_english_requests_are_not_recorded(): void
    {
        app()->setLocale('ar');
        __('ui.nav.home');

        app()->setLocale('en');
        __('ui.nav.home');

        app(MissingTranslationRecorder::class)->flush();

        $this->assertDatabaseCount('missing_translations', 0);
    }
}
