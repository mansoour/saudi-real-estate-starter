<?php

namespace App\Services\Telegram;

use App\Models\TelegramBot;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Telegram's Bot API for one bot (https://core.telegram.org/bots/api), with Laravel's HTTP
 * client. Each call returns Telegram's "result", or throws TelegramError with Telegram's
 * own description (and how long to wait, when it asks to slow down).
 */
class TelegramClient
{
    private const ENDPOINT = 'https://api.telegram.org/bot%s/%s';

    /** The updates a bot's webhook receives. */
    public const UPDATES = ['message', 'my_chat_member', 'callback_query'];

    /**
     * @return array<string, mixed> the bot: id, username, first_name…
     */
    public function getMe(string $token): array
    {
        return $this->call($token, 'getMe');
    }

    public function setWebhook(TelegramBot $bot): void
    {
        $this->call($bot->token, 'setWebhook', [
            'url' => $bot->webhookUrl(),
            'secret_token' => $bot->webhook_secret,
            'allowed_updates' => self::UPDATES,
            'drop_pending_updates' => true,
        ]);
    }

    public function deleteWebhook(TelegramBot $bot): void
    {
        $this->call($bot->token, 'deleteWebhook');
    }

    /**
     * @return array<string, mixed> the sent message (message_id…)
     */
    public function sendMessage(TelegramBot $bot, int $chatId, string $html, ?string $buttonLabel = null, ?string $buttonUrl = null): array
    {
        return $this->call($bot->token, 'sendMessage', array_filter([
            'chat_id' => $chatId,
            'text' => $html,
            'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => $buttonUrl !== null],
            'reply_markup' => $buttonLabel && $buttonUrl ? ['inline_keyboard' => [[['text' => $buttonLabel, 'url' => $buttonUrl]]]] : null,
        ], fn ($value) => $value !== null));
    }

    /**
     * A picture with its caption (Telegram allows 1,024 characters) and an optional button.
     *
     * @return array<string, mixed> the sent message (message_id…)
     */
    public function sendPhoto(TelegramBot $bot, int $chatId, string $image, string $html, ?string $buttonLabel = null, ?string $buttonUrl = null): array
    {
        return $this->photo($bot, $chatId, $image, $html, $buttonLabel && $buttonUrl ? ['inline_keyboard' => [[['text' => $buttonLabel, 'url' => $buttonUrl]]]] : null);
    }

    /**
     * A picture with its caption and rows of buttons: each button is [text, url] or [text, callback data].
     *
     * @param  list<list<array{0: string, 1: string}>>  $buttons
     * @return array<string, mixed> the sent message (message_id…)
     */
    public function sendPhotoWithButtons(TelegramBot $bot, int $chatId, string $image, string $html, array $buttons): array
    {
        return $this->photo($bot, $chatId, $image, $html, $buttons ? ['inline_keyboard' => $this->keyboard($buttons)] : null);
    }

    /**
     * A file someone sent in a chat, the way Telegram plays it: a picture as a photo, a voice
     * note as a voice message, other audio, a video, anything else as a document. Rows of
     * buttons as in sendWithButtons().
     *
     * @param  string  $kind  image, audio, video or document (App\Services\Chats\ChatMedia)
     * @param  list<list<array{0: string, 1: string}>>  $buttons
     * @return array<string, mixed> the sent message (message_id…)
     */
    public function sendMedia(TelegramBot $bot, int $chatId, string $kind, string $contents, string $filename, string $html, array $buttons = []): array
    {
        $voice = $kind === 'audio' && str_ends_with(strtolower($filename), '.ogg');
        [$method, $field] = match (true) {
            $kind === 'image' => ['sendPhoto', 'photo'],
            $voice => ['sendVoice', 'voice'],
            $kind === 'audio' => ['sendAudio', 'audio'],
            $kind === 'video' => ['sendVideo', 'video'],
            default => ['sendDocument', 'document'],
        };

        return $this->upload($bot, $chatId, $method, $field, $contents, $filename, $html, $buttons ? ['inline_keyboard' => $this->keyboard($buttons)] : null);
    }

    /**
     * @param  array<string, mixed>|null  $markup
     * @return array<string, mixed>
     */
    private function photo(TelegramBot $bot, int $chatId, string $image, string $html, ?array $markup): array
    {
        return $this->upload($bot, $chatId, 'sendPhoto', 'photo', $image, 'picture.png', $html, $markup);
    }

    /**
     * @param  array<string, mixed>|null  $markup
     * @return array<string, mixed>
     */
    private function upload(TelegramBot $bot, int $chatId, string $method, string $field, string $contents, string $filename, string $html, ?array $markup): array
    {
        try {
            $response = Http::timeout(120)->acceptJson()->attach($field, $contents, $filename)->post(sprintf(self::ENDPOINT, $bot->token, $method), array_filter([
                'chat_id' => $chatId,
                'caption' => mb_substr($html, 0, 1024),
                'parse_mode' => 'HTML',
                'reply_markup' => $markup ? json_encode($markup) : null,
            ], fn ($value) => $value !== null));
        } catch (ConnectionException $exception) {
            throw new TelegramError($exception->getMessage(), 0);
        }

        $body = $response->json() ?? [];
        if (! ($body['ok'] ?? false)) {
            throw new TelegramError((string) ($body['description'] ?? 'HTTP '.$response->status()), (int) ($body['error_code'] ?? $response->status()), (int) ($body['parameters']['retry_after'] ?? 0));
        }

        return $body['result'] ?? [];
    }

    /**
     * A message with rows of buttons: each button is [text, url] or [text, callback data].
     *
     * @param  list<list<array{0: string, 1: string}>>  $buttons
     * @return array<string, mixed>
     */
    public function sendWithButtons(TelegramBot $bot, int $chatId, string $html, array $buttons): array
    {
        return $this->call($bot->token, 'sendMessage', [
            'chat_id' => $chatId,
            'text' => $html,
            'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true],
            'reply_markup' => ['inline_keyboard' => $this->keyboard($buttons)],
        ]);
    }

    /**
     * Replaces a message the bot sent (after a button press), with its buttons.
     *
     * @param  list<list<array{0: string, 1: string}>>  $buttons
     */
    public function editWithButtons(TelegramBot $bot, int $chatId, int $messageId, string $html, array $buttons): void
    {
        $this->call($bot->token, 'editMessageText', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'text' => $html,
            'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true],
            'reply_markup' => ['inline_keyboard' => $this->keyboard($buttons)],
        ]);
    }

    /** Shows "typing…" in the chat while an answer is written; a failure here is of no matter. */
    public function typing(TelegramBot $bot, int $chatId): void
    {
        try {
            $this->call($bot->token, 'sendChatAction', ['chat_id' => $chatId, 'action' => 'typing']);
        } catch (TelegramError) {
        }
    }

    /** Stops the button's loading spinner, with an optional short note. */
    public function answerCallback(TelegramBot $bot, string $callbackId, ?string $note = null): void
    {
        $this->call($bot->token, 'answerCallbackQuery', array_filter(['callback_query_id' => $callbackId, 'text' => $note]));
    }

    /**
     * The menu of commands Telegram shows, for one language (null: everyone else).
     *
     * @param  array<string, string>  $commands  command => description
     */
    public function setCommands(TelegramBot $bot, array $commands, ?string $language = null): void
    {
        $this->call($bot->token, 'setMyCommands', array_filter([
            'commands' => array_map(fn (string $command, string $description) => ['command' => $command, 'description' => $description], array_keys($commands), $commands),
            'language_code' => $language,
        ]));
    }

    /** Removes a message from the chat (e.g. a passport number once it is saved); a failure here is of no matter. */
    public function deleteMessage(TelegramBot $bot, int $chatId, int $messageId): void
    {
        try {
            $this->call($bot->token, 'deleteMessage', ['chat_id' => $chatId, 'message_id' => $messageId]);
        } catch (TelegramError) {
        }
    }

    /**
     * The contents of a file someone sent the bot (Telegram lets bots fetch up to 20 MB).
     */
    public function download(TelegramBot $bot, string $fileId): string
    {
        $path = (string) ($this->call($bot->token, 'getFile', ['file_id' => $fileId])['file_path'] ?? '');
        if ($path === '') {
            throw new TelegramError('file not available', 0);
        }

        try {
            $response = Http::timeout(60)->get('https://api.telegram.org/file/bot'.$bot->token.'/'.$path);
        } catch (ConnectionException $exception) {
            throw new TelegramError($exception->getMessage(), 0);
        }
        if (! $response->successful()) {
            throw new TelegramError('file not available', $response->status());
        }

        return $response->body();
    }

    public function memberCount(TelegramBot $bot, int $chatId): int
    {
        return (int) $this->call($bot->token, 'getChatMemberCount', ['chat_id' => $chatId]);
    }

    /**
     * @param  list<list<array{0: string, 1: string}>>  $buttons
     * @return list<list<array<string, string>>>
     */
    private function keyboard(array $buttons): array
    {
        return array_map(fn (array $row) => array_map(fn (array $button) => preg_match('#^https?://#', $button[1])
            ? ['text' => $button[0], 'url' => $button[1]]
            : ['text' => $button[0], 'callback_data' => $button[1]], $row), $buttons);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function call(string $token, string $method, array $payload = []): mixed
    {
        try {
            $response = Http::timeout(20)->acceptJson()->asJson()->post(sprintf(self::ENDPOINT, $token, $method), $payload);
        } catch (ConnectionException $exception) {
            throw new TelegramError($exception->getMessage(), 0);
        }

        $body = $response->json() ?? [];
        if (! ($body['ok'] ?? false)) {
            throw new TelegramError((string) ($body['description'] ?? 'HTTP '.$response->status()), (int) ($body['error_code'] ?? $response->status()), (int) ($body['parameters']['retry_after'] ?? 0));
        }

        return $body['result'] ?? null;
    }
}
