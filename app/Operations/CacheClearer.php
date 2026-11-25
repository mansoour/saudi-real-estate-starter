<?php

namespace App\Operations;

use App\Support\CloudStorage;
use App\Support\MediaTransfer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/**
 * "Clear cache" on Site health: empties the application cache (settings, texts, branding,
 * the sitemap…, all read again on the next request) and the compiled
 * page templates. What the operations checks remember is kept, so Site health keeps its
 * history: the scheduler's last run, the last restore check and the last copy of each kind
 * of file to or from R2.
 */
class CacheClearer
{
    public function clear(): void
    {
        $kept = array_filter(Cache::many($this->kept()), fn ($value) => $value !== null);

        Cache::flush();
        Artisan::call('view:clear');

        foreach ($kept as $key => $value) {
            Cache::forever($key, $value);
        }
    }

    /** @return list<string> Remembered by operations, not caches of anything else. */
    private function kept(): array
    {
        return [
            HealthReport::HEARTBEAT_KEY,
            BackupRestoreCheck::CACHE_KEY,
            ...array_map(MediaTransfer::statusKey(...), CloudStorage::PLACES),
        ];
    }
}
