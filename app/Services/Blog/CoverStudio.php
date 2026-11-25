<?php

namespace App\Services\Blog;

use App\Models\Post;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Admin → Blog → Cover studio: staff upload a picture (and optionally a logo) and get a cover in the blog's template, at the size and
 * file type set here. The uploads and the cover are temporary: each set is deleted when its
 * time is up (pruned hourly and on each visit); a cover copied to a blog post stays there.
 */
class CoverStudio
{
    /** Where the temporary files live (private disk). */
    public const FOLDER = 'cover-studio';

    /** Output sizes, in pixels. */
    public const SIZES = ['blog' => [1672, 941], 'social' => [1200, 630], 'square' => [1080, 1080], 'story' => [1080, 1920]];

    /** How long a set of files is kept, in hours. */
    public const KEEP_HOURS = [1, 6, 24, 72];

    private const SETTINGS_KEY = 'cover_studio';

    public function __construct(private readonly CoverDesigner $covers, private readonly AuditLogger $audit) {}

    /**
     * @return array{size: string, format: string, keep_hours: int}
     */
    public function settings(): array
    {
        $saved = json_decode((string) DB::table('settings')->where('key', self::SETTINGS_KEY)->value('value'), true) ?: [];

        return array_replace(['size' => 'blog', 'format' => 'webp', 'keep_hours' => 24], array_intersect_key($saved, array_flip(['size', 'format', 'keep_hours'])));
    }

    /**
     * @param  array{size: string, format: string, keep_hours: int}  $settings
     */
    public function saveSettings(array $settings, User $actor): void
    {
        DB::table('settings')->updateOrInsert(['key' => self::SETTINGS_KEY], [
            'value' => json_encode($settings), 'updated_by' => $actor->id, 'updated_at' => now(), 'created_at' => now(),
        ]);
        $this->audit->record('cover_studio.settings', metadata: $settings, actor: $actor);
    }

    /**
     * Designs a cover from the picture and logo with the current settings; null if the
     * picture could not be read or drawn.
     *
     * @param  array{contents: string, extension: string}|null  $logo
     */
    public function create(UploadedFile $photo, ?array $logo, string $locale, User $actor): ?string
    {
        $settings = $this->settings();
        [$width, $height] = self::SIZES[$settings['size']] ?? self::SIZES['blog'];
        $photoImage = @imagecreatefromstring($photo->getContent());
        $logoImage = $logo ? @imagecreatefromstring($logo['contents']) : null;
        if (! $photoImage) {
            return null;
        }
        imagepalettetotruecolor($photoImage);
        if ($logoImage) {
            imagepalettetotruecolor($logoImage);
            imagesavealpha($logoImage, true);
        }

        $cover = $this->covers->design($photoImage, $logoImage ?: null, $locale, $width, $height, $settings['format']);
        if ($cover === null) {
            return null;
        }

        $token = Str::lower(Str::random(24));
        $disk = Storage::disk('local');
        $folder = self::FOLDER.'/'.$token;
        $disk->put($folder.'/photo.'.$this->extension($photo), $photo->getContent());
        if ($logo) {
            $disk->put($folder.'/logo.'.$logo['extension'], $logo['contents']);
        }
        $disk->put($folder.'/cover.'.$settings['format'], $cover);
        $disk->put($folder.'/meta.json', json_encode([
            'created_at' => now()->toIso8601String(),
            'expires_at' => now()->addHours($settings['keep_hours'])->toIso8601String(),
            'user_id' => $actor->id,
            'locale' => $locale,
            'size' => $settings['size'],
            'width' => $width,
            'height' => $height,
            'format' => $settings['format'],
            'name' => Str::limit(pathinfo($photo->getClientOriginalName(), PATHINFO_FILENAME), 60, ''),
        ]));
        $this->audit->record('cover_studio.created', metadata: ['token' => $token, 'size' => $settings['size'], 'format' => $settings['format']], actor: $actor);

        return $token;
    }

    /**
     * A set that has not expired: its details and files (photo, logo, cover).
     *
     * @return array<string, mixed>|null
     */
    public function find(string $token): ?array
    {
        if (! preg_match('/^[a-z0-9]{24}$/', $token)) {
            return null;
        }
        $disk = Storage::disk('local');
        $folder = self::FOLDER.'/'.$token;
        $meta = $disk->exists($folder.'/meta.json') ? json_decode((string) $disk->get($folder.'/meta.json'), true) : null;
        if (! $meta || Carbon::parse($meta['expires_at'])->isPast()) {
            return null;
        }

        $files = [];
        foreach ($disk->files($folder) as $path) {
            $name = pathinfo($path, PATHINFO_FILENAME);
            if (in_array($name, ['photo', 'logo', 'cover'], true)) {
                $files[$name] = $path;
            }
        }

        return [...$meta, 'token' => $token, 'files' => $files];
    }

    /**
     * Every set not expired yet, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function recent(): array
    {
        return collect(Storage::disk('local')->directories(self::FOLDER))
            ->map(fn (string $folder) => $this->find(basename($folder)))
            ->filter()
            ->sortByDesc('created_at')
            ->values()
            ->all();
    }

    /**
     * Copies a set's cover to the blog's covers and makes it the post's cover (replacing the
     * one it had); false when the set is gone.
     */
    public function useAsCover(string $token, Post $post, User $actor): bool
    {
        $path = $this->find($token)['files']['cover'] ?? null;
        if ($path === null) {
            return false;
        }

        $post->deleteCover();
        $post->cover_path = 'blog/'.Str::random(16).'.'.pathinfo($path, PATHINFO_EXTENSION);
        Storage::disk(Post::DISK)->put($post->cover_path, (string) Storage::disk('local')->get($path));
        $post->cover_alt = $post->cover_alt ?: Str::limit((string) $post->title, 190, '');
        $post->save();
        $this->audit->record('cover_studio.used', $post, ['token' => $token], actor: $actor);

        return true;
    }

    public function delete(string $token): void
    {
        if (preg_match('/^[a-z0-9]{24}$/', $token)) {
            Storage::disk('local')->deleteDirectory(self::FOLDER.'/'.$token);
        }
    }

    /** Deletes every expired (or unreadable) set; returns how many. */
    public function prune(): int
    {
        $deleted = 0;
        foreach (Storage::disk('local')->directories(self::FOLDER) as $folder) {
            if ($this->find(basename($folder)) === null) {
                Storage::disk('local')->deleteDirectory($folder);
                $deleted++;
            }
        }

        return $deleted;
    }

    private function extension(UploadedFile $file): string
    {
        $extension = $file->guessExtension() ?: 'img';

        return $extension === 'jpeg' ? 'jpg' : $extension;
    }
}
