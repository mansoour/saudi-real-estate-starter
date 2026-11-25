<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Copies one kind of file (member uploads, or a group of site pictures) between this server
 * and Cloudflare R2, after it is switched from one to the other under Integrations →
 * Storage. Until the copy is done, files are still read from where they were, so nothing
 * goes missing meanwhile. Files already there with the same size are skipped, so it can run
 * again; nothing is deleted on either side.
 */
class MediaTransfer
{
    public const TO_R2 = 'to_r2';

    public const TO_SERVER = 'to_server';

    /** The last copy of each place (STATUS_KEY.'.'.place): direction, state and counts. */
    public const STATUS_KEY = 'ops.media_transfer';

    public function __construct(private readonly CloudStorage $cloud) {}

    public static function statusKey(string $place): string
    {
        return self::STATUS_KEY.'.'.$place;
    }

    /**
     * @return array{direction: string, state: string, copied: int, skipped: int, failed: int, finished_at: int|null}
     */
    public function run(string $place, string $direction = self::TO_R2): array
    {
        $kind = in_array($place, ['uploads', 'chat_images'], true) ? 'uploads' : 'media';
        $server = Storage::build(['driver' => 'local', 'root' => CloudStorage::serverRoot($kind), 'throw' => false]);
        $r2 = Storage::build($this->cloud->disk(CloudStorage::ROOTS[$kind]));
        [$from, $to] = $direction === self::TO_SERVER ? [$r2, $server] : [$server, $r2];
        $status = ['direction' => $direction, 'state' => 'running', 'copied' => 0, 'skipped' => 0, 'failed' => 0, 'finished_at' => null];
        Cache::forever(self::statusKey($place), $status);

        // Uploads are the whole folder; chat pictures and a picture group, their own folders.
        $folders = match ($place) {
            'uploads' => [''],
            'chat_images' => [CloudStorage::CHAT_IMAGES_FOLDER],
            default => CloudStorage::PICTURE_GROUPS[$place],
        };
        foreach ($folders as $folder) {
            foreach ($from->allFiles($folder) as $path) {
                // Folder markers such as .gitignore are not files to keep; uploads share the
                // bucket's top level with the pictures and backups.
                $notUpload = $place === 'uploads' && in_array(strtok($path, '/'), CloudStorage::NOT_UPLOADS, true);
                if (! str_starts_with(basename($path), '.') && ! $notUpload) {
                    $status[$this->copy($from, $to, $path)]++;
                    Cache::forget(SplitStorageAdapter::metaKey($kind, $path));
                }
            }
        }

        $status = ['state' => 'done', 'finished_at' => now()->timestamp] + $status;
        Cache::forever(self::statusKey($place), $status);

        return $status;
    }

    /** @return 'copied'|'skipped'|'failed' */
    private function copy(Filesystem $from, Filesystem $to, string $path): string
    {
        try {
            if ($to->exists($path) && $to->size($path) === $from->size($path)) {
                return 'skipped';
            }

            $stream = $from->readStream($path);
            $written = $stream !== null && $to->writeStream($path, $stream);
            is_resource($stream) && fclose($stream);

            return $written ? 'copied' : 'failed';
        } catch (Throwable) {
            return 'failed';
        }
    }
}
