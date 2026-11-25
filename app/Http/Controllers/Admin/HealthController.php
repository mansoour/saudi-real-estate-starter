<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Operations\BackupRestoreCheck;
use App\Operations\CacheClearer;
use App\Operations\HealthReport;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;

/**
 * Operational health (plan §17): scheduler, queue, failed jobs, backups, restore
 * check, mail and environment. The checks run from the scheduler; the one action here is
 * clearing the cache.
 */
class HealthController extends Controller
{
    public function __invoke(HealthReport $report): View
    {
        return view('admin.health.index', [
            'checks' => $report->checks(),
            'restore' => Cache::get(BackupRestoreCheck::CACHE_KEY),
        ]);
    }

    public function clearCache(CacheClearer $clearer, AuditLogger $audit): RedirectResponse
    {
        $clearer->clear();
        $audit->record('operations.cache_cleared');

        return redirect()->route('admin.health.index')->with('status', 'cache-cleared');
    }
}
