<?php

namespace App\Support;

use App\Branding\Branding;
use Illuminate\Support\Str;

/**
 * schema.org blocks search engines read for rich results: breadcrumbs (Home › … › page) and
 * frequently asked questions. Pages print them with <x-structured-data>.
 */
class StructuredData
{
    /**
     * Home › … as breadcrumbs.
     *
     * @param  list<array{0: string, 1: string}>  $trail  [name, address] after Home
     * @return array<string, mixed>
     */
    public static function breadcrumbs(array $trail): array
    {
        $items = [[app(Branding::class)->name(), route('home')], ...$trail];

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(
                fn (array $item, int $index) => ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $item[0], 'item' => $item[1]],
                $items,
                array_keys($items),
            ),
        ];
    }

    /**
     * Questions and their answers (answers as plain text).
     *
     * @param  iterable<array{0: string, 1: string}>  $questions  [question, answer]
     * @return array<string, mixed>|null
     */
    public static function faq(iterable $questions): ?array
    {
        $items = [];
        foreach ($questions as [$question, $answer]) {
            $answer = Str::squish(strip_tags($answer));
            if (filled($question) && $answer !== '') {
                $items[] = ['@type' => 'Question', 'name' => $question, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $answer]];
            }
        }

        return $items === [] ? null : ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $items];
    }

    /**
     * A list of pages of one type (posts of a category, forum threads).
     *
     * @param  iterable<array{0: string, 1: string}>  $items  [name, address]
     * @return array<string, mixed>|null
     */
    public static function itemList(string $name, string $type, iterable $items): ?array
    {
        $elements = [];
        foreach ($items as [$itemName, $url]) {
            $elements[] = ['@type' => 'ListItem', 'position' => count($elements) + 1, 'item' => ['@type' => $type, 'name' => $itemName, 'url' => $url]];
        }

        return $elements === [] ? null : ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $name, 'itemListElement' => $elements];
    }

    /**
     * A government office (an embassy, a cultural mission) with its address and map point.
     *
     * @param  array{name: ?string, url: ?string, phone: ?string, email: ?string, address: ?string, latitude: ?float, longitude: ?float}  $office
     * @return array<string, mixed>
     */
    public static function office(string $type, string $name, string $countryCode, array $office): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => $type,
            'name' => $name,
            'url' => $office['url'],
            'telephone' => $office['phone'],
            'email' => $office['email'],
            'address' => $office['address'] ? ['@type' => 'PostalAddress', 'streetAddress' => Str::squish($office['address']), 'addressCountry' => strtoupper($countryCode)] : null,
            'geo' => $office['latitude'] !== null && $office['longitude'] !== null
                ? ['@type' => 'GeoCoordinates', 'latitude' => $office['latitude'], 'longitude' => $office['longitude']]
                : null,
        ], fn ($value) => $value !== null);
    }
}
