<?php

namespace App\Services\Studio;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Posts to the site's X account with the account's own keys (Admin → Integrations → X): the
 * consumer key and secret of the X developer app, and the access token and secret of the account,
 * signed with OAuth 1.0a. A picture is uploaded first, then the post is made with it.
 */
class XClient
{
    public const POST_URL = 'https://api.x.com/2/tweets';

    public const MEDIA_URL = 'https://api.x.com/2/media/upload';

    /** The older upload address, tried when the newer one is not available to the account. */
    public const MEDIA_URL_V1 = 'https://upload.twitter.com/1.1/media/upload.json';

    public function configured(): bool
    {
        return filled(config('services.x.api_key')) && filled(config('services.x.api_secret'))
            && filled(config('services.x.access_token')) && filled(config('services.x.access_secret'));
    }

    /**
     * Posts the text (with the picture's bytes, if any) and returns the post's address.
     *
     * @throws RuntimeException with X's message when it refuses
     */
    public function post(string $text, ?string $image = null): string
    {
        $body = ['text' => $text];
        if ($image !== null) {
            $body['media'] = ['media_ids' => [$this->upload($image)]];
        }

        $response = $this->send(fn () => Http::timeout(30)->withHeaders(['Authorization' => $this->authorization('POST', self::POST_URL)])
            ->asJson()->post(self::POST_URL, $body));
        $id = (string) ($response->json('data.id') ?? '');
        if ($id === '') {
            throw new RuntimeException('X gave no post id.');
        }

        return 'https://x.com/i/web/status/'.$id;
    }

    /** Uploads a picture and returns its media id. */
    private function upload(string $image): string
    {
        $attempt = fn (string $url) => Http::timeout(60)->withHeaders(['Authorization' => $this->authorization('POST', $url)])
            ->attach('media', $image, 'picture.png')->post($url, ['media_category' => 'tweet_image']);

        $response = $this->send(fn () => $attempt(self::MEDIA_URL), allowMissing: true);
        if (in_array($response->status(), [404, 410], true)) {
            $response = $this->send(fn () => $attempt(self::MEDIA_URL_V1));
        }
        $id = (string) ($response->json('data.id') ?? $response->json('media_id_string') ?? '');
        if ($id === '') {
            throw new RuntimeException('X did not accept the picture.');
        }

        return $id;
    }

    private function send(callable $request, bool $allowMissing = false): Response
    {
        try {
            $response = $request();
        } catch (ConnectionException $exception) {
            throw new RuntimeException('X could not be reached: '.$exception->getMessage());
        }
        if ($response->successful() || ($allowMissing && in_array($response->status(), [404, 410], true))) {
            return $response;
        }

        throw new RuntimeException('X refused ('.$response->status().'): '.Str::limit((string) ($response->json('detail') ?? $response->json('errors.0.message') ?? $response->json('title') ?? $response->body()), 300));
    }

    /** The OAuth 1.0a header: body fields are not signed (JSON bodies and file uploads). */
    private function authorization(string $method, string $url): string
    {
        $oauth = [
            'oauth_consumer_key' => (string) config('services.x.api_key'),
            'oauth_nonce' => Str::random(32),
            'oauth_signature_method' => 'HMAC-SHA1',
            'oauth_timestamp' => (string) time(),
            'oauth_token' => (string) config('services.x.access_token'),
            'oauth_version' => '1.0',
        ];
        ksort($oauth);
        $base = $method.'&'.rawurlencode($url).'&'.rawurlencode(http_build_query($oauth, '', '&', PHP_QUERY_RFC3986));
        $key = rawurlencode((string) config('services.x.api_secret')).'&'.rawurlencode((string) config('services.x.access_secret'));
        $oauth['oauth_signature'] = base64_encode(hash_hmac('sha1', $base, $key, true));

        return 'OAuth '.implode(', ', array_map(fn (string $name, string $value) => rawurlencode($name).'="'.rawurlencode($value).'"', array_keys($oauth), $oauth));
    }
}
