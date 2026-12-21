<?php

namespace App\Http\Controllers\Admin;

use App\Billing\Payments\InstalmentException;
use App\Billing\Payments\PaymobClient;
use App\Billing\Payments\PaymobException;
use App\Billing\Payments\TabbyClient;
use App\Billing\Payments\TamaraClient;
use App\Billing\Payments\TuwaiqPayClient;
use App\Billing\Payments\TuwaiqPayException;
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
use Illuminate\Support\Str;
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
        'tuwaiqpay_username' => ['required', 'string', 'max:255'],
        'tuwaiqpay_password' => ['required', 'string', 'max:255'],
        'tuwaiqpay_webhook_token' => ['required', 'string', 'min:32', 'max:128', 'alpha_num'],
        'paymob_secret_key' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\-]+$/'],
        'paymob_public_key' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\-]+$/'],
        'paymob_hmac_secret' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_\-]+$/'],
        'paymob_api_key' => ['required', 'string', 'max:2000', 'regex:/^[A-Za-z0-9_\-=.]+$/'],
        'tabby_secret_key' => ['required', 'string', 'max:255', 'starts_with:sk_', 'regex:/^[A-Za-z0-9_\-]+$/'],
        'tamara_api_token' => ['required', 'string', 'max:4000', 'regex:/^[A-Za-z0-9_\-=.]+$/'],
        'tamara_notification_token' => ['required', 'string', 'max:1000', 'regex:/^[A-Za-z0-9_\-=.]+$/'],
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
        'x_api_key' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+$/'],
        'x_api_secret' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+$/'],
        'x_access_token' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+$/'],
        'x_access_secret' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+$/'],
    ];

    /** The Tuwaiq Pay options saved from the payments card (settings group "payments"). */
    private const PAYMENT_SETTINGS = ['payments.enabled', 'payments.environment', 'payments.username_type', 'payments.methods', 'payments.bill_days', 'payments.include_vat'];

    public function index(SettingsService $settings, SecretStore $secrets, CloudStorage $cloud, TuwaiqPayClient $tuwaiqPay, PaymobClient $paymob, SocialProviders $socialProviders): View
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
                // Paymob: the online payment in use (Tuwaiq Pay is kept below, switched off).
                'paymob' => [
                    'configured' => $paymob->configured(),
                    'secrets' => ['paymob_secret_key', 'paymob_public_key', 'paymob_hmac_secret', 'paymob_api_key'],
                    'details' => [
                        'paymob_status' => $paymob->enabled() && $settings->get('payments.provider') === 'paymob' ? __('admin.integrations.on') : __('admin.integrations.off'),
                        'paymob_callback' => route('webhooks.paymob'),
                    ],
                ],
                // Tabby and Tamara: instalments for shop orders, beside the card payment above.
                'tabby' => [
                    'configured' => app(TabbyClient::class)->configured(),
                    'secrets' => ['tabby_secret_key'],
                    'details' => [
                        'tabby_status' => app(TabbyClient::class)->enabled() ? __('admin.integrations.on') : __('admin.integrations.off'),
                        'tabby_mode' => filled($secrets->get('tabby_secret_key')) ? __('admin.integrations.instalments.modes.'.(app(TabbyClient::class)->testMode() ? 'test' : 'live')) : null,
                        'tabby_webhook' => route('webhooks.tabby'),
                    ],
                ],
                'tamara' => [
                    'configured' => app(TamaraClient::class)->configured(),
                    'secrets' => ['tamara_api_token', 'tamara_notification_token'],
                    'details' => [
                        'tamara_status' => app(TamaraClient::class)->enabled() ? __('admin.integrations.on') : __('admin.integrations.off'),
                        'tamara_environment' => __('admin.integrations.instalments.environments.'.app(TamaraClient::class)->environment()),
                        'tamara_webhook' => route('webhooks.tamara'),
                    ],
                ],
                'payments' => [
                    'configured' => $tuwaiqPay->configured(),
                    'secrets' => ['tuwaiqpay_username', 'tuwaiqpay_password'],
                    'details' => [
                        'payments_status' => $tuwaiqPay->enabled() ? __('admin.integrations.on') : __('admin.integrations.off'),
                        'payments_environment' => __('admin.integrations.payments.environments.'.$tuwaiqPay->environment()),
                        'payments_webhook' => filled($secrets->get('tuwaiqpay_webhook_token')) ? __('admin.integrations.payments.webhook_set') : __('admin.integrations.payments.webhook_missing'),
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
            'paymob' => [
                'enabled' => (bool) $settings->get('paymob.enabled'),
                'embedded' => (bool) $settings->get('paymob.embedded'),
                'provider' => $settings->get('payments.provider') === 'tuwaiqpay' ? 'tuwaiqpay' : 'paymob',
                'card' => (string) $settings->get('paymob.card_integration_id'),
                'apple' => (string) $settings->get('paymob.applepay_integration_id'),
                'apple_file' => filled($settings->get('paymob.apple_domain_file')),
            ],
            'instalments' => [
                'tabby' => ['enabled' => (bool) $settings->get('tabby.enabled'), 'merchant_code' => (string) $settings->get('tabby.merchant_code')],
                'tamara' => ['enabled' => (bool) $settings->get('tamara.enabled'), 'environment' => app(TamaraClient::class)->environment()],
            ],
            'payments' => [
                'values' => array_combine(self::PAYMENT_SETTINGS, array_map(fn (string $key) => $settings->get($key), self::PAYMENT_SETTINGS)),
                'methods' => TuwaiqPayClient::METHODS,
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

    /**
     * Tuwaiq Pay options: on/off, test or live environment, login type, payment methods,
     * how long a bill stays payable and VAT.
     */
    public function savePayments(Request $request, SettingsService $settings): RedirectResponse
    {
        $data = $request->validateWithBag('payments', [
            'enabled' => ['boolean'],
            'environment' => ['required', 'in:uat,production'],
            'username_type' => ['required', 'in:MOBILE,EMAIL'],
            'methods' => ['required', 'array', 'min:1'],
            'methods.*' => ['in:'.implode(',', TuwaiqPayClient::METHODS)],
            'bill_days' => ['required', 'integer', 'min:1', 'max:30'],
            'include_vat' => ['boolean'],
        ]);

        $settings->update([
            'payments.enabled' => $request->boolean('enabled'),
            'payments.environment' => $data['environment'],
            'payments.username_type' => $data['username_type'],
            'payments.methods' => implode(',', array_values(array_intersect(TuwaiqPayClient::METHODS, $data['methods']))),
            'payments.bill_days' => (int) $data['bill_days'],
            'payments.include_vat' => $request->boolean('include_vat'),
        ], $request->user());

        return back()->with('status', 'payments-saved');
    }

    /**
     * Paymob options: on or off, which provider takes online payments (one at a time), and the
     * integration ids from Paymob's dashboard (cards, and Apple Pay when it has one).
     */
    public function savePaymob(Request $request, SettingsService $settings): RedirectResponse
    {
        $data = $request->validateWithBag('paymob', [
            'enabled' => ['boolean'],
            'embedded' => ['boolean'],
            'provider' => ['required', 'in:paymob,tuwaiqpay'],
            'card_integration_id' => ['nullable', 'string', 'max:20', 'regex:/^\d+$/'],
            'applepay_integration_id' => ['nullable', 'string', 'max:20', 'regex:/^\d+$/'],
            'apple_domain_file' => ['nullable', 'file', 'max:20'],
            'remove_apple_domain_file' => ['boolean'],
        ]);
        // Apple's domain verification file, kept as its text (Apple's file is plain hex text, a few KB).
        $appleFile = $request->file('apple_domain_file');
        if ($appleFile && ! preg_match('/^[\x20-\x7E\r\n]+$/', (string) $appleFile->getContent())) {
            return back()->withErrors(['apple_domain_file' => __('admin.integrations.paymob.apple_domain_invalid')], 'paymob');
        }
        $settings->update([
            'paymob.enabled' => $request->boolean('enabled'),
            'paymob.embedded' => $request->boolean('embedded'),
            'payments.provider' => $data['provider'],
            'paymob.card_integration_id' => (string) ($data['card_integration_id'] ?? ''),
            'paymob.applepay_integration_id' => (string) ($data['applepay_integration_id'] ?? ''),
            ...($appleFile ? ['paymob.apple_domain_file' => trim((string) $appleFile->getContent())] : ($request->boolean('remove_apple_domain_file') ? ['paymob.apple_domain_file' => ''] : [])),
        ], $request->user());

        return back()->with('status', 'paymob-saved');
    }

    /** Tabby's or Tamara's options: on or off, and Tabby's merchant code or Tamara's environment. */
    public function saveInstalments(Request $request, SettingsService $settings, string $provider): RedirectResponse
    {
        $data = $request->validateWithBag($provider, $provider === 'tabby'
            ? ['enabled' => ['boolean'], 'merchant_code' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_\-]*$/']]
            : ['enabled' => ['boolean'], 'environment' => ['required', 'in:sandbox,production']]);
        $settings->update($provider === 'tabby'
            ? ['tabby.enabled' => $request->boolean('enabled'), 'tabby.merchant_code' => trim((string) ($data['merchant_code'] ?? ''))]
            : ['tamara.enabled' => $request->boolean('enabled'), 'tamara.environment' => $data['environment']], $request->user());

        return back()->with('status', $provider.'-saved');
    }

    /** Tells Tabby or Tamara where to send payment updates (our webhook address). */
    public function registerInstalmentsWebhook(AuditLogger $audit, string $provider): RedirectResponse
    {
        try {
            $provider === 'tabby' ? app(TabbyClient::class)->registerWebhook(route('webhooks.tabby')) : app(TamaraClient::class)->registerWebhook(route('webhooks.tamara'));
            $audit->record('integrations.'.$provider.'_webhook');

            return back()->with('status', $provider.'-webhook-ok');
        } catch (InstalmentException $exception) {
            $audit->record('integrations.'.$provider.'_webhook', metadata: ['reason' => $exception->reason], result: 'failure');

            return back()->with('status', $provider.'-webhook-failed')->with('instalments-reason', $exception->reason);
        }
    }

    /** Signs in to Paymob with the API key (needed only for reading payments back). */
    public function testPaymob(PaymobClient $paymob, AuditLogger $audit): RedirectResponse
    {
        try {
            $paymob->testConnection();
            $audit->record('integrations.paymob_test');

            return back()->with('status', 'paymob-test-ok');
        } catch (PaymobException $exception) {
            $audit->record('integrations.paymob_test', metadata: ['reason' => $exception->reason], result: 'failure');

            return back()->with('status', 'paymob-test-failed')->with('paymob-reason', $exception->reason);
        }
    }

    /** Signs in to Tuwaiq Pay with the saved login. */
    public function testPayments(TuwaiqPayClient $tuwaiqPay, AuditLogger $audit): RedirectResponse
    {
        try {
            $tuwaiqPay->testConnection();
            $audit->record('integrations.payments_test', metadata: ['environment' => $tuwaiqPay->environment()]);

            return back()->with('status', 'payments-test-ok');
        } catch (TuwaiqPayException $exception) {
            $audit->record('integrations.payments_test', metadata: ['environment' => $tuwaiqPay->environment(), 'reason' => $exception->reason], result: 'failure');

            return back()->with('status', 'payments-test-failed')->with('payments-reason', $exception->reason);
        }
    }

    /**
     * A new secret webhook address. Tuwaiq Pay registers it through their support, so the
     * full address is shown once, to copy and send them; making a new one stops the old one.
     */
    public function generateWebhook(Request $request, SecretStore $secrets): RedirectResponse
    {
        $token = Str::random(48);
        $secrets->put('tuwaiqpay_webhook_token', $token, $request->user());

        return back()->with('status', 'payments-webhook-created')->with('payments-webhook-url', route('webhooks.tuwaiqpay', $token));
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
