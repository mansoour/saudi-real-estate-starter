<?php

namespace App\Services\Knowledge;

/**
 * What the assistant answered and why (ADR-016), for any channel to show: the kind of answer,
 * its text (short lines, "- " lists, **bold**), the pages it came from, how sure the match
 * was, the library question it belongs to, and how long it took.
 */
final readonly class KnowledgeAnswer
{
    /** Answered: by a verified answer, from the knowledge base, or with the member's data. */
    public const ANSWERED = ['verified', 'general', 'personal'];

    /**
     * @param  string  $kind  greeting (also thanks, goodbye and "ok"), social (thanks or small talk the AI recognised), verified, general, personal, unanswered, human, off_topic, link_needed, personal_off, limit_daily, limit_hourly, disabled, unavailable
     * @param  list<array{title: string, url: string}>  $sources
     * @param  list<int>  $chunkIds
     * @param  bool  $closing  thanks, a goodbye, an "ok" or small talk: the end of an exchange
     */
    public function __construct(
        public string $kind,
        public string $text,
        public array $sources = [],
        public ?float $confidence = null,
        public ?int $questionId = null,
        public array $chunkIds = [],
        public int $tookMs = 0,
        public bool $closing = false,
    ) {}

    public function answered(): bool
    {
        return in_array($this->kind, self::ANSWERED, true);
    }

    /** As Telegram HTML: escaped, with **bold** and "- " lists. */
    public function telegramHtml(): string
    {
        $lines = array_map(function (string $line): string {
            $line = e(trim($line));
            $line = preg_replace('/^(?:-|\*|•)\s+/u', '• ', $line);
            $line = preg_replace('/^#+\s*(.+)$/u', '<b>$1</b>', $line);

            return preg_replace('/\*\*(.+?)\*\*/u', '<b>$1</b>', $line);
        }, preg_split('/\R/u', trim($this->text)));

        return trim(preg_replace("/\n{3,}/u", "\n\n", implode("\n", $lines)));
    }

    /** As WhatsApp text: *bold* and "• " lists. */
    public function whatsappText(): string
    {
        $text = preg_replace(['/^(?:-|\*|•)\s+/mu', '/^#+\s*(.+)$/mu', '/\*\*(.+?)\*\*/u'], ['• ', '*$1*', '*$1*'], trim($this->text));

        return trim(preg_replace("/\n{3,}/u", "\n\n", (string) $text));
    }
}
