<?php

namespace App\Services\WhatsApp;

use App\Services\Chats\ChatChannels;
use App\Settings\SecretStore;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * WhatsApp through YCloud's API (ADR-016; https://docs.ycloud.com), from the business number
 * set in Admin → Chats → Channels with the key entered in Admin → Integrations. Messages go
 * out at once (sendDirectly). Each call returns YCloud's message, or throws WhatsAppError
 * with YCloud's (or WhatsApp's) reason.
 */
class YCloudClient
{
    private const ENDPOINT = 'https://api.ycloud.com/v2/whatsapp/messages/sendDirectly';

    /** WhatsApp's limits: a reply button's title, an interactive message's text. */
    private const BUTTON_TITLE = 20;

    private const INTERACTIVE_BODY = 1024;

    public function __construct(private readonly SecretStore $secrets, private readonly ChatChannels $channels) {}

    /** The key and the business number are set. */
    public function configured(): bool
    {
        return filled($this->secrets->get('ycloud_api_key')) && $this->from() !== null;
    }

    /** The business number in E.164 (+9665…), or null when not set. */
    public function from(): ?string
    {
        $digits = preg_replace('/\D/', '', $this->channels->value('whatsapp', 'number'));

        return $digits ? '+'.$digits : null;
    }

    /**
     * @return array<string, mixed> YCloud's message (id, wamid, status…)
     */
    public function sendText(string $to, string $text): array
    {
        return $this->send($to, ['type' => 'text', 'text' => ['body' => mb_substr($text, 0, 4096), 'preview_url' => false]]);
    }

    /**
     * A short text with up to three reply buttons (id => title).
     *
     * @param  array<string, string>  $buttons
     * @return array<string, mixed>
     */
    public function sendButtons(string $to, string $text, array $buttons): array
    {
        return $this->send($to, ['type' => 'interactive', 'interactive' => [
            'type' => 'button',
            'body' => ['text' => mb_substr($text, 0, self::INTERACTIVE_BODY)],
            'action' => ['buttons' => array_map(fn (string $id, string $title) => ['type' => 'reply', 'reply' => ['id' => $id, 'title' => Str::limit($title, self::BUTTON_TITLE - 1, '…')]], array_keys(array_slice($buttons, 0, 3, true)), array_slice($buttons, 0, 3, true))],
        ]]);
    }

    /**
     * An approved template (the only kind of message WhatsApp allows outside the 24 hours after
     * the person last wrote), with its body's values in order.
     *
     * The template's quick reply buttons, in their order, can carry what comes back when one is
     * pressed ($buttonPayloads).
     *
     * @param  list<string>  $values
     * @param  list<string>  $buttonPayloads
     * @return array<string, mixed>
     */
    public function sendTemplate(string $to, string $name, string $language, array $values, array $buttonPayloads = []): array
    {
        $components = [['type' => 'body', 'parameters' => array_map(fn (string $value) => ['type' => 'text', 'text' => mb_substr($value, 0, 1000)], $values)]];
        foreach (array_values($buttonPayloads) as $index => $payload) {
            $components[] = ['type' => 'button', 'sub_type' => 'quick_reply', 'index' => (string) $index, 'parameters' => [['type' => 'payload', 'payload' => mb_substr($payload, 0, 128)]]];
        }

        return $this->send($to, ['type' => 'template', 'template' => [
            'name' => $name,
            'language' => ['code' => $language],
            'components' => $components,
        ]]);
    }

    /**
     * The contents of a file someone sent, from the link in YCloud's webhook. Only YCloud's own
     * links are fetched, and only they are given the key.
     */
    public function download(string $link): string
    {
        $host = (string) parse_url($link, PHP_URL_HOST);
        if (parse_url($link, PHP_URL_SCHEME) !== 'https' || ($host !== 'ycloud.com' && ! str_ends_with($host, '.ycloud.com'))) {
            throw new WhatsAppError('Not a YCloud link: '.$host);
        }

        try {
            $response = Http::timeout(30)->withHeaders(['X-API-Key' => (string) $this->secrets->get('ycloud_api_key')])->get($link);
        } catch (ConnectionException $exception) {
            throw new WhatsAppError($exception->getMessage());
        }
        if (! $response->successful()) {
            throw new WhatsAppError('File not available: HTTP '.$response->status());
        }

        return $response->body();
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    private function send(string $to, array $message): array
    {
        $key = $this->secrets->get('ycloud_api_key');
        $from = $this->from();
        if (! $key || ! $from) {
            throw new WhatsAppError('WhatsApp is not set up (YCloud key or business number missing).');
        }

        try {
            $response = Http::timeout(20)->acceptJson()->withHeaders(['X-API-Key' => $key])->post(self::ENDPOINT, [
                'from' => $from,
                'to' => '+'.preg_replace('/\D/', '', $to),
                ...$message,
            ]);
        } catch (ConnectionException $exception) {
            throw new WhatsAppError($exception->getMessage());
        }

        $body = $response->json() ?? [];
        if (! $response->successful() || ($body['status'] ?? null) === 'failed') {
            throw new WhatsAppError((string) ($body['errorMessage'] ?? $body['whatsappApiError']['message'] ?? $body['error']['message'] ?? 'HTTP '.$response->status()));
        }

        return $body;
    }
}
