<?php

namespace App\Operations;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Backup\BackupDestination\BackupDestination;
use Throwable;

/**
 * Operational checks shown on /admin/health and emailed by saas:ops-check when
 * they fail. Each check has a stable code; labels and messages are translated in
 * `admin.health.*`.
 */
class HealthReport
{
    public const HEARTBEAT_KEY = 'ops.scheduler_heartbeat';

    public const OK = 'ok';

    public const WARNING = 'warning';

    public const FAILED = 'failed';

    /**
     * @return list<array{check: string, status: string, message: string, params: array<string, scalar>}>
     */
    public function checks(): array
    {
        return [
            $this->scheduler(),
            $this->queue(),
            $this->failedJobs(),
            ...$this->backups(),
            $this->restoreCheck(),
            $this->mail(),
            $this->environment(),
        ];
    }

    /**
     * @return list<array{check: string, status: string, message: string, params: array<string, scalar>}>
     */
    public function failing(): array
    {
        return array_values(array_filter($this->checks(), fn (array $check) => $check['status'] === self::FAILED));
    }

    /**
     * @param  array<string, scalar>  $params
     * @return array{check: string, status: string, message: string, params: array<string, scalar>}
     */
    private function result(string $check, string $status, string $message, array $params = []): array
    {
        return compact('check', 'status', 'message', 'params');
    }

    private function scheduler(): array
    {
        $beat = Cache::get(self::HEARTBEAT_KEY);

        if (! is_int($beat)) {
            return $this->result('scheduler', self::FAILED, 'never_ran');
        }

        $minutes = (int) floor((now()->timestamp - $beat) / 60);

        return $minutes > config('saas.operations.scheduler_stale_minutes')
            ? $this->result('scheduler', self::FAILED, 'stale', ['minutes' => $minutes])
            : $this->result('scheduler', self::OK, 'running');
    }

    private function queue(): array
    {
        if (config('queue.default') !== 'database') {
            return $this->result('queue', self::OK, 'not_database', ['driver' => (string) config('queue.default')]);
        }

        $pending = DB::table(config('queue.connections.database.table', 'jobs'))->count();
        $oldest = DB::table(config('queue.connections.database.table', 'jobs'))->whereNull('reserved_at')->min('available_at');
        $waited = $oldest ? (int) floor((now()->timestamp - (int) $oldest) / 60) : 0;

        return $waited > config('saas.operations.queue_stale_minutes')
            ? $this->result('queue', self::FAILED, 'stuck', ['count' => $pending, 'minutes' => $waited])
            : $this->result('queue', self::OK, 'flowing', ['count' => $pending]);
    }

    private function failedJobs(): array
    {
        $count = DB::table(config('queue.failed.table', 'failed_jobs'))->where('failed_at', '>=', now()->subDay())->count();

        return $count > 0
            ? $this->result('failed_jobs', self::WARNING, 'recent', ['count' => $count])
            : $this->result('failed_jobs', self::OK, 'none');
    }

    /**
     * @return list<array{check: string, status: string, message: string, params: array<string, scalar>}>
     */
    private function backups(): array
    {
        $disks = array_values(array_filter(config('backup.backup.destination.disks')));
        $results = [];
        $production = app()->isProduction();

        foreach ($disks as $disk) {
            try {
                $newest = BackupDestination::create($disk, config('backup.backup.name'))->newestBackup();
            } catch (Throwable) {
                $results[] = $this->result('backup', self::FAILED, 'unreachable', ['disk' => $disk]);

                continue;
            }

            if (! $newest) {
                $results[] = $this->result('backup', self::FAILED, 'missing', ['disk' => $disk]);

                continue;
            }

            $hours = (int) floor($newest->date()->diffInMinutes(now(), true) / 60);
            $results[] = $hours > config('saas.operations.backup_max_age_hours')
                ? $this->result('backup', self::FAILED, 'old', ['disk' => $disk, 'hours' => $hours])
                : $this->result('backup', self::OK, 'recent', ['disk' => $disk, 'hours' => $hours]);
        }

        if (blank(config('backup.backup.password'))) {
            $results[] = $this->result('backup_encryption', $production ? self::FAILED : self::WARNING, 'no_password');
        }

        if (count($disks) < 2) {
            $results[] = $this->result('backup_offsite', $production ? self::FAILED : self::WARNING, 'single_disk');
        }

        return $results;
    }

    private function restoreCheck(): array
    {
        $last = Cache::get(BackupRestoreCheck::CACHE_KEY);

        if (! is_array($last)) {
            return $this->result('restore', self::WARNING, 'never');
        }

        $days = (int) Carbon::createFromTimestamp($last['checked_at'])->diffInDays(now(), true);

        if (! $last['ok']) {
            return $this->result('restore', self::FAILED, 'failed', ['reason' => (string) $last['error']]);
        }

        return $days > config('saas.operations.restore_check_max_age_days')
            ? $this->result('restore', self::WARNING, 'old', ['days' => $days])
            : $this->result('restore', self::OK, 'passed', ['days' => $days, 'tables' => (int) $last['tables']]);
    }

    private function mail(): array
    {
        $mailer = (string) config('mail.default');

        if ($mailer === 'resend' && blank(config('services.resend.key'))) {
            return $this->result('mail', self::FAILED, 'missing_key');
        }

        if (in_array($mailer, ['log', 'array'], true)) {
            return $this->result('mail', app()->isProduction() ? self::FAILED : self::OK, 'not_delivered', ['mailer' => $mailer]);
        }

        return $this->result('mail', self::OK, 'delivering', ['mailer' => $mailer]);
    }

    private function environment(): array
    {
        if (app()->isProduction() && config('app.debug')) {
            return $this->result('environment', self::FAILED, 'debug_on');
        }

        if (app()->isProduction() && ! str_starts_with((string) config('app.url'), 'https://')) {
            return $this->result('environment', self::FAILED, 'not_https');
        }

        if (blank(config('saas.operations.alert_email'))) {
            return $this->result('environment', app()->isProduction() ? self::FAILED : self::WARNING, 'no_alert_email');
        }

        return $this->result('environment', self::OK, 'safe', ['env' => app()->environment()]);
    }
}
