<?php

namespace Tests\Feature;

use App\Models\ExtensionPairing;
use App\Models\SupportConversation;
use App\Models\User;
use App\Notifications\OperationsAlert;
use App\Notifications\QueuedVerifyEmail;
use App\Operations\BackupRestoreCheck;
use App\Operations\HealthReport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;
use ZipArchive;

class OperationsTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private string $scratchDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('backups');
        config(['backup.backup.destination.disks' => ['backups'], 'saas.operations.alert_email' => 'ops@example.test']);
    }

    protected function tearDown(): void
    {
        if (isset($this->scratchDatabase) && is_file($this->scratchDatabase)) {
            DB::purge('restore_check');
            unlink($this->scratchDatabase);
        }

        parent::tearDown();
    }

    /**
     * Stores a fictional backup archive containing the given SQL dump.
     */
    private function storeBackup(string $sql): void
    {
        $path = tempnam(sys_get_temp_dir(), 'saas-backup');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('db-dumps/mariadb-saas.sql', $sql);
        $zip->close();

        Storage::disk('backups')->put('saas/'.now()->format('Y-m-d-H-i-s').'.zip', file_get_contents($path));
        unlink($path);
    }

    private function useScratchDatabase(): void
    {
        $this->scratchDatabase = storage_path('framework/testing/restore-check-'.getmypid().'.sqlite');
        @mkdir(dirname($this->scratchDatabase), 0777, true);
        touch($this->scratchDatabase);
        config(['database.connections.restore_check' => ['driver' => 'sqlite', 'database' => $this->scratchDatabase, 'prefix' => '', 'foreign_key_constraints' => false]]);
        DB::purge('restore_check');
    }

    /**
     * @return array<string, string>
     */
    private function statuses(): array
    {
        return collect(app(HealthReport::class)->checks())->mapWithKeys(fn ($c) => [$c['check'].'.'.$c['message'] => $c['status']])->all();
    }

    public function test_the_health_page_is_for_settings_managers_only(): void
    {
        $this->actingAsStaff($this->staff('owner'))->get(route('admin.health.index'))
            ->assertOk()
            ->assertSee(__('admin.health.checks.scheduler'))
            ->assertSee('data-status="failed"', false);

        $translator = $this->staff('translator');
        $this->actingAsStaff($translator)->get(route('admin.health.index'))->assertForbidden();
        $this->actingAsStaff($translator)->get(route('admin.dashboard'))->assertDontSee(route('admin.health.index'));
    }

    public function test_the_scheduler_and_queue_checks_detect_stalls(): void
    {
        $this->assertSame('failed', $this->statuses()['scheduler.never_ran']);

        Cache::forever(HealthReport::HEARTBEAT_KEY, now()->timestamp);
        $this->assertSame('ok', $this->statuses()['scheduler.running']);

        Cache::forever(HealthReport::HEARTBEAT_KEY, now()->subMinutes(20)->timestamp);
        $this->assertSame('failed', $this->statuses()['scheduler.stale']);

        config(['queue.default' => 'database']);
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subHour()->timestamp, 'created_at' => now()->subHour()->timestamp]);
        $this->assertSame('failed', $this->statuses()['queue.stuck']);
    }

    public function test_backups_must_be_recent_and_production_needs_encryption_and_a_second_disk(): void
    {
        $this->assertSame('failed', $this->statuses()['backup.missing']);

        $this->storeBackup('-- fixture');
        $this->assertSame('ok', $this->statuses()['backup.recent']);
        $this->assertSame('warning', $this->statuses()['backup_offsite.single_disk']);

        $this->app['env'] = 'production';
        $statuses = $this->statuses();
        $this->assertSame('failed', $statuses['backup_offsite.single_disk']);
        $this->assertSame('failed', $statuses['backup_encryption.no_password']);
    }

    public function test_a_missing_alert_address_is_flagged_and_nobody_is_emailed(): void
    {
        Notification::fake();
        config(['saas.operations.alert_email' => null]);

        $this->assertSame('warning', $this->statuses()['environment.no_alert_email']);
        $this->artisan('saas:ops-check')->assertFailed();

        Notification::assertNothingSent();
    }

    public function test_ops_check_emails_new_failures_once(): void
    {
        Notification::fake();

        $this->artisan('saas:ops-check')->assertFailed();
        $this->artisan('saas:ops-check')->assertFailed();

        Notification::assertSentOnDemandTimes(OperationsAlert::class, 1);
        Notification::assertSentOnDemand(OperationsAlert::class, function (OperationsAlert $alert, array $channels, AnonymousNotifiable $notifiable) {
            return $notifiable->routes['mail'] === 'ops@example.test'
                && collect($alert->failures)->pluck('check')->contains('scheduler');
        });
    }

    public function test_the_restore_check_imports_the_newest_backup_and_then_empties_the_scratch_database(): void
    {
        $this->useScratchDatabase();
        // As a dump writes it: comments, and statements over several lines or on one.
        $sql = collect(Schema::getTableListing(DB::getDriverName() === 'sqlite' ? null : DB::getDatabaseName(), false))
            ->map(fn (string $table) => "-- Table {$table}\nCREATE TABLE \"{$table}\" (\n  id integer\n);")
            ->push('INSERT INTO "users" (id) VALUES (1);')
            ->implode("\n");
        $this->storeBackup($sql);
        // A check that stopped before cleaning up left its work folder behind.
        $leftover = storage_path('app/restore-check-fixture');
        File::ensureDirectoryExists($leftover);

        $this->artisan('saas:backup-verify')->assertSuccessful();

        $result = Cache::get(BackupRestoreCheck::CACHE_KEY);
        $this->assertTrue($result['ok']);
        $this->assertSame(1, $result['users']);
        $this->assertSame([], Schema::connection('restore_check')->getTableListing(schemaQualified: false));
        $this->assertDirectoryDoesNotExist($leftover);
        $this->assertSame('ok', $this->statuses()['restore.passed']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'operations.restore_checked', 'result' => 'success']);
    }

    public function test_the_restore_check_refuses_the_live_database_and_reports_missing_backups(): void
    {
        config(['database.connections.restore_check.database' => config('database.connections.'.config('database.default').'.database')]);
        $this->artisan('saas:backup-verify')->assertFailed();
        $this->assertSame('live_target', Cache::get(BackupRestoreCheck::CACHE_KEY)['error']);

        $this->useScratchDatabase();
        $this->artisan('saas:backup-verify')->assertFailed();
        $this->assertSame('no_backup', Cache::get(BackupRestoreCheck::CACHE_KEY)['error']);
        $this->assertSame('failed', $this->statuses()['restore.failed']);
    }

    public function test_old_resolved_messages_and_expired_pairings_are_pruned(): void
    {
        $old = SupportConversation::factory()->resolved()->message('Fixture old')->create(['resolved_at' => now()->subDays(200)]);
        $recent = SupportConversation::factory()->resolved()->create(['resolved_at' => now()->subDays(10)]);
        $open = SupportConversation::factory()->create(['created_at' => now()->subYears(2)]);
        ExtensionPairing::create(['user_code' => 'AAAABBBB', 'secret_hash' => str_repeat('a', 64), 'expires_at' => now()->subDays(2)]);
        ExtensionPairing::create(['user_code' => 'CCCCDDDD', 'secret_hash' => str_repeat('b', 64), 'expires_at' => now()->addMinutes(5)]);

        $this->artisan('model:prune', ['--model' => [SupportConversation::class, ExtensionPairing::class]])->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
        $this->assertModelExists($open);
        $this->assertSame(['CCCCDDDD'], ExtensionPairing::query()->pluck('user_code')->all());
    }

    public function test_verification_email_is_queued_and_security_headers_are_sent(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $user->sendEmailVerificationNotification();

        Notification::assertSentTo($user, QueuedVerifyEmail::class);
        $this->assertInstanceOf(ShouldQueue::class, new QueuedVerifyEmail);

        $this->get('/')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->get('/up')->assertOk();
    }
}
