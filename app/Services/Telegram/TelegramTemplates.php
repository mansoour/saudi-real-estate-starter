<?php

namespace App\Services\Telegram;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The wording of each automatic post, per event and language: the built-in text
 * (telegram.templates.*) unless staff changed it in Admin → Telegram → Templates. A template
 * is Telegram HTML (<b>, <i>, <a href>) with {placeholders}; the values put in are escaped.
 */
class TelegramTemplates
{
    private const KEY = 'telegram.templates';

    private const CACHE_KEY = 'saas.telegram.templates.v1';

    /** Event => the placeholders its template can use. */
    public const PLACEHOLDERS = [
        'announcement' => ['title', 'body', 'link'],
        'blog_post' => ['title', 'summary', 'link'],
        'promotion' => ['code', 'discount', 'ends_on', 'link'],
        'studio' => ['text', 'link'],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Staff changes: event => locale => {text?, button?}.
     *
     * @return array<string, array<string, array{text?: string, button?: string}>>
     */
    public function overrides(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function (): array {
            $json = DB::table('settings')->where('key', self::KEY)->value('value');

            return $json ? (json_decode($json, true) ?: []) : [];
        });
    }

    /**
     * @param  array<string, array<string, array{text?: string|null, button?: string|null}>>  $templates
     */
    public function save(array $templates, User $actor): void
    {
        $clean = collect($templates)->map(fn (array $locales) => collect($locales)->map(fn (array $parts) => array_filter($parts, fn ($value) => filled($value)))->filter()->all())->filter()->all();

        DB::table('settings')->updateOrInsert(['key' => self::KEY], [
            'value' => json_encode($clean, JSON_UNESCAPED_UNICODE), 'updated_by' => $actor->id, 'updated_at' => now(), 'created_at' => now(),
        ]);
        Cache::forget(self::CACHE_KEY);
        $this->audit->record('telegram.templates_updated', metadata: ['events' => array_keys($clean)], actor: $actor);
    }

    /** The template's text in $locale: staff's, else the built-in one. */
    public function text(string $event, string $locale): string
    {
        return $this->overrides()[$event][$locale]['text'] ?? (string) __("telegram.templates.{$event}.text", [], $locale);
    }

    public function button(string $event, string $locale): string
    {
        return $this->overrides()[$event][$locale]['button'] ?? (string) __("telegram.templates.{$event}.button", [], $locale);
    }

    /**
     * The post: the template with each {placeholder} replaced by its escaped value; a
     * placeholder without a value leaves its whole line out.
     *
     * @param  array<string, string|null>  $values
     */
    public function render(string $event, string $locale, array $values): string
    {
        $lines = [];
        foreach (preg_split('/\R/u', $this->text($event, $locale)) as $line) {
            $missing = false;
            $line = preg_replace_callback('/\{(\w+)\}/u', function (array $match) use ($values, &$missing): string {
                $value = $values[$match[1]] ?? null;
                if (blank($value)) {
                    $missing = true;

                    return '';
                }

                return e($value);
            }, $line);
            if (! $missing) {
                $lines[] = $line;
            }
        }

        return trim(preg_replace("/\n{3,}/u", "\n\n", implode("\n", $lines)));
    }
}
