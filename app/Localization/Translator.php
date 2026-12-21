<?php

namespace App\Localization;

use App\Branding\Branding;
use Illuminate\Translation\Translator as BaseTranslator;
use Throwable;

/**
 * Laravel's translator, plus: when a key exists in the fallback (English) catalog
 * but not in the requested locale, the English text is shown and the gap is
 * recorded for the admin missing-translation report; and `:brand` is the site's name.
 */
class Translator extends BaseTranslator
{
    private ?MissingTranslationRecorder $recorder = null;

    /** The language of the text being looked up, so `:brand` names the site in that language. */
    private ?string $lookupLocale = null;

    public function setMissingTranslationRecorder(?MissingTranslationRecorder $recorder): void
    {
        $this->recorder = $recorder;
    }

    public function get($key, array $replace = [], $locale = null, $fallback = true)
    {
        $previous = $this->lookupLocale;
        $this->lookupLocale = $locale ?: null;
        try {
            $line = parent::get($key, $replace, $locale, $fallback);
        } finally {
            $this->lookupLocale = $previous;
        }

        $locale = $locale ?: $this->locale;

        if ($fallback
            && $this->recorder !== null
            && $locale !== $this->fallback
            && ! $this->hasForLocale($key, $locale)
            && $this->hasForLocale($key, $this->fallback)) {
            $this->recorder->record($locale, $key);
        }

        return $line;
    }

    /**
     * Fills `:brand` with the site's name (Admin → Branding, else config/saas.php) when the
     * caller did not pass one, so any text can name the product without every caller knowing it.
     *
     * @param  string  $line
     * @param  array<string, mixed>  $replace
     * @return string
     */
    protected function makeReplacements($line, array $replace)
    {
        if (! array_key_exists('brand', $replace) && is_string($line) && stripos($line, ':brand') !== false) {
            $replace['brand'] = $this->brandName();
        }

        return parent::makeReplacements($line, $replace);
    }

    private function brandName(): string
    {
        $locale = $this->lookupLocale ?? $this->locale;
        try {
            return app(Branding::class)->name($locale);
        } catch (Throwable) {
            // Before the database is ready (installing, migrating): the configured name.
            return (string) (Branding::configuredName($locale) ?? Branding::configuredName('en') ?? config('app.name'));
        }
    }
}
