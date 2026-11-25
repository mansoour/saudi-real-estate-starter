<?php

namespace App\Services\Seo;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * IndexNow: tells Bing (which ChatGPT search and Copilot draw on), Yandex and other engines the
 * moment pages are published or changed, instead of waiting for their next crawl. The key is
 * not a secret: it is served at /indexnow-key.txt to prove the site sent the list. Only the live
 * site sends; a local or test copy never does.
 */
class IndexNow
{
    public const ENDPOINT = 'https://api.indexnow.org/indexnow';

    /** At most this many addresses per request (the protocol allows 10,000). */
    public const BATCH = 10000;

    /** The site's key: fixed for the site, made from its app key. */
    public function key(): string
    {
        return substr(hash_hmac('sha256', 'indexnow', (string) config('app.key')), 0, 32);
    }

    public function enabled(): bool
    {
        return app()->environment('production');
    }

    /**
     * Sends the addresses (this site's only). True when the engines accepted them.
     *
     * @param  list<string>  $urls
     */
    public function submit(array $urls): bool
    {
        $host = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        $urls = array_values(array_unique(array_filter($urls, fn (string $url) => parse_url($url, PHP_URL_HOST) === $host)));
        if ($urls === [] || ! $this->enabled()) {
            return false;
        }

        $accepted = true;
        foreach (array_chunk($urls, self::BATCH) as $batch) {
            try {
                $response = Http::timeout(15)->post(self::ENDPOINT, [
                    'host' => $host, 'key' => $this->key(), 'keyLocation' => route('indexnow.key'), 'urlList' => $batch,
                ]);
                // 200 and 202 are accepted; anything else is noted and not retried (the next crawl finds the pages anyway).
                if (! in_array($response->status(), [200, 202], true)) {
                    Log::warning('indexnow.rejected', ['status' => $response->status(), 'count' => count($batch)]);
                    $accepted = false;
                }
            } catch (Throwable $exception) {
                Log::warning('indexnow.failed', ['message' => $exception->getMessage()]);
                $accepted = false;
            }
        }

        return $accepted;
    }
}
