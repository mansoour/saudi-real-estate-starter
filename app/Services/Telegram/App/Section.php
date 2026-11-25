<?php

namespace App\Services\Telegram\App;

use App\Localization\LocalizedUrls;
use App\Models\ChatContact;
use App\Models\User;
use App\Services\Telegram\TelegramClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;

/**
 * One section of the member's app (/app) in a Telegram chat: what it shows, its buttons
 * (callback data "a:{section}:{action}:{argument}") and the forms filled in it. A section
 * uses the app's own services and Form Requests, so the rules, plan allowances and records
 * are the same as on the website.
 */
abstract class Section
{
    protected ChatContact $person;

    protected ?User $user = null;

    private LocalizedUrls $urls;

    /** The short code in callback data. */
    abstract public function key(): string;

    /**
     * A screen of the section, or a form to fill.
     */
    abstract public function show(string $action, string $argument): Screen|FormStart;

    public function for(ChatContact $person, LocalizedUrls $urls): static
    {
        $this->person = $person;
        $this->user = $person->user;
        $this->urls = $urls;

        return $this;
    }

    /** Open to someone who has not linked an account (only the journey). */
    public function forGuests(): bool
    {
        return false;
    }

    /** The app asks for a confirmed email first (the API's `verified.api`). */
    public function needsVerifiedEmail(): bool
    {
        return true;
    }

    /** The plan feature the section is part of, if any. */
    public function feature(): ?string
    {
        return null;
    }

    /** The form's name, shown above each of its questions. */
    public function title(string $form): string
    {
        return '';
    }

    /**
     * The form's questions, in order, built from the answers so far.
     *
     * @param  array<string, mixed>  $values  saved values with this form's answers on top
     * @return array<string, FormField>
     */
    public function fields(string $form, ?int $ref, array $values): array
    {
        return [];
    }

    /**
     * What is saved now, by question key (dotted for grouped details, e.g. "address.city").
     *
     * @return array<string, mixed>
     */
    public function current(string $form, ?int $ref): array
    {
        return [];
    }

    /**
     * The app's message for this answer, if it is not accepted.
     *
     * @param  array<string, mixed>  $values
     */
    public function check(string $form, ?int $ref, array $values, string $key): ?string
    {
        return null;
    }

    /**
     * Saves what fits now: after each answer ($key) or once the last is given ($key null).
     * Returns the record (a new one gets its id here).
     *
     * @param  array<string, mixed>  $data  this form's answers
     */
    public function store(string $form, ?int $ref, array $data, ?string $key): ?int
    {
        return $ref;
    }

    /** Where the chat goes once the form is done. */
    public function finished(string $form, ?int $ref): Screen|FormStart
    {
        return $this->show('', '');
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function button(string $label, string $action = '', string|int $argument = '', ?string $section = null): array
    {
        return [$label, rtrim('a:'.($section ?? $this->key()).':'.$action.':'.$argument, ':')];
    }

    /**
     * The last row: back to the section (or another screen) and to the app's menu.
     *
     * @return list<array{0: string, 1: string}>
     */
    protected function nav(?array $back = null): array
    {
        return array_values(array_filter([$back, [__('telegram.app.buttons.menu'), 'a:home']]));
    }

    /**
     * @param  list<string>  $lines
     * @param  list<list<array{0: string, 1: string}>>  $buttons
     */
    protected function screen(string $title, array $lines, array $buttons): Screen
    {
        // Telegram takes 4,096 characters: whole lines are kept, so no tag is cut in two.
        $html = '<b>'.e($title).'</b>'.($lines === [] ? '' : "\n");
        foreach ($lines as $line) {
            if (mb_strlen($html) + mb_strlen($line) > 3900) {
                $html .= "\n…";
                break;
            }
            $html .= "\n".$line;
        }

        return new Screen($html, $buttons, $title);
    }

    protected function page(string $url): string
    {
        return $this->urls->for($url, App::getLocale());
    }

    /** A page of the app on the website (to open the same section there). */
    protected function appPage(string $path = ''): string
    {
        return $this->page($path === '' ? route('dashboard') : route('dashboard', ['path' => $path]));
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    protected function onWebsite(string $path): array
    {
        return [[__('telegram.app.buttons.website'), $this->appPage($path)]];
    }

    protected function date(mixed $day): string
    {
        return $day ? Carbon::parse($day)->locale(App::getLocale())->translatedFormat('j F Y') : '—';
    }

    protected function percent(?int $percent): string
    {
        return $percent === null ? '' : ($percent >= 100 ? '✅' : __('telegram.app.percent', ['percent' => $percent]));
    }

    /**
     * A name kept in both languages, in the chat's language.
     *
     * @param  array{en?: string|null, ar?: string|null}|null  $names
     */
    protected function name(?array $names): string
    {
        return (string) ((App::getLocale() === 'ar' ? ($names['ar'] ?? null) : null) ?: ($names['en'] ?? null) ?: '—');
    }

    /** Shows "typing…" while an AI answer is being written. */
    protected function typing(): void
    {
        if ($this->person->bot) {
            app(TelegramClient::class)->typing($this->person->bot, $this->person->chatId());
        }
    }

    /** An AI answer (short "## " headings, "- " lists, **bold**) as Telegram HTML, cut to fit a message. */
    protected function aiHtml(string $text, int $limit = 3300): string
    {
        $lines = array_map(function (string $line): string {
            $line = e(trim($line));
            $line = (string) preg_replace('/^(?:-|\*|•)\s+/u', '• ', $line);
            $line = (string) preg_replace('/^#+\s*(.+)$/u', '<b>$1</b>', $line);

            return (string) preg_replace('/\*\*(.+?)\*\*/u', '<b>$1</b>', $line);
        }, preg_split('/\R/u', trim(Str::limit($text, $limit))) ?: []);

        return trim((string) preg_replace("/\n{3,}/u", "\n\n", implode("\n", $lines)));
    }

    protected function mark(bool $done): string
    {
        return $done ? '✅' : '⬜';
    }

    /** Shown text for a saved value: its option's label, a date, or the text itself. */
    protected function shown(mixed $value, ?FormField $field = null): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '—';
        }
        if ($field?->secret) {
            return '••••'.e(mb_substr((string) $value, -2));
        }
        if (is_bool($value)) {
            return e(__($value ? 'telegram.app.yes' : 'telegram.app.no'));
        }
        if ($field && $field->options !== [] && ! is_array($value)) {
            return e($field->options[(string) $value] ?? (string) $value);
        }
        if (is_array($value)) {
            return e(isset($value['input']) ? (string) $value['input'] : implode('، ', array_map('strval', $value)));
        }

        return e(Str::limit((string) $value, 120));
    }
}
