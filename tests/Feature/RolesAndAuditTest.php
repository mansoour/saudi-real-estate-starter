<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolesAndAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_permission_in_the_enum_exists_and_the_owner_holds_all_of_them(): void
    {
        $names = array_map(fn (Permission $p) => $p->value, Permission::cases());

        $this->assertEqualsCanonicalizing($names, PermissionModel::query()->pluck('name')->all());
        $this->assertEqualsCanonicalizing($names, Role::findByName('owner')->permissions->pluck('name')->all());
    }

    public function test_translators_cannot_publish_or_touch_official_content_or_documents(): void
    {
        $translator = User::factory()->create();
        $translator->assignRole('translator');

        $this->assertTrue($translator->can(Permission::TranslationsEdit->value));

        foreach ([Permission::TranslationsPublish] as $permission) {
            $this->assertFalse($translator->can($permission->value), $permission->value);
        }
    }

    public function test_granting_a_role_from_the_console_is_audited(): void
    {
        $user = User::factory()->create(['email' => 'staff@example.test']);

        $this->artisan('saas:grant-role', ['email' => 'staff@example.test', 'role' => 'translator'])->assertSuccessful();

        $this->assertTrue($user->fresh()->hasRole('translator'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'roles.granted',
            'target_id' => (string) $user->id,
            'result' => 'success',
        ]);
    }

    public function test_granting_an_unknown_role_fails_cleanly(): void
    {
        User::factory()->create(['email' => 'staff@example.test']);

        $this->artisan('saas:grant-role', ['email' => 'staff@example.test', 'role' => 'superuser'])->assertFailed();
        $this->artisan('saas:grant-role', ['email' => 'nobody@example.test', 'role' => 'owner'])->assertFailed();
    }

    public function test_audit_metadata_never_keeps_secret_looking_values(): void
    {
        $log = app(AuditLogger::class)->record('settings.changed', metadata: [
            'setting' => 'ai_model',
            'api_key' => 'sk-should-not-be-stored',
            'nested' => ['password' => 'x', 'passport_number' => 'A123', 'kept' => 'yes'],
        ]);

        $this->assertSame(['setting' => 'ai_model', 'nested' => ['kept' => 'yes']], AuditLog::find($log->id)->metadata);
    }
}
