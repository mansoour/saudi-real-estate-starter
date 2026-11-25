<?php

namespace App\Operations;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Spatie\Backup\BackupDestination\BackupDestination;
use Throwable;
use ZipArchive;

/**
 * Proves the newest backup can be restored (architecture §11: "test restore, not
 * merely backup creation"): opens the encrypted archive, imports its database dump
 * into the scratch `restore_check` database, compares it with the live schema, then
 * empties the scratch database again so no second copy of member data remains.
 * The dump is read one statement at a time, so a large database fits in memory.
 */
class BackupRestoreCheck
{
    public const CACHE_KEY = 'ops.restore_check';

    /**
     * @return array{ok: bool, checked_at: int, backup: string|null, disk: string|null, tables: int, live_tables: int, users: int|null, error: string|null}
     */
    public function run(): array
    {
        $result = ['ok' => false, 'checked_at' => now()->timestamp, 'backup' => null, 'disk' => null, 'tables' => 0, 'live_tables' => 0, 'users' => null, 'error' => null];
        $this->removeLeftoverWorkDirs();
        $workDir = storage_path('app/restore-check-'.bin2hex(random_bytes(4)));

        try {
            $this->assertSafeTarget();

            $disk = (string) collect(config('backup.backup.destination.disks'))->first();
            $backup = BackupDestination::create($disk, config('backup.backup.name'))->newestBackup()
                ?? throw new RuntimeException('no_backup');
            $result['backup'] = basename($backup->path());
            $result['disk'] = $disk;

            File::ensureDirectoryExists($workDir);
            $zipPath = "{$workDir}/backup.zip";
            $stream = $backup->stream();
            file_put_contents($zipPath, $stream);
            is_resource($stream) && fclose($stream);

            $dumpPath = $this->extractDump($zipPath, $workDir);
            $restore = DB::connection('restore_check');
            Schema::connection('restore_check')->dropAllTables();
            $this->import($dumpPath, 'restore_check');

            $result['tables'] = $this->tableCount('restore_check');
            $result['live_tables'] = $this->tableCount(config('database.default'));
            $result['users'] = $restore->table('users')->count();
            $result['ok'] = $result['tables'] > 0 && $result['tables'] >= $result['live_tables'] - 1;

            if (! $result['ok']) {
                $result['error'] = 'table_mismatch';
            }
        } catch (Throwable $e) {
            $result['error'] = in_array($e->getMessage(), ['no_backup', 'no_target', 'live_target', 'no_dump', 'unreadable'], true) ? $e->getMessage() : 'import_failed';
            report($e);
        } finally {
            File::deleteDirectory($workDir);

            try {
                if (filled(config('database.connections.restore_check.database')) && $result['error'] !== 'live_target') {
                    Schema::connection('restore_check')->dropAllTables();
                }
            } catch (Throwable) {
                // Already reported above when the scratch database is unreachable.
            }
        }

        Cache::forever(self::CACHE_KEY, $result);

        return $result;
    }

    /**
     * Tables in that connection's own database (the server may host other databases).
     */
    private function tableCount(string $connection): int
    {
        $db = DB::connection($connection);
        $schema = $db->getDriverName() === 'sqlite' ? null : $db->getDatabaseName();

        return count(Schema::connection($connection)->getTableListing($schema, false));
    }

    private function assertSafeTarget(): void
    {
        $target = config('database.connections.restore_check.database');

        if (blank($target)) {
            throw new RuntimeException('no_target');
        }

        $live = config('database.connections.'.config('database.default').'.database');

        if ($target === $live || $target === config('database.connections.mariadb.database')) {
            throw new RuntimeException('live_target');
        }
    }

    /** Work folders of a check that stopped before its cleanup (e.g. out of memory). */
    private function removeLeftoverWorkDirs(): void
    {
        foreach (File::glob(storage_path('app/restore-check-*'), GLOB_ONLYDIR) as $dir) {
            File::deleteDirectory($dir);
        }
    }

    /**
     * Runs the dump statement by statement: a statement ends on a line ending with ";"
     * (database dumps keep line breaks inside values escaped).
     */
    private function import(string $dumpPath, string $connection): void
    {
        $db = DB::connection($connection);
        $file = fopen($dumpPath, 'rb') ?: throw new RuntimeException('unreadable');
        $statement = '';

        try {
            while (($line = fgets($file)) !== false) {
                if ($statement === '' && (trim($line) === '' || str_starts_with($line, '--'))) {
                    continue;
                }

                $statement .= $line;

                if (str_ends_with(rtrim($line), ';')) {
                    $db->unprepared($statement);
                    $statement = '';
                }
            }

            if (trim($statement) !== '') {
                $db->unprepared($statement);
            }
        } finally {
            fclose($file);
        }
    }

    /** Copies the archive's database dump to a file in $workDir and returns its path. */
    private function extractDump(string $zipPath, string $workDir): string
    {
        $zip = new ZipArchive;

        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('unreadable');
        }

        if (filled($password = config('backup.backup.password'))) {
            $zip->setPassword($password);
        }

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);

                if (str_starts_with(str_replace('\\', '/', $name), 'db-dumps/') && str_ends_with($name, '.sql')) {
                    $from = $zip->getStream($name);
                    $dumpPath = "{$workDir}/dump.sql";
                    $to = fopen($dumpPath, 'wb');

                    if ($from === false || $to === false || stream_copy_to_stream($from, $to) === false) {
                        throw new RuntimeException('unreadable');
                    }
                    fclose($from);
                    fclose($to);

                    return $dumpPath;
                }
            }
        } finally {
            $zip->close();
        }

        throw new RuntimeException('no_dump');
    }
}
