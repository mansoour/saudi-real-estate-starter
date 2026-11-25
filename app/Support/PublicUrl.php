<?php

namespace App\Support;

use Closure;
use Psr\Http\Message\UriInterface;
use RuntimeException;

/**
 * Addresses the site fetches that come from data (a linked website, a guide's PDF): only
 * http(s) to public internet addresses, never the server's own network (localhost, private
 * ranges, cloud metadata), including after a redirect.
 */
class PublicUrl
{
    /** @var (Closure(string): list<string>)|null */
    private static ?Closure $resolver = null;

    /** Tests answer host lookups themselves (null: the system's DNS). */
    public static function resolveUsing(?Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    public static function allowed(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true) || ! is_string($host) || $host === '') {
            return false;
        }
        $host = trim($host, '[]');
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (self::$resolver ? (self::$resolver)($host) : (gethostbynamel($host) ?: []));

        return $addresses !== [] && collect($addresses)->every(
            fn (string $ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false,
        );
    }

    /**
     * HTTP client options that follow redirects only to public addresses, and connect over IPv4
     * only (allowed() checks the IPv4 records, so an IPv6 record cannot lead somewhere private).
     *
     * @return array{allow_redirects: array<string, mixed>, force_ip_resolve: string}
     */
    public static function redirects(int $max = 5, bool $track = false): array
    {
        return ['force_ip_resolve' => 'v4', 'allow_redirects' => [
            'max' => $max,
            'track_redirects' => $track,
            'protocols' => ['http', 'https'],
            'on_redirect' => function ($request, $response, UriInterface $uri): void {
                if (! self::allowed((string) $uri)) {
                    throw new RuntimeException('Redirect to a non-public address.');
                }
            },
        ]];
    }
}
