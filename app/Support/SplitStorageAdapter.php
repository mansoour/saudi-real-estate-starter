<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use League\Flysystem\Config;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use Throwable;

/**
 * One disk over two places: this server and Cloudflare R2, chosen by the file's top folder
 * (blog/…, branding/…). New files go where their folder is kept now; a file is read from
 * there, or from the other place while it has not been copied yet, so the place can be
 * switched at any time without a missing picture. Deleting removes it from both.
 *
 * R2 is a network away, so what is known about a file kept there (whether it is there, its
 * size, type and date) is remembered for a day and forgotten when it is written or deleted
 * here; a picture request then waits for R2 only to read the file itself.
 */
class SplitStorageAdapter implements FilesystemAdapter
{
    private const META_SECONDS = 86400;

    /**
     * @param  list<string>  $r2Folders  Top folders kept on R2; '*' for every one.
     * @param  list<string>  $serverOnly  Top folders always kept on the server.
     */
    public function __construct(
        private readonly FilesystemAdapter $server,
        private readonly ?FilesystemAdapter $r2,
        private readonly array $r2Folders,
        private readonly string $kind,
        private readonly array $serverOnly = [],
    ) {}

    /** True when $path's folder is kept on R2. */
    public function keptOnR2(string $path): bool
    {
        $folder = strtok(ltrim($path, '/'), '/');

        return $this->r2 !== null && ! in_array($folder, $this->serverOnly, true)
            && (in_array('*', $this->r2Folders, true) || in_array($folder, $this->r2Folders, true));
    }

    public function fileExists(string $path): bool
    {
        return $this->locate($path) !== null;
    }

    public function directoryExists(string $path): bool
    {
        return $this->server->directoryExists($path) || ($this->r2?->directoryExists($path) ?? false);
    }

    public function write(string $path, string $contents, Config $config): void
    {
        $this->forget($path);
        $this->home($path)->write($path, $contents, $config);
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        $this->forget($path);
        $this->home($path)->writeStream($path, $contents, $config);
    }

    public function read(string $path): string
    {
        return $this->placeOf($path)->read($path);
    }

    public function readStream(string $path)
    {
        return $this->placeOf($path)->readStream($path);
    }

    public function delete(string $path): void
    {
        $this->forget($path);
        foreach ($this->places() as $place) {
            $place->delete($path);
        }
    }

    public function deleteDirectory(string $path): void
    {
        foreach ($this->places() as $place) {
            $place->deleteDirectory($path);
        }
    }

    public function createDirectory(string $path, Config $config): void
    {
        $this->server->createDirectory($path, $config);
    }

    public function setVisibility(string $path, string $visibility): void
    {
        $this->placeOf($path)->setVisibility($path, $visibility);
    }

    public function visibility(string $path): FileAttributes
    {
        return $this->placeOf($path)->visibility($path);
    }

    public function mimeType(string $path): FileAttributes
    {
        return $this->attributes($path, 'mime', fn (FilesystemAdapter $place) => $place->mimeType($path)->mimeType());
    }

    public function lastModified(string $path): FileAttributes
    {
        return $this->attributes($path, 'modified', fn (FilesystemAdapter $place) => $place->lastModified($path)->lastModified());
    }

    public function fileSize(string $path): FileAttributes
    {
        return $this->attributes($path, 'size', fn (FilesystemAdapter $place) => $place->fileSize($path)->fileSize());
    }

    /** Files in both places, each once. */
    public function listContents(string $path, bool $deep): iterable
    {
        $seen = [];
        foreach ($this->places() as $place) {
            foreach ($place->listContents($path, $deep) as $item) {
                if (! isset($seen[$item->path()])) {
                    $seen[$item->path()] = true;
                    yield $item;
                }
            }
        }
    }

    public function move(string $source, string $destination, Config $config): void
    {
        $this->copy($source, $destination, $config);
        $this->delete($source);
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        $stream = $this->readStream($source);
        $this->writeStream($destination, $stream, $config);
        is_resource($stream) && fclose($stream);
    }

    /** Where a new file at $path goes. */
    private function home(string $path): FilesystemAdapter
    {
        return $this->keptOnR2($path) ? $this->r2 : $this->server;
    }

    /** @return list<FilesystemAdapter> Where its folder is kept first, then the other place. */
    private function places(string $path = ''): array
    {
        if ($this->r2 === null) {
            return [$this->server];
        }

        return $this->keptOnR2($path) ? [$this->r2, $this->server] : [$this->server, $this->r2];
    }

    /** 'server', 'r2' or null (in neither). */
    private function locate(string $path): ?string
    {
        if ($this->r2 === null) {
            return $this->server->fileExists($path) ? 'server' : null;
        }

        // The server is checked directly (a file read); only R2 answers are remembered.
        if (! $this->keptOnR2($path) && $this->server->fileExists($path)) {
            return 'server';
        }

        $onR2 = $this->meta($path)['on_r2'] ?? null;
        if ($onR2 === null) {
            $onR2 = $this->safely(fn () => $this->r2->fileExists($path), false);
            $this->remember($path, ['on_r2' => $onR2]);
        }

        if ($onR2) {
            return 'r2';
        }

        return $this->keptOnR2($path) && $this->server->fileExists($path) ? 'server' : null;
    }

    private function placeOf(string $path): FilesystemAdapter
    {
        return match ($this->locate($path)) {
            'r2' => $this->r2,
            'server' => $this->server,
            default => throw UnableToReadFile::fromLocation($path, 'not found on the server or on R2'),
        };
    }

    /**
     * @param  callable(FilesystemAdapter): mixed  $read
     */
    private function attributes(string $path, string $key, callable $read): FileAttributes
    {
        $where = $this->locate($path) ?? throw UnableToRetrieveMetadata::create($path, $key, 'not found on the server or on R2');

        if ($where === 'r2') {
            $meta = $this->meta($path);
            if (! array_key_exists($key, $meta)) {
                $meta[$key] = $read($this->r2);
                $this->remember($path, $meta);
            }
            $value = $meta[$key];
        } else {
            $value = $read($this->server);
        }

        return new FileAttributes($path, $key === 'size' ? $value : null, null, $key === 'modified' ? $value : null, $key === 'mime' ? $value : null);
    }

    /** @return array<string, mixed> */
    private function meta(string $path): array
    {
        return (array) Cache::get($this->cacheKey($path), []);
    }

    /** @param array<string, mixed> $meta */
    private function remember(string $path, array $meta): void
    {
        Cache::put($this->cacheKey($path), $meta + $this->meta($path), self::META_SECONDS);
    }

    private function forget(string $path): void
    {
        Cache::forget($this->cacheKey($path));
    }

    private function cacheKey(string $path): string
    {
        return self::metaKey($this->kind, $path);
    }

    /** Where what is known about a file kept on R2 is remembered (MediaTransfer forgets it after a copy). */
    public static function metaKey(string $kind, string $path): string
    {
        return "storage.meta.{$kind}.".sha1(ltrim($path, '/'));
    }

    private function safely(callable $call, mixed $fallback): mixed
    {
        try {
            return $call();
        } catch (Throwable) {
            return $fallback;
        }
    }
}
