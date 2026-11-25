<?php

namespace App\Models;

use App\Support\UploadStorage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file sent with a support message (received or our reply), kept in private storage. Staff download it;
 * only pictures open in the browser.
 */
#[Fillable(['message_id', 'filename', 'content_type', 'size', 'path'])]
class SupportAttachment extends Model
{
    /** Received or attached files above this are not kept. */
    public const MAX_BYTES = 15 * 1024 * 1024;

    public const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    protected static function booted(): void
    {
        static::deleting(fn (SupportAttachment $attachment) => $attachment->deleteFile());
    }

    /** @return BelongsTo<SupportMessage, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(SupportMessage::class, 'message_id');
    }

    public function isImage(): bool
    {
        return in_array($this->content_type, self::IMAGE_TYPES, true);
    }

    public function deleteFile(): void
    {
        UploadStorage::disk()->delete($this->path);
    }
}
