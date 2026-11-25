<?php

namespace App\Models;

use Database\Factories\TelegramAutoReplyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A reply staff wrote for the bots: sent for a command of its own (/fees) or when a message
 * contains one of its keywords, before any AI answer, so common questions cost nothing.
 * Counts how often it answered.
 */
#[Fillable(['command', 'description_ar', 'description_en', 'keywords', 'reply_ar', 'reply_en', 'button_label_ar', 'button_label_en', 'button_url', 'is_active', 'hits', 'sort_order', 'updated_by'])]
class TelegramAutoReply extends Model
{
    /** @use HasFactory<TelegramAutoReplyFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['keywords' => 'array', 'is_active' => 'boolean', 'hits' => 'integer', 'sort_order' => 'integer'];
    }

    /**
     * Arabic and English written the same way for matching: lower case, no diacritics or
     * tatweel, one form of alef, ya and ta marbuta.
     */
    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $text);

        return trim(preg_replace('/\s+/u', ' ', strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه'])));
    }

    /** Whether the message contains one of its keywords (as whole words). */
    public function matches(string $text): bool
    {
        $normalized = ' '.self::normalize($text).' ';
        foreach ($this->keywords ?? [] as $keyword) {
            $keyword = self::normalize((string) $keyword);
            if ($keyword !== '' && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($keyword, '/').'(?![\p{L}\p{N}])/u', $normalized)) {
                return true;
            }
        }

        return false;
    }

    public function reply(string $locale): string
    {
        return $locale === 'en' && filled($this->reply_en) ? (string) $this->reply_en : (string) $this->reply_ar;
    }

    public function buttonLabel(string $locale): ?string
    {
        return ($locale === 'en' ? $this->button_label_en : null) ?: $this->button_label_ar;
    }

    /**
     * Its few words beside the command in /help: the description staff wrote, else its reply's first
     * line up to the first colon, bracket, full stop or comma (or its first 40 characters, cut between words).
     */
    public function summary(string $locale): string
    {
        $written = ($locale === 'en' ? $this->description_en : null) ?: ($locale === 'en' && filled($this->reply_en) ? null : $this->description_ar);
        if (filled($written)) {
            return trim((string) $written);
        }
        $line = trim((string) strtok(strip_tags($this->reply($locale)), "\n"));
        $head = trim((string) preg_split('/[:：(.،]/u', $line)[0]);

        return $head !== '' && mb_strlen($head) <= 40 ? $head : Str::words(Str::limit($line, 40, ''), 6, '');
    }
}
