<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Where member uploads live: the private `uploads` folder on the server, or Cloudflare R2
 * when chosen under Integrations → Storage (CloudStorage sets the disk up; files not copied
 * yet are still read from the server). Files are never public: from R2 a short-lived signed
 * link is handed out, from the server the file is streamed.
 */
class UploadStorage
{
    public const DISK = CloudStorage::UPLOADS_DISK;

    /** Minutes a signed R2 link stays valid. */
    private const LINK_MINUTES = 10;

    public function __construct(private readonly CloudStorage $cloud) {}

    public function usesR2(): bool
    {
        return $this->cloud->keptOnR2('uploads');
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }

    /**
     * The file for the browser: a redirect to a signed R2 link, or the file itself.
     */
    public function response(string $path, string $contentType): Response
    {
        abort_unless(self::disk()->exists($path), 404);

        if ($this->usesR2() && ($r2 = $this->r2())->exists($path)) {
            return redirect()->away($r2->temporaryUrl($path, now()->addMinutes(self::LINK_MINUTES), [
                'ResponseContentType' => $contentType,
                'ResponseCacheControl' => 'private, max-age=600',
            ]));
        }

        return self::disk()->response($path, null, [
            'Content-Type' => $contentType,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Writes and removes a small file to prove the connection works.
     */
    public function check(): bool
    {
        $path = 'connection-check/'.bin2hex(random_bytes(6)).'.txt';

        try {
            return self::disk()->put($path, 'ok') && self::disk()->get($path) === 'ok' && self::disk()->delete($path);
        } catch (Throwable) {
            return false;
        }
    }

    /** The uploads folder in the bucket, for signed links. */
    private function r2(): Filesystem
    {
        return Storage::build($this->cloud->disk(CloudStorage::ROOTS['uploads']));
    }
}
