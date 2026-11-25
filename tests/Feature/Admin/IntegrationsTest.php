<?php

namespace Tests\Feature\Admin;

use App\Mail\IntegrationTestMail;
use App\Settings\SecretStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class IntegrationsTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_keys_are_shown_masked_and_never_in_full(): void
    {
        $fakeKey = 'test-only-gemini-key-0000000000wxyz';
        config(['services.gemini.key' => $fakeKey, 'services.resend.key' => null]);

        $response = $this->actingAsStaff($this->staff('owner'))->get(route('admin.integrations.index'));

        $response->assertOk()
            ->assertSee('••••wxyz')
            ->assertDontSee($fakeKey)
            ->assertSee(__('admin.integrations.key_missing'));
    }

    public function test_a_missing_ai_key_is_reported_as_not_configured(): void
    {
        config(['services.gemini.key' => null]);

        $this->actingAsStaff($this->staff('owner'))->get(route('admin.integrations.index'))
            ->assertSee(__('admin.integrations.not_configured'));
    }

    public function test_the_test_email_goes_to_the_requesting_admin_and_is_audited(): void
    {
        Mail::fake();
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->from(route('admin.integrations.index'))
            ->post(route('admin.integrations.mail-test'))
            ->assertRedirect(route('admin.integrations.index'))
            ->assertSessionHas('status', 'mail-test-sent');

        Mail::assertSent(IntegrationTestMail::class, fn ($mail) => $mail->hasTo($owner->email));
        $this->assertDatabaseHas('audit_logs', ['action' => 'integrations.mail_test', 'result' => 'success']);
    }

    public function test_the_test_email_renders_in_both_languages(): void
    {
        $this->assertStringContainsString(__('admin.integrations.test_mail.heading', [], 'en'), (new IntegrationTestMail)->locale('en')->render());
        $this->assertStringContainsString(__('admin.integrations.test_mail.heading', [], 'ar'), (new IntegrationTestMail)->locale('ar')->render());
    }

    public function test_a_key_is_saved_encrypted_used_by_the_app_and_never_shown_again(): void
    {
        $owner = $this->staff('owner');
        $key = 're_fixture_test_only_key_0000wxyz';

        $this->actingAsStaff($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put(route('admin.integrations.secrets.save', 'resend_api_key'), ['value' => $key])
            ->assertRedirect(route('admin.integrations.index'));

        $stored = DB::table('integration_secrets')->where('key', 'resend_api_key')->value('value');
        $this->assertNotSame($key, $stored);
        $this->assertSame($key, Crypt::decryptString($stored));
        $this->assertSame($key, config('services.resend.key'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'integrations.secret_saved']);
        $this->assertStringNotContainsString($key, (string) DB::table('audit_logs')->where('action', 'integrations.secret_saved')->value('metadata'));

        // A fresh start (new request, worker) reads it from the store.
        config(['services.resend.key' => null]);
        app(SecretStore::class)->apply();
        $this->assertSame($key, config('services.resend.key'));

        $this->actingAsStaff($owner)->get(route('admin.integrations.index'))->assertSee('••••wxyz')->assertDontSee($key);

        $this->actingAsStaff($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('admin.integrations.secrets.remove', 'resend_api_key'));
        $this->assertDatabaseMissing('integration_secrets', ['key' => 'resend_api_key']);
        $this->assertNull(config('services.resend.key'));
    }

    public function test_changing_a_key_needs_the_password_again_and_a_valid_value(): void
    {
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->put(route('admin.integrations.secrets.save', 'resend_api_key'), ['value' => 're_fixture'])
            ->assertRedirect(route('password.confirm'));

        $this->actingAsStaff($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put(route('admin.integrations.secrets.save', 'resend_api_key'), ['value' => 'not-a-resend-key'])
            ->assertSessionHasErrorsIn('resend_api_key', 'value');
        $this->assertDatabaseMissing('integration_secrets', ['key' => 'resend_api_key']);
    }

    public function test_keys_still_in_env_are_imported_once(): void
    {
        $path = storage_path('framework/testing/fixture.env');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, "APP_NAME=Fixture\nGEMINI_API_KEY=fixture-gemini-from-env\nRESEND_API_KEY=\n");

        try {
            $this->artisan('secrets:import-env', ['--path' => $path])->assertSuccessful();
            File::put($path, "GEMINI_API_KEY=fixture-changed-later\n");
            $this->artisan('secrets:import-env', ['--path' => $path])->assertSuccessful();
        } finally {
            File::delete($path);
        }

        // Imported once; a key already stored is kept, and empty values are skipped.
        $this->assertSame('fixture-gemini-from-env', Crypt::decryptString(DB::table('integration_secrets')->where('key', 'gemini_api_key')->value('value')));
        $this->assertDatabaseMissing('integration_secrets', ['key' => 'resend_api_key']);
    }

    public function test_only_settings_managers_can_see_integrations(): void
    {
        $support = $this->staff('support');

        $this->actingAsStaff($support)->get(route('admin.integrations.index'))->assertForbidden();
        $this->actingAsStaff($support)->post(route('admin.integrations.mail-test'))->assertForbidden();
    }
}
