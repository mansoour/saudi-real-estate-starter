<?php

namespace Tests\Feature\Admin;

use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class AuditLogViewerTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_each_action_shows_in_words_with_its_code_and_every_recorded_action_has_words(): void
    {
        $owner = $this->staff('owner');
        app(AuditLogger::class)->record('campaign_link.created', $owner, actor: $owner);

        $this->actingAsStaff($owner)->withSession(['locale' => 'ar'])->get(route('admin.audit.index'))->assertOk()
            ->assertSee('إنشاء رابط حملة')->assertSee('dir="ltr">campaign_link.created</span>', false)
            ->assertSee('إنشاء رابط حملة · campaign_link.created');

        // Every action the code records, written out or built from a known prefix, has words in both languages.
        $codes = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path())) as $file) {
            if ($file->getExtension() === 'php' && preg_match_all("/->record\\(\\s*'([a-z0-9_]+\\.[a-z0-9_]+)'\\s*[,)]/", (string) file_get_contents($file->getPathname()), $found)) {
                $codes = [...$codes, ...$found[1]];
            }
        }
        $this->assertNotEmpty($codes);
        foreach (array_unique($codes) as $code) {
            foreach (['en', 'ar'] as $locale) {
                $this->assertTrue(Lang::has('admin.audit.actions.'.$code, $locale, false), "No {$locale} words for the audit action {$code}");
            }
        }
    }

    public function test_the_owner_sees_entries_newest_first_with_filters(): void
    {
        $owner = $this->staff('owner');
        $audit = app(AuditLogger::class);
        $audit->record('roles.granted', $owner, ['role' => 'translator'], actor: $owner);
        $audit->record('mfa.reset', $owner, ['via' => 'console'], actor: $owner);

        $this->actingAsStaff($owner)->get(route('admin.audit.index'))
            ->assertOk()
            ->assertSeeInOrder(['data-test="audit-row"', 'mfa.reset', 'data-test="audit-row"', 'roles.granted'], false);

        // The task list offers each kind of task whole; choosing one keeps only its entries.
        $this->actingAsStaff($owner)->get(route('admin.audit.index', ['action' => 'mfa.']))
            ->assertOk()
            ->assertSee('<option value="mfa." selected>', false)
            ->assertSee('dir="ltr">mfa.reset</span>', false)
            ->assertDontSee('dir="ltr">roles.granted</span>', false);
    }

    public function test_staff_without_audit_permission_cannot_open_it_or_see_the_link(): void
    {
        $translator = $this->staff('translator');

        $this->actingAsStaff($translator)->get(route('admin.audit.index'))->assertForbidden();
        $this->actingAsStaff($translator)->get(route('admin.dashboard'))->assertDontSee(route('admin.audit.index'));
    }

    public function test_the_viewer_requires_two_factor(): void
    {
        $owner = $this->staff('owner');

        $this->actingAs($owner)->get(route('admin.audit.index'))->assertRedirect(route('admin.mfa.challenge'));
    }
}
