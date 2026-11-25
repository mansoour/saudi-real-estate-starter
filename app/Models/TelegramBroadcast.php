<?php

namespace App\Models;

use Database\Factories\TelegramBroadcastFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A message staff wrote by hand for chosen channels and groups, in Arabic and/or English,
 * sent at once or at a set time. Each chat gets it in its language.
 */
#[Fillable(['text_ar', 'text_en', 'button_label_ar', 'button_label_en', 'button_url', 'chat_ids', 'status', 'send_at', 'sent_at', 'created_by'])]
class TelegramBroadcast extends Model
{
    /** @use HasFactory<TelegramBroadcastFactory> */
    use HasFactory;

    public const SCHEDULED = 'scheduled';

    public const SENT = 'sent';

    protected function casts(): array
    {
        return ['chat_ids' => 'array', 'send_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    /** @return HasMany<TelegramPost, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(TelegramPost::class);
    }
}
