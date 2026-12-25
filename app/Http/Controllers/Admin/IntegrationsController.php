<?php

namespace App\Http\Controllers\Admin;

use App\Billing\Instalments\InstalmentException;
use App\Billing\Instalments\InstalmentTesting;
use App\Billing\Instalments\TabbyClient;
use App\Billing\Instalments\TamaraClient;
use App\Http\Controllers\Controller;
use App\Jobs\TransferMediaJob;
use App\Mail\IntegrationTestMail;
use App\Services\Ai\GeminiClient;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\LoginCodes;
use App\Services\Auth\SocialProviders;
use App\Services\Auth\TawkedVerify;
use App\Services\Chats\ChatChannels;
use App\Settings\SecretStore;
use App\Settings\SettingsRegistry;
use App\Settings\SettingsService;
use App\Support\CloudStorage;
use App\Support\MediaTransfer;
use App\Support\UploadStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Integration status and keys. Keys are entered here and stored encrypted (ADR-013); a
 * saved key is never shown again, only masked, and replacing or removing one needs the
 * staff member's password again.
 */
class IntegrationsController extends Controller
{
    /** Secret => validation rules for a new value. */
    private const RULES = [
        'resend_api_key' => ['required', 'string', 'max:255', 'starts_with:re_'],
        'resend_webhook_secret' => ['required', 'string', 'max:255', 'starts_with:whsec_'],
        'gemini_api_key' => ['required', 'string', 'max:255'],
        'backup_archive_password' => ['required', 'string', 'min:12', 'max:255'],
        'r2_access_key_id' => ['required', 'string', 'max:128', 'alpha_num'],
        'r2_secret_access_key' => ['required', 'string', 'max:128', 'alpha_num'],
        'recaptcha_site_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/'],
        'recaptcha_secret_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/'],
        'google_maps_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/'],
        'google_client_id' => ['required', 'string', 'max:255', 'ends_with:.apps.googleusercontent.com'],
        'google_client_secret' => ['required', 'string', 'max:255'],
        'apple_client_id' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9.-]+$/'],
        'apple_team_id' => ['required', 'string', 'size:10', 'alpha_num'],
        'apple_key_id' => ['required', 'string', 'size:10', 'alpha_num'],
        'apple_private_key' => ['required', 'string', 'max:4000', 'regex:/BEGIN PRIVATE KEY/'],
        'ycloud_api_key' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+$/'],
        'tawked_api_key' => ['required', 'string', 'max:255', 'regex:/^tk_(live|test)_[A-Za-z0-9_-]+$/'],
        'ycloud_webhook_secret' => ['required', 'string', 'max:255'],
        'tabby_secret_key' => ['required', 'string', 'max:255', 'regex:/^sk_[A-Za-z0-9_\-]+$/'],
        'tamara_api_token' => ['required', 'string', 'max:4000', 'regex:/^[A-Za-z0-9_\-=.]+$/'],
        'tamara_notification_token' => ['required', 'string', 'max:1000', 'regex:/^[A-Za-z0-9_\-=.]+$/'],
        'x_api_key' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+$/'],
        'x_api_secret' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+$/'],
        'x_access_token' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+$/'],
        'x_access_secret' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+$/'],
    ];

    public function index(SettingsService $settings, SecretStore $secrets, CloudStorage $cloud, SocialProviders $socialProviders, TabbyClient $tabby, TamaraClient $tamara): View
    {
        return view('admin.integrations.index', [
            // The file storage settings (the R2 bucket), set here beside its keys.
            'storageDefinitions' => app(SettingsRegistry::class)->grouped()['storage'],
            'settingValues' => $settings->values(),
            // Where each kind of file is kept, how much of it is on this server, and its last copy.
            'places' => collect(CloudStorage::PLACES)->mapWithKeys(fn (string $place) => [$place => [
                'on_r2' => $cloud->keptOnR2($place),
                'server_bytes' => $cloud->serverBytes($place),
                'transfer' => Cache::get(MediaTransfer::statusKey($place)),
            ]])->all(),
            'instalments' => [
                'tabby' => ['enabled' => (bool) $settings->get('tabby.enabled'), 'merchant_code' => $tabby->merchantCode(), 'public_key' => $tabby->publicKey(), 'test' => $tabby->testMode()],
                'tamara' => ['enabled' => (bool) $settings->get('tamara.enabled'), 'environment' => $tamara->environment(), 'public_key' => $tamara->publicKey(), 'test' => $tamara->testMode()],
            ],
            'instalmentsTestLink' => app(InstalmentTesting::class)->link(),
            'integrations' => [
                'mail' => [
                    'configured' => config('mail.default') !== 'resend' || filled($secrets->get('resend_api_key')),
                    'secrets' => ['resend_api_key', 'resend_webhook_secret'],
                    'details' => ['mailer' => config('mail.default'), 'from' => config('mail.from.address')],
                ],
                'ai' => [
                    'configured' => filled($secrets->get('gemini_api_key')),
                    'secrets' => ['gemini_api_key'],
                    'details' => ['model' => $settings->get('ai.model')],
                ],
                'backups' => [
                    'configured' => filled($secrets->get('backup_archive_password')),
                    'secrets' => ['backup_archive_password'],
                    'details' => [],
                ],
                'storage' => [
                    'configured' => $cloud->ready(),
                    'secrets' => ['r2_access_key_id', 'r2_secret_access_key'],
                    'details' => [
                        'r2_account' => $settings->get('storage.r2_account_id'),
                        'r2_bucket' => $settings->get('storage.r2_bucket'),
                    ],
                ],
                'social' => [
                    'configured' => $socialProviders->enabled() !== [],
                    'secrets' => ['google_client_id', 'google_client_secret', 'apple_client_id', 'apple_team_id', 'apple_key_id', 'apple_private_key'],
                    'details' => [
                        'social_google' => $socialProviders->configured('google') ? __('admin.integrations.on') : __('admin.integrations.off'),
                        'social_google_redirect' => route('social.callback', 'google'),
                        'social_apple' => $socialProviders->configured('apple') ? __('admin.integrations.on') : __('admin.integrations.off'),
                        'social_apple_redirect' => route('social.callback', 'apple'),
                    ],
                ],
                // Tawked: the SMS codes for signing in with a phone (the sign-in window).
                'tawked' => [
                    'configured' => app(TawkedVerify::class)->configured(),
                    'secrets' => ['tawked_api_key'],
                    'details' => [
                        'tawked_status' => app(LoginCodes::class)->phoneSender() === 'tawked' ? __('admin.integrations.on') : __('admin.integrations.off'),
                        'tawked_mode' => app(TawkedVerify::class)->configured() ? __('admin.integrations.tawked.modes.'.(app(TawkedVerify::class)->testMode() ? 'test' : 'live')) : null,
                    ],
                ],
                // Tabby and Tamara: other ways to pay for a request, beside the transfer.
                'tabby' => [
                    'configured' => $tabby->configured(),
                    'secrets' => ['tabby_secret_key'],
                    'details' => [
                        'tabby_status' => $tabby->enabled() ? __('admin.integrations.on') : __('admin.integrations.off'),
                        'tabby_mode' => filled($secrets->get('tabby_secret_key')) ? __('admin.integrations.instalments.modes.'.($tabby->testMode() ? 'test' : 'live')) : null,
                    ],
                ],
                'tamara' => [
                    'configured' => $tamara->configured(),
                    'secrets' => ['tamara_api_token', 'tamara_notification_token'],
                    'details' => [
                        'tamara_status' => $tamara->enabled() ? __('admin.integrations.on') : __('admin.integrations.off'),
                        'tamara_environment' => __('admin.integrations.instalments.environments.'.$tamara->environment()),
                    ],
                ],
                'x' => [
                    'configured' => collect(['x_api_key', 'x_api_secret', 'x_access_token', 'x_access_secret'])->every(fn (string $name) => filled($secrets->get($name))),
                    'secrets' => ['x_api_key', 'x_api_secret', 'x_access_token', 'x_access_secret'],
                    'details' => [],
                ],
                'whatsapp' => [
                    'configured' => filled($secrets->get('ycloud_api_key')) && filled($secrets->get('ycloud_webhook_secret')),
                    'secrets' => ['ycloud_api_key', 'ycloud_webhook_secret'],
                    'details' => [
                        'whatsapp_webhook' => route('webhooks.ycloud'),
                        'whatsapp_number' => app(ChatChannels::class)->value('whatsapp', 'number') ?: null,
                    ],
                ],
                'maps' => [
                    'configured' => filled($secrets->get('google_maps_key')),
                    'secrets' => ['google_maps_key'],
                    'details' => [],
                ],
                'recaptcha' => [
                    'configured' => filled($secrets->get('recaptcha_site_key')) && filled($secrets->get('recaptcha_secret_key')),
                    'secrets' => ['recaptcha_site_key', 'recaptcha_secret_key'],
                    'details' => [
                        'recaptcha_contact' => $settings->get('security.recaptcha_contact') ? __('admin.integrations.on') : __('admin.integrations.off'),
                        'recaptcha_register' => $settings->get('security.recaptcha_register') ? __('admin.integrations.on') : __('admin.integrations.off'),
                        'recaptcha_comment' => $settings->get('security.recaptcha_comment') ? __('admin.integrations.on') : __('admin.integrations.off'),
                    ],
                ],
            ],
            'masked' => array_map(fn (string $name) => $this->mask($secrets->get($name)), array_combine(array_keys(SecretStore::SECRETS), array_keys(SecretStore::SECRETS))),
        ]);
    }

    public function saveSecret(Request $request, SecretStore $secrets, string $secret): RedirectResponse
    {
        $value = $request->validateWithBag($secret, ['value' => self::RULES[$secret]])['value'];
        $secrets->put($secret, trim($value), $request->user());

        return redirect()->route('admin.integrations.index')->with('status', 'secret-saved');
    }

    public function removeSecret(Request $request, SecretStore $secrets, string $secret): RedirectResponse
    {
        $secrets->forget($secret, $request->user());

        return redirect()->route('admin.integrations.index')->with('status', 'secret-removed');
    }

    public function testStorage(UploadStorage $uploads, CloudStorage $cloud, AuditLogger $audit): RedirectResponse
    {
        // The bucket itself once R2 is set up, whatever uses it; else the server's upload folder.
        $ok = $cloud->ready() ? $cloud->check() : $uploads->check();
        $audit->record('integrations.storage_test', metadata: ['r2' => $uploads->usesR2()], result: $ok ? 'success' : 'failure');

        return back()->with('status', $ok ? 'storage-test-ok' : 'storage-test-failed');
    }

    /** Copies the site pictures to R2 (or back) in the background, before switching where they are kept. */
    /**
     * Where each kind of file is kept. A kind moved to R2 (or back) starts copying in the
     * background; meanwhile its files are still read from where they were.
     */
    public function savePlaces(Request $request, CloudStorage $cloud, SettingsService $settings, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate(['places' => ['required', 'array'], 'places.*' => ['required', 'in:server,r2']]);
        $chosen = array_values(array_filter(CloudStorage::PLACES, fn (string $place) => ($data['places'][$place] ?? 'server') === 'r2'));

        if ($chosen !== [] && ! $cloud->ready()) {
            return back()->with('status', 'storage-places-not-ready');
        }

        $before = $cloud->onR2();
        $settings->update(['storage.r2_places' => $chosen], $request->user());

        foreach (array_diff(CloudStorage::PLACES, ['backups']) as $place) {
            $direction = match (true) {
                in_array($place, $chosen, true) && ! in_array($place, $before, true) => MediaTransfer::TO_R2,
                ! in_array($place, $chosen, true) && in_array($place, $before, true) => MediaTransfer::TO_SERVER,
                default => null,
            };
            if ($direction !== null) {
                Cache::forever(MediaTransfer::statusKey($place), ['direction' => $direction, 'state' => 'queued', 'copied' => 0, 'skipped' => 0, 'failed' => 0, 'finished_at' => null]);
                TransferMediaJob::dispatch($place, $direction);
            }
        }
        $audit->record('integrations.storage_places', metadata: ['r2' => $chosen, 'before' => $before]);

        return back()->with('status', 'storage-places-saved');
    }

    public function sendTestMail(Request $request, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();

        try {
            Mail::to($user)->locale(app()->getLocale())->send(new IntegrationTestMail);
            $audit->record('integrations.mail_test', metadata: ['mailer' => config('mail.default')]);

            return back()->with('status', 'mail-test-sent');
        } catch (Throwable $e) {
            Log::warning('Integration test mail failed.', ['mailer' => config('mail.default'), 'exception' => $e->getMessage()]);
            $audit->record('integrations.mail_test', metadata: ['mailer' => config('mail.default')], result: 'failure');

            return back()->with('status', 'mail-test-failed');
        }
    }

    /**
     * The Gemini model the AI features use (the "ai.model" setting).
     */
    public function saveAiModel(Request $request, SettingsService $settings): RedirectResponse
    {
        $data = $request->validate(['model' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._\-\/]+$/']]);
        $settings->update(['ai.model' => $data['model'] ?: null], $request->user());

        return back()->with('status', 'ai-model-saved');
    }

    /**
     * A tiny request to Gemini with the saved key and model.
     */
    public function testAi(GeminiClient $ai, AuditLogger $audit): RedirectResponse
    {
        $ok = $ai->configured() && $ai->for('connection_test')->text('Reply with the single word OK.', 'Connection test.', 0) !== null;
        $audit->record('integrations.ai_test', metadata: ['model' => $ai->model()], result: $ok ? 'success' : 'failure');

        return back()->with('status', $ok ? 'ai-test-ok' : 'ai-test-failed');
    }

    /** Tabby's or Tamara's options: on or off, the public key, and Tabby's merchant code or Tamara's environment. */
    public function saveInstalments(Request $request, SettingsService $settings, string $provider): RedirectResponse
    {
        $data = $request->validateWithBag($provider, ['enabled' => ['boolean']] + ($provider === 'tabby'
            ? ['merchant_code' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_\-]+$/'], 'public_key' => ['nullable', 'string', 'max:255', 'regex:/^pk_[A-Za-z0-9_\-]+$/']]
            : ['environment' => ['required', 'in:sandbox,production'], 'public_key' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\-]+$/']]));
        $settings->update([
            $provider.'.enabled' => $request->boolean('enabled'),
            $provider.'.public_key' => (string) ($data['public_key'] ?? ''),
            ...($provider === 'tabby' ? ['tabby.merchant_code' => (string) ($data['merchant_code'] ?? '')] : ['tamara.environment' => $data['environment']]),
        ], $request->user());

        return back()->with('status', $provider.'-saved');
    }

    /** Tells Tabby or Tamara where to send payment updates (our webhook address). */
    public function registerInstalmentsWebhook(AuditLogger $audit, string $provider): RedirectResponse
    {
        try {
            $provider === 'tabby' ? app(TabbyClient::class)->registerWebhook(route('webhooks.tabby')) : app(TamaraClient::class)->registerWebhook(route('webhooks.tamara'));
        } catch (InstalmentException $exception) {
            $audit->record('integrations.'.$provider.'_webhook', metadata: ['reason' => $exception->reason], result: 'failure');

            return back()->with('status', $provider.'-webhook-failed')->with('instalments-reason', $exception->reason);
        }
        $audit->record('integrations.'.$provider.'_webhook');

        return back()->with('status', $provider.'-webhook-ok');
    }

    private function mask(?string $secret): ?string
    {
        if (blank($secret)) {
            return null;
        }

        // Only the last four characters, and only for keys long enough that they reveal nothing useful.
        return strlen($secret) >= 16 ? '••••'.substr($secret, -4) : '••••';
    }
}
