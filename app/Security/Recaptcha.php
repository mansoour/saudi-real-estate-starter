<?php

namespace App\Security;

use App\Settings\SettingsService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Google reCAPTCHA v3 on public forms (contact, sign-up, blog comments): switched on per form in
 * Settings → Security once both keys are saved under Integrations. Google scores each
 * submission from 0 (bot) to 1 (person); scores below the minimum are refused. If Google
 * cannot be reached the form still works (logged), so an outage never blocks sign-ups.
 */
class Recaptcha
{
    public const FORMS = ['contact', 'register', 'comment', 'newsletter'];

    private const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

    public function __construct(private readonly SettingsService $settings) {}

    public function enabledFor(string $form): bool
    {
        return (bool) $this->settings->get('security.recaptcha_'.$form)
            && filled(config('services.recaptcha.site_key'))
            && filled(config('services.recaptcha.secret_key'));
    }

    public function siteKey(): ?string
    {
        return config('services.recaptcha.site_key');
    }

    public function passes(string $form, ?string $token, ?string $ip): bool
    {
        if (! $this->enabledFor($form)) {
            return true;
        }

        if (blank($token)) {
            return false;
        }

        try {
            $result = Http::asForm()->timeout(5)->post(self::VERIFY_URL, [
                'secret' => config('services.recaptcha.secret_key'),
                'response' => $token,
                'remoteip' => $ip,
            ])->throw()->json();
        } catch (Throwable $exception) {
            Log::warning('recaptcha.unreachable', ['form' => $form, 'message' => $exception->getMessage()]);

            return true;
        }

        $minimum = ((int) $this->settings->get('security.recaptcha_min_score')) / 10;

        return ($result['success'] ?? false) === true
            && ($result['action'] ?? null) === $form
            && (float) ($result['score'] ?? 0) >= $minimum;
    }
}
