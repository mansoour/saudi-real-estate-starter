<?php

namespace App\Settings;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Integration keys entered in administration (docs/decisions.md ADR-013), encrypted with
 * APP_KEY in `integration_secrets` and copied into configuration at start-up, so the code
 * reading `config('services.resend.key')` and the like works unchanged. Values are never
 * shown again after saving, only masked. The cache holds the encrypted values only.
 */
class SecretStore
{
    public const CACHE_KEY = 'saas.secrets.v1';

    /** Secret => the configuration value it fills. */
    public const SECRETS = [
        'resend_api_key' => 'services.resend.key',
        'resend_webhook_secret' => 'services.resend.webhook_secret',
        'gemini_api_key' => 'services.gemini.key',
        'backup_archive_password' => 'backup.backup.password',
        'r2_access_key_id' => 'services.r2.key',
        'r2_secret_access_key' => 'services.r2.secret',
        'recaptcha_site_key' => 'services.recaptcha.site_key',
        'recaptcha_secret_key' => 'services.recaptcha.secret_key',
        'tuwaiqpay_username' => 'services.tuwaiqpay.username',
        'tuwaiqpay_password' => 'services.tuwaiqpay.password',
        'tuwaiqpay_webhook_token' => 'services.tuwaiqpay.webhook_token',
        'paymob_secret_key' => 'services.paymob.secret_key',
        'paymob_public_key' => 'services.paymob.public_key',
        'paymob_hmac_secret' => 'services.paymob.hmac_secret',
        'paymob_api_key' => 'services.paymob.api_key',
        'tabby_secret_key' => 'services.tabby.secret_key',
        'tamara_api_token' => 'services.tamara.api_token',
        'tamara_notification_token' => 'services.tamara.notification_token',
        'google_maps_key' => 'services.google_maps.key',
        'google_client_id' => 'services.google.client_id',
        'google_client_secret' => 'services.google.client_secret',
        'apple_client_id' => 'services.apple.client_id',
        'apple_team_id' => 'services.apple.team_id',
        'apple_key_id' => 'services.apple.key_id',
        'apple_private_key' => 'services.apple.private_key',
        'ycloud_api_key' => 'services.ycloud.key',
        'ycloud_webhook_secret' => 'services.ycloud.webhook_secret',
        'tawked_api_key' => 'services.tawked.key',
        'x_api_key' => 'services.x.api_key',
        'x_api_secret' => 'services.x.api_secret',
        'x_access_token' => 'services.x.access_token',
        'x_access_secret' => 'services.x.access_secret',
    ];

    /** The .env names these used to have, read once by `secrets:import-env`. */
    public const ENV_NAMES = [
        'resend_api_key' => 'RESEND_API_KEY',
        'resend_webhook_secret' => 'RESEND_WEBHOOK_SECRET',
        'gemini_api_key' => 'GEMINI_API_KEY',
        'backup_archive_password' => 'BACKUP_ARCHIVE_PASSWORD',
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Fills configuration from the stored secrets. Safe before migrations have run.
     */
    public function apply(): void
    {
        try {
            foreach ($this->encrypted() as $name => $cipher) {
                if (isset(self::SECRETS[$name])) {
                    config([self::SECRETS[$name] => Crypt::decryptString($cipher)]);
                }
            }
        } catch (DecryptException $exception) {
            Log::error('secrets.decrypt_failed', ['message' => 'APP_KEY changed without APP_PREVIOUS_KEYS; re-enter the integration keys.']);
        } catch (Throwable) {
            // No database or table yet (installation, migrations): configuration stays empty.
        }
    }

    public function get(string $name): ?string
    {
        $value = config(self::SECRETS[$name]);

        return filled($value) ? (string) $value : null;
    }

    public function put(string $name, string $value, User $actor): void
    {
        DB::table('integration_secrets')->updateOrInsert(['key' => $name], [
            'value' => Crypt::encryptString($value), 'updated_by' => $actor->getKey(), 'updated_at' => now(), 'created_at' => now(),
        ]);
        $this->changed($name, $value, $actor, 'integrations.secret_saved');
    }

    public function forget(string $name, User $actor): void
    {
        DB::table('integration_secrets')->where('key', $name)->delete();
        $this->changed($name, null, $actor, 'integrations.secret_removed');
    }

    /**
     * @return array<string, string> name => encrypted value
     */
    private function encrypted(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => DB::table('integration_secrets')->pluck('value', 'key')->all());
    }

    private function changed(string $name, ?string $value, User $actor, string $action): void
    {
        Cache::forget(self::CACHE_KEY);
        config([self::SECRETS[$name] => $value]);
        // Mailers built with the old key are dropped; queue workers restart to load the new one.
        app('mail.manager')->purge('resend');
        Artisan::call('queue:restart');
        $this->audit->record($action, metadata: ['secret' => $name], actor: $actor);
    }
}
