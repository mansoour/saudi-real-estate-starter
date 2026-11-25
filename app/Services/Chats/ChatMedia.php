<?php

namespace App\Services\Chats;

use App\Models\ChatMessage;
use App\Support\CloudStorage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Files people send on Telegram and WhatsApp (pictures, voice notes and audio, videos,
 * documents and stickers), for staff to see, play or download in their chats and in the
 * Telegram alerts: never public, kept on Cloudflare R2 or this server as chosen under
 * Integrations → Storage, removed with their message. A file is kept only when its contents
 * really are one of the types below; documents are always downloaded, never shown inline.
 */
class ChatMedia
{
    public const KINDS = ['image', 'audio', 'video', 'document'];

    /** Telegram lets a bot fetch files up to 20 MB; WhatsApp media fits too. */
    public const MAX_BYTES = 20 * 1024 * 1024;

    private const DISK = CloudStorage::UPLOADS_DISK;

    private const FOLDER = CloudStorage::CHAT_IMAGES_FOLDER;

    /** Content type => [extension, kind]. */
    private const TYPES = [
        'image/jpeg' => ['jpg', 'image'],
        'image/png' => ['png', 'image'],
        'image/webp' => ['webp', 'image'],
        'image/gif' => ['gif', 'image'],
        'audio/ogg' => ['ogg', 'audio'],
        'application/ogg' => ['ogg', 'audio'],
        'audio/mpeg' => ['mp3', 'audio'],
        'audio/mp4' => ['m4a', 'audio'],
        'audio/x-m4a' => ['m4a', 'audio'],
        'audio/aac' => ['aac', 'audio'],
        'audio/x-hx-aac-adts' => ['aac', 'audio'],
        'audio/amr' => ['amr', 'audio'],
        'audio/wav' => ['wav', 'audio'],
        'audio/x-wav' => ['wav', 'audio'],
        'video/mp4' => ['mp4', 'video'],
        'video/3gpp' => ['3gp', 'video'],
        'video/webm' => ['webm', 'video'],
        'video/quicktime' => ['mov', 'video'],
        'application/pdf' => ['pdf', 'document'],
        'application/msword' => ['doc', 'document'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx', 'document'],
        'application/vnd.ms-excel' => ['xls', 'document'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx', 'document'],
        'application/vnd.ms-powerpoint' => ['ppt', 'document'],
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => ['pptx', 'document'],
        'text/plain' => ['txt', 'document'],
        'text/csv' => ['csv', 'document'],
        'application/zip' => ['zip', 'document'],
    ];

    /** Office files are zip archives inside: what the sender declared names them better. */
    private const CONTAINERS = ['application/zip', 'application/octet-stream'];

    /** What a file sent without a caption is logged as, by kind (a sticker is a picture). */
    public static function placeholder(string $kind): string
    {
        return '['.$kind.']';
    }

    /** The kind a logged placeholder stands for ("[audio]" → audio), or null for real text. */
    public static function placeholderKind(?string $body): ?string
    {
        return preg_match('/^\[(image|audio|video|document|sticker)\]$/', (string) $body, $match) ? $match[1] : null;
    }

    /**
     * Keeps a file; its path, or null when it is too big or not one of the kept types.
     * $declared is the content type the sender's app gave, used only to name office files.
     */
    public function store(string $contents, ?string $declared = null): ?string
    {
        if ($contents === '' || strlen($contents) > self::MAX_BYTES) {
            return null;
        }

        $detected = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);
        $type = self::TYPES[$detected] ?? null;
        $declared = strtolower(trim(strtok((string) $declared, ';')));
        if (in_array($detected, self::CONTAINERS, true) && (self::TYPES[$declared][1] ?? null) === 'document') {
            $type = self::TYPES[$declared];
        }
        if ($type === null) {
            return null;
        }

        $path = self::FOLDER.'/'.now()->format('Y-m').'/'.Str::random(40).'.'.$type[0];

        return Storage::disk(self::DISK)->put($path, $contents) ? $path : null;
    }

    /** image, audio, video or document, from the kept file's name; null for none. */
    public function kind(?string $path): ?string
    {
        return $this->typeOf($path)[1] ?? null;
    }

    /** The content type to serve a kept file with. */
    public function contentType(string $path): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        foreach (self::TYPES as $mime => [$ext]) {
            if ($ext === $extension && ! in_array($mime, ['application/ogg', 'audio/x-m4a', 'audio/x-hx-aac-adts', 'audio/x-wav'], true)) {
                return $mime;
            }
        }

        return 'application/octet-stream';
    }

    /** The file's contents, or null when it is not there. */
    public function contents(?string $path): ?string
    {
        return $path !== null && Storage::disk(self::DISK)->exists($path) ? Storage::disk(self::DISK)->get($path) : null;
    }

    public function delete(?string $path): void
    {
        if ($path !== null) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    /** The file for staff in the browser: pictures, audio and video inline, documents as a download. */
    public function response(ChatMessage $message): mixed
    {
        $path = $message->media_path;
        abort_unless($path && Storage::disk(self::DISK)->exists($path), 404);
        $document = $this->kind($path) === 'document';

        return Storage::disk(self::DISK)->response($path, $document ? 'chat-file-'.$message->id.'.'.pathinfo($path, PATHINFO_EXTENSION) : null, [
            'Content-Type' => $this->contentType($path),
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ], $document ? 'attachment' : 'inline');
    }

    /** @return array{0: string, 1: string}|null */
    private function typeOf(?string $path): ?array
    {
        if ($path === null || $path === '') {
            return null;
        }
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        foreach (self::TYPES as $type) {
            if ($type[0] === $extension) {
                return $type;
            }
        }

        return null;
    }
}
