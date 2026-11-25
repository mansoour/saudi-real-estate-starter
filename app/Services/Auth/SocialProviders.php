<?php

namespace App\Services\Auth;

use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;

/**
 * Google and Apple sign-in. Their keys are entered in administration → Integrations
 * (ADR-013); a provider is offered only once all of its keys are there.
 */
class SocialProviders
{
    /** Provider => the configuration it needs. */
    private const REQUIRED = [
        'google' => ['client_id', 'client_secret'],
        'apple' => ['client_id', 'team_id', 'key_id', 'private_key'],
    ];

    /**
     * @return list<string>
     */
    public function enabled(): array
    {
        return array_values(array_filter(array_keys(self::REQUIRED), fn (string $provider) => $this->configured($provider)));
    }

    public function configured(string $provider): bool
    {
        foreach (self::REQUIRED[$provider] ?? ['missing'] as $key) {
            if (blank(config("services.{$provider}.{$key}"))) {
                return false;
            }
        }

        return true;
    }

    /**
     * The provider, set up to return to this site. Apple answers with a cross-site POST that
     * carries no session cookie, so its nonce travels in an encrypted cookie instead.
     */
    public function driver(string $provider): Provider
    {
        config(["services.{$provider}.redirect" => route('social.callback', $provider)]);

        if ($provider === 'apple') {
            config(['services.apple.private_key' => self::pem((string) config('services.apple.private_key'))]);

            return Socialite::driver('apple')->stateless()->cookieNonce();
        }

        return Socialite::driver($provider);
    }

    /**
     * A .p8 key pasted into a one-line field loses its line breaks; rebuild the PEM block.
     */
    public static function pem(string $key): string
    {
        $body = preg_replace('/-----(BEGIN|END) [A-Z ]+-----|\s+/', '', $key);

        return "-----BEGIN PRIVATE KEY-----\n".chunk_split((string) $body, 64, "\n")."-----END PRIVATE KEY-----\n";
    }
}
