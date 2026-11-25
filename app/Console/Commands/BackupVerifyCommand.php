<?php

namespace App\Console\Commands;

use App\Operations\BackupRestoreCheck;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('saas:backup-verify')]
#[Description('Restore the newest backup into the scratch database, compare it with the live schema, then empty the scratch database')]
class BackupVerifyCommand extends Command
{
    public function handle(BackupRestoreCheck $check, AuditLogger $audit): int
    {
        $result = $check->run();
        $audit->record('operations.restore_checked', metadata: ['backup' => $result['backup'], 'tables' => $result['tables'], 'error' => $result['error']], result: $result['ok'] ? 'success' : 'failure');

        if (! $result['ok']) {
            $this->error("Restore check failed: {$result['error']}.");

            return self::FAILURE;
        }

        $this->info("Restored {$result['backup']} from disk {$result['disk']}: {$result['tables']} tables (live: {$result['live_tables']}), {$result['users']} accounts.");

        return self::SUCCESS;
    }
}
