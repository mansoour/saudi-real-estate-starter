<?php

namespace Tests\Feature;

use App\Models\User;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_applicant_app_loads_for_guests_and_deep_links(): void
    {
        foreach (['/app', '/app/universities/compare', '/app/some/deep/link'] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertSee('id="app"', false)
                ->assertSee('data-bootstrap=', false);
        }
    }

    public function test_the_shell_carries_locale_and_direction_for_the_vue_app(): void
    {
        $response = $this->withSession(['locale' => 'ar'])->get('/app');

        $response->assertSee('<html lang="ar" dir="rtl">', false);
        $this->assertStringContainsString('&quot;locale&quot;:&quot;ar&quot;', $response->getContent());
        $this->assertStringContainsString('&quot;apiBase&quot;:&quot;/api/v1&quot;', $response->getContent());
    }

    public function test_the_ai_disclaimer_follows_the_setting(): void
    {
        $this->assertStringContainsString('&quot;aiDisclaimer&quot;:true', $this->get('/app')->getContent());

        app(SettingsService::class)->update(['ai.disclaimer' => false], User::factory()->create());

        $this->assertStringContainsString('&quot;aiDisclaimer&quot;:false', $this->get('/app')->getContent());
    }

    public function test_missing_assets_under_app_are_real_404s(): void
    {
        $this->get('/app/missing-chunk.js')->assertNotFound();
        $this->get('/app/images/logo.png')->assertNotFound();
    }

    public function test_the_catch_all_does_not_capture_api_or_admin_paths(): void
    {
        $this->getJson('/api/v1/does-not-exist')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found');

        $this->get('/admin/does-not-exist')->assertNotFound();
        $this->get('/does-not-exist')->assertNotFound();
    }
}
