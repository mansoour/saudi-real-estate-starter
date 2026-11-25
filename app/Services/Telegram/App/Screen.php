<?php

namespace App\Services\Telegram\App;

/**
 * One answer of the app in a Telegram chat: its text (Telegram HTML) and rows of buttons,
 * each [label, callback data or link]. Screens show the member's own information, so the
 * chat log keeps only `logAs` (the screen's name), never what it shows.
 */
final class Screen
{
    /**
     * @param  list<list<array{0: string, 1: string}>>  $buttons
     */
    public function __construct(
        public readonly string $html,
        public readonly array $buttons = [],
        public readonly ?string $logAs = null,
    ) {}
}
