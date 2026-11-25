<?php

namespace App\Services\Telegram;

use RuntimeException;

/**
 * Telegram refused a call: its description, its error code (401 bad token, 403 the bot was
 * removed from the chat, 429 too many messages) and, for 429, the seconds to wait.
 */
class TelegramError extends RuntimeException
{
    public function __construct(string $message, int $code, public readonly int $retryAfter = 0)
    {
        parent::__construct($message, $code);
    }

    /** The bot can no longer post in the chat: removed, kicked or the chat is gone. */
    public function lostTheChat(): bool
    {
        return $this->getCode() === 403 || ($this->getCode() === 400 && str_contains(strtolower($this->getMessage()), 'chat not found'));
    }
}
