<?php

namespace App\Support;

use App\Settings\SettingsService;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Throwable;

/**
 * Where files are kept: this server (the default) or Cloudflare R2, chosen for each kind of
 * file under Integrations → Storage and changeable at any time. R2 is set up once (Settings →
 * File storage: account ID and bucket; Integrations → Storage: the keys); one private bucket
 * holds member uploads at its top level (where they have always been: avatars/, forums/…)
 * beside media/ and backups/.
 *
 * Site pictures and member uploads are read from where they are kept, or from the other
 * place until they are copied (SplitStorageAdapter), so switching never leaves a gap; the
 * copy runs in the background (MediaTransfer). Lighter WebP copies of pictures (variants/)
 * always stay on the server: they are made again when missing and are what most browsers get.
 */
class CloudStorage
{
    public const MEDIA_DISK = 'media';

    public const UPLOADS_DISK = 'uploads';

    /** The backup copy kept on R2, beside the one on the server. */
    public const BACKUP_DISK = 'r2-backups';

    /** Pictures people send on Telegram and WhatsApp: a folder of the private uploads disk, with its own choice. */
    public const CHAT_IMAGES_FOLDER = 'chat-images';

    /** Folder in the bucket for each kind of file ('' for its top level). */
    public const ROOTS = ['uploads' => '', 'media' => 'media', 'backups' => 'backups'];

    /** Top-level folders in the bucket that are not member uploads. */
    public const NOT_UPLOADS = ['media', 'backups', 'connection-check', self::CHAT_IMAGES_FOLDER];

    /** Each kind of site picture with the media folders it covers. */
    public const PICTURE_GROUPS = [
        'blog' => ['blog'],
        'design' => ['branding', 'homepage', 'hero', 'testimonials', 'forums'],
        // Pictures designed in Admin → Studio, in their own folder.
        'studio' => ['studio'],
    ];

    /** Every choice on the Storage tab: member uploads, the picture groups, the backup copy. */
    public const PLACES = ['uploads', 'blog', 'design', 'studio', 'chat_images', 'backups'];

    public function __construct(private readonly SettingsService $settings) {}

    /** The account, bucket and both keys are set. */
    public function ready(): bool
    {
        return filled($this->settings->get('storage.r2_account_id'))
            && filled($this->settings->get('storage.r2_bucket'))
            && filled(config('services.r2.key'))
            && filled(config('services.r2.secret'));
    }

    /** The places switched to R2 (kept on the server while R2 is not set up). */
    public function onR2(): array
    {
        return $this->ready() ? (array) $this->settings->get('storage.r2_places') : [];
    }

    public function keptOnR2(string $place): bool
    {
        return in_array($place, $this->onR2(), true);
    }

    /** @return list<string> Media folders kept on R2. */
    public function mediaFoldersOnR2(): array
    {
        return array_values(array_merge(...array_map(
            fn (string $group) => $this->keptOnR2($group) ? self::PICTURE_GROUPS[$group] : [],
            array_keys(self::PICTURE_GROUPS),
        )));
    }

    /** How much of a place's files is on this server (backups: the server's own copies). */
    public function serverBytes(string $place): int
    {
        $folders = match ($place) {
            'uploads' => [self::serverRoot('uploads')],
            'chat_images' => [self::serverRoot('uploads').'/'.self::CHAT_IMAGES_FOLDER],
            'backups' => [storage_path('backups')],
            default => array_map(fn (string $folder) => self::serverRoot('media').'/'.$folder, self::PICTURE_GROUPS[$place]),
        };

        return array_sum(array_map(
            fn (string $folder) => is_dir($folder) ? array_sum(array_map(fn ($file) => $file->getSize(), File::allFiles($folder))) : 0,
            $folders,
        ));
    }

    /** Where each kind of file is kept on this server. */
    public static function serverRoot(string $kind): string
    {
        return $kind === 'uploads' ? storage_path('app/private/uploads') : storage_path('app/public');
    }

    /**
     * An R2 disk in the bucket, under $root ('' for the bucket itself).
     *
     * @return array<string, mixed>
     */
    public function disk(string $root = ''): array
    {
        return array_filter([
            'driver' => 's3',
            'key' => config('services.r2.key'),
            'secret' => config('services.r2.secret'),
            'region' => 'auto',
            'bucket' => $this->settings->get('storage.r2_bucket'),
            'endpoint' => 'https://'.$this->settings->get('storage.r2_account_id').'.r2.cloudflarestorage.com',
            'use_path_style_endpoint' => true,
            'root' => $root,
            'visibility' => 'private',
            'throw' => false,
            'report' => false,
        ], fn ($value) => $value !== '');
    }

    /**
     * Once R2 is set up: site pictures and uploads read from both places and write where
     * chosen, and backups get their R2 copy when switched on. Safe before migrations have run.
     */
    public function configure(): void
    {
        try {
            if (! $this->ready()) {
                return;
            }

            // Laravel runs a driver's closure as the filesystem manager, so this class is passed in.
            $cloud = $this;
            Storage::extend('split', static fn ($app, array $config) => $cloud->splitDisk($config));
            config([
                'filesystems.disks.'.self::MEDIA_DISK => ['driver' => 'split', 'kind' => 'media', 'r2_folders' => $this->mediaFoldersOnR2(), 'server_only' => ['variants']],
                'filesystems.disks.'.self::UPLOADS_DISK => [
                    'driver' => 'split', 'kind' => 'uploads',
                    'r2_folders' => [...($this->keptOnR2('uploads') ? ['*'] : []), ...($this->keptOnR2('chat_images') ? [self::CHAT_IMAGES_FOLDER] : [])],
                    // Chat pictures follow their own choice, not the member uploads'.
                    'server_only' => $this->keptOnR2('chat_images') ? [] : [self::CHAT_IMAGES_FOLDER],
                ],
            ]);
            Storage::forgetDisk([self::MEDIA_DISK, self::UPLOADS_DISK]);

            if ($this->keptOnR2('backups')) {
                config(['filesystems.disks.'.self::BACKUP_DISK => $this->disk(self::ROOTS['backups'])]);
                foreach (['backup.backup.destination.disks', 'backup.monitor_backups.0.disks'] as $key) {
                    config([$key => array_values(array_unique([...(array) config($key), self::BACKUP_DISK]))]);
                }
            }
        } catch (Throwable) {
            // No settings table yet.
        }
    }

    /**
     * The `split` driver: this server and the bucket's folder for that kind of file.
     *
     * @param  array<string, mixed>  $config
     */
    public function splitDisk(array $config): FilesystemAdapter
    {
        $server = new LocalFilesystemAdapter(self::serverRoot($config['kind']));
        $r2 = Storage::build($this->disk(self::ROOTS[$config['kind']]))->getAdapter();
        $adapter = new SplitStorageAdapter($server, $r2, $config['r2_folders'], $config['kind'], $config['server_only'] ?? []);

        return new FilesystemAdapter(new Filesystem($adapter), $adapter, $config);
    }

    /** Writes, reads and deletes a test file in the bucket. */
    public function check(): bool
    {
        $disk = Storage::build($this->disk());
        $path = 'connection-check/'.bin2hex(random_bytes(6)).'.txt';

        try {
            return $disk->put($path, 'ok') && $disk->get($path) === 'ok' && $disk->delete($path);
        } catch (Throwable) {
            return false;
        }
    }
}
