<?php

namespace App\Support;

/**
 * What search engines see on the app's public pages, which the browser draws: a title,
 * description, structured data (schema.org) and a plain HTML heading the app replaces once it
 * starts. The member area (favourites, requests) has none: the shell tells search engines not
 * to index it. Add a public app page here if you build one.
 */
class AppPageSeo
{
    /**
     * @return array{title: string, description: string, json_ld: list<array<string, mixed>>, heading?: array{title: string, intro: string}}|null
     */
    public function for(string $path): ?array
    {
        $path = trim($path, '/');

        // The member area has no public pages: favourites and requests are the member's own.
        unset($path);

        return null;
    }
}
