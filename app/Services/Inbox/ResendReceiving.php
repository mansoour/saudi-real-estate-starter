<?php

namespace App\Services\Inbox;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Resend's receiving API: a received email's full content (text, HTML, headers, authentication) and its
 * attachments with short-lived download links. The webhook only says an email arrived; this fetches it.
 */
class ResendReceiving
{
    private const BASE = 'https://api.resend.com';

    /**
     * @return array<string, mixed>
     *
     * @throws RequestException
     */
    public function email(string $id): array
    {
        return $this->client()->get(self::BASE.'/emails/receiving/'.rawurlencode($id))->throw()->json();
    }

    /**
     * @return list<array{id: string, filename: string, size: int, content_type: string, download_url: string}>
     *
     * @throws RequestException
     */
    public function attachments(string $id): array
    {
        return $this->client()->get(self::BASE.'/emails/receiving/'.rawurlencode($id).'/attachments')->throw()->json('data') ?? [];
    }

    /** A file's bytes from the temporary download link Resend's API gave (HTTPS only). */
    public function download(string $url): ?string
    {
        if (! str_starts_with($url, 'https://')) {
            return null;
        }
        $response = Http::timeout(30)->get($url);

        return $response->successful() ? $response->body() : null;
    }

    private function client(): PendingRequest
    {
        return Http::withToken((string) config('services.resend.key'))->acceptJson()->timeout(20)->retry(2, 500, throw: false);
    }
}
